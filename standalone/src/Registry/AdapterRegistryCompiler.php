<?php

declare(strict_types=1);

namespace Typo3Fractal\Registry;

use InvalidArgumentException;
use Typo3Fractal\Adapter\AdapterApi;
use Typo3Fractal\Adapter\AdapterRegistration;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final class AdapterRegistryCompiler
{
    /**
     * @param list<AdapterRegistration> $registrations
     */
    public function compile(
        array $registrations,
        CapabilitySet $environment,
        ?AdapterSelection $selection = null,
    ): CompiledAdapterRegistry {
        $selection ??= AdapterSelection::none();
        $byId = $this->indexRegistrations($registrations);
        $environment = $this->resolveBundleCapabilities($byId, $environment);
        $this->validateApiVersions($byId);
        $this->validateRelations($byId);
        $replacements = $this->compileReplacements($byId);

        $candidates = array_filter(
            $byId,
            static fn (AdapterRegistration $registration): bool => !isset($replacements[$registration->descriptor->id]),
        );
        $candidates = $this->applySelections($candidates, $byId, $replacements, $selection);
        [$active, $effectiveCapabilities, $diagnostics] = $this->resolveCapabilities($candidates, $environment);
        $this->assertSelectedAdaptersAreActive($selection, $active, $diagnostics);
        $this->assertUnambiguousKinds($active);
        $ordered = $this->order($active);
        $resolutions = $this->resolutions($ordered, $byId, $selection, $effectiveCapabilities, $replacements);
        ksort($replacements, SORT_STRING);

        return new CompiledAdapterRegistry(
            $ordered,
            $effectiveCapabilities,
            $diagnostics,
            $replacements,
            $selection,
            $resolutions,
        );
    }

    /**
     * @param list<AdapterRegistration> $registrations
     * @return array<string, AdapterRegistration>
     */
    private function indexRegistrations(array $registrations): array
    {
        $byId = [];
        foreach ($registrations as $registration) {
            if (!$registration instanceof AdapterRegistration) {
                throw new InvalidArgumentException('Registry compilation accepts only trusted adapter registrations.');
            }
            $id = $registration->descriptor->id;
            if (isset($byId[$id])) {
                $this->fail(
                    'registry.duplicate_adapter',
                    sprintf('Adapter "%s" is registered more than once.', $id),
                    'Remove the duplicate registration; registration order never resolves conflicts.',
                    $id,
                );
            }
            $byId[$id] = $registration;
        }

        return $byId;
    }

    /** @param array<string, AdapterRegistration> $byId */
    private function validateApiVersions(array $byId): void
    {
        foreach ($byId as $registration) {
            if ($registration->descriptor->apiVersion !== AdapterApi::CURRENT) {
                $this->fail(
                    'registry.unsupported_api',
                    sprintf('Adapter "%s" uses unsupported adapter API version %d.', $registration->descriptor->id, $registration->descriptor->apiVersion),
                    'Install an adapter that targets adapter API version 1.',
                    $registration->descriptor->id,
                );
            }
        }
    }

    /** @param array<string, AdapterRegistration> $byId */
    private function resolveBundleCapabilities(array $byId, CapabilitySet $environment): CapabilitySet
    {
        $bundles = [];
        foreach ($byId as $registration) {
            $bundle = $registration->bundle;
            if ($bundle === null) {
                continue;
            }
            if ($bundle->apiVersion !== AdapterApi::CURRENT) {
                $this->fail(
                    'bundle.unsupported_api',
                    sprintf('Adapter bundle "%s" uses unsupported adapter API version %d.', $bundle->id, $bundle->apiVersion),
                    'Install a bundle that targets adapter API version 1.',
                    $bundle->id,
                );
            }
            $bundles[$bundle->id] = $bundle;
        }
        ksort($bundles, SORT_STRING);
        $capabilities = $environment;
        do {
            $progress = false;
            foreach ($bundles as $id => $bundle) {
                if (!$bundle->requirements->isSatisfiedBy($capabilities)) {
                    continue;
                }
                $capabilities = $capabilities->with($bundle->provides);
                unset($bundles[$id]);
                $progress = true;
            }
        } while ($progress);

        if ($bundles === []) {
            return $capabilities;
        }
        $providedByBlocked = [];
        foreach ($bundles as $bundle) {
            foreach ($bundle->provides as $capability) {
                $providedByBlocked[$capability] = true;
            }
        }
        $onlyInternal = true;
        foreach ($bundles as $bundle) {
            foreach ($bundle->requirements->missingFrom($capabilities) as $missing) {
                if (!isset($providedByBlocked[$missing])) {
                    $onlyInternal = false;
                    break 2;
                }
            }
        }
        $ids = array_keys($bundles);
        sort($ids, SORT_STRING);
        if ($onlyInternal) {
            $this->fail(
                'bundle.capability_cycle',
                sprintf('Adapter bundle capability dependencies contain a cycle: %s.', implode(', ', $ids)),
                'Remove one cyclic bundle capability requirement.',
            );
        }
        $first = $bundles[$ids[0]];
        $missing = $first->requirements->missingFrom($capabilities);
        $this->fail(
            'bundle.requirements_missing',
            sprintf('Adapter bundle "%s" is unavailable in this runtime.', $first->id),
            'Run in a capable environment or remove the bundle registration.',
            $first->id,
            'Missing capabilities: ' . implode(', ', $missing) . '.',
        );
    }

    /** @param array<string, AdapterRegistration> $byId */
    private function validateRelations(array $byId): void
    {
        foreach ($byId as $registration) {
            $descriptor = $registration->descriptor;
            foreach ([...$descriptor->before, ...$descriptor->after, ...$descriptor->replaces] as $relatedId) {
                if (!isset($byId[$relatedId])) {
                    $this->fail(
                        'registry.unknown_relation',
                        sprintf('Adapter "%s" references unknown adapter "%s".', $descriptor->id, $relatedId),
                        'Register the referenced adapter or remove the relation.',
                        $descriptor->id,
                    );
                }
            }
        }
    }

    /**
     * @param array<string, AdapterRegistration> $byId
     * @return array<string, string> replaced ID => replacer ID
     */
    private function compileReplacements(array $byId): array
    {
        $replacements = [];
        foreach ($byId as $registration) {
            foreach ($registration->descriptor->replaces as $replacedId) {
                if (isset($replacements[$replacedId])) {
                    $this->fail(
                        'registry.ambiguous_replacement',
                        sprintf('Adapters "%s" and "%s" both replace "%s".', $replacements[$replacedId], $registration->descriptor->id, $replacedId),
                        'Configure exactly one explicit replacement.',
                        $registration->descriptor->id,
                    );
                }
                $replacements[$replacedId] = $registration->descriptor->id;
            }
        }

        return $replacements;
    }

    /**
     * @param array<string, AdapterRegistration> $candidates
     * @param array<string, AdapterRegistration> $all
     * @param array<string, string> $replacements
     * @return array<string, AdapterRegistration>
     */
    private function applySelections(
        array $candidates,
        array $all,
        array $replacements,
        AdapterSelection $selection,
    ): array {
        foreach ($selection->toArray() as $kind => $selectedId) {
            $selected = $all[$selectedId] ?? null;
            if (!$selected instanceof AdapterRegistration || $selected->descriptor->kind !== $kind) {
                $this->fail(
                    'registry.invalid_selection',
                    sprintf('Adapter selection "%s" for kind "%s" is invalid.', $selectedId, $kind),
                    'Select a registered adapter from the requested kind in trusted configuration.',
                    $selectedId,
                );
            }
            if (isset($replacements[$selectedId])) {
                $this->fail(
                    'registry.selected_replaced',
                    sprintf('Selected adapter "%s" is explicitly replaced by "%s".', $selectedId, $replacements[$selectedId]),
                    'Select the replacement adapter or remove the replacement declaration.',
                    $selectedId,
                );
            }
            foreach ($candidates as $candidateId => $candidate) {
                if ($candidate->descriptor->kind === $kind && $candidateId !== $selectedId) {
                    unset($candidates[$candidateId]);
                }
            }
        }

        return $candidates;
    }

    /**
     * @param array<string, AdapterRegistration> $candidates
     * @return array{array<string, AdapterRegistration>, CapabilitySet, list<Diagnostic>}
     */
    private function resolveCapabilities(array $candidates, CapabilitySet $environment): array
    {
        $active = [];
        $capabilities = $environment;
        do {
            $progress = false;
            foreach ($candidates as $id => $registration) {
                if (!$registration->descriptor->requirements->isSatisfiedBy($capabilities)) {
                    continue;
                }
                $active[$id] = $registration;
                $capabilities = $capabilities->with($registration->descriptor->provides);
                unset($candidates[$id]);
                $progress = true;
            }
        } while ($progress);

        if ($candidates !== []) {
            $providedByBlocked = [];
            foreach ($candidates as $registration) {
                foreach ($registration->descriptor->provides as $capability) {
                    $providedByBlocked[$capability] = true;
                }
            }
            $blockedOnlyByBlocked = true;
            foreach ($candidates as $registration) {
                foreach ($registration->descriptor->requirements->missingFrom($capabilities) as $missing) {
                    if (!isset($providedByBlocked[$missing])) {
                        $blockedOnlyByBlocked = false;
                        break 2;
                    }
                }
            }
            if ($blockedOnlyByBlocked) {
                $ids = array_keys($candidates);
                sort($ids, SORT_STRING);
                $this->fail(
                    'registry.capability_cycle',
                    sprintf('Adapter capability dependencies contain a cycle: %s.', implode(', ', $ids)),
                    'Remove one cyclic capability requirement or provide the capability from the runtime.',
                );
            }
        }

        $diagnostics = [];
        foreach ($candidates as $registration) {
            $missing = $registration->descriptor->requirements->missingFrom($capabilities);
            $diagnostics[] = new Diagnostic(
                code: 'adapter.unavailable',
                severity: DiagnosticSeverity::WARNING,
                scope: 'adapter',
                message: sprintf('Adapter "%s" is unavailable in this runtime.', $registration->descriptor->id),
                detail: $missing !== [] ? 'Missing capabilities: ' . implode(', ', $missing) . '.' : null,
                remediation: 'Run in a capable environment or select a compatible adapter.',
                adapterId: $registration->descriptor->id,
            );
        }

        return [$active, $capabilities, $diagnostics];
    }

    /**
     * @param array<string, AdapterRegistration> $active
     * @param list<Diagnostic> $diagnostics
     */
    private function assertSelectedAdaptersAreActive(
        AdapterSelection $selection,
        array $active,
        array $diagnostics,
    ): void {
        foreach ($selection->toArray() as $selectedId) {
            if (isset($active[$selectedId])) {
                continue;
            }
            $unavailable = array_values(array_filter(
                $diagnostics,
                static fn (Diagnostic $diagnostic): bool => $diagnostic->adapterId === $selectedId,
            ));
            $diagnostic = $unavailable[0] ?? new Diagnostic(
                'registry.selected_unavailable',
                DiagnosticSeverity::ERROR,
                'adapter',
                sprintf('Selected adapter "%s" is unavailable.', $selectedId),
                remediation: 'Select an active compatible adapter.',
                adapterId: $selectedId,
            );
            $this->fail(
                'registry.selected_unavailable',
                $diagnostic->message,
                $diagnostic->remediation ?? 'Select an active compatible adapter.',
                $selectedId,
                $diagnostic->detail,
            );
        }
    }

    /** @param array<string, AdapterRegistration> $active */
    private function assertUnambiguousKinds(array $active): void
    {
        $byKind = [];
        foreach ($active as $registration) {
            $byKind[$registration->descriptor->kind][] = $registration;
        }
        foreach ($byKind as $kind => $registrations) {
            if (count($registrations) < 2) {
                continue;
            }
            $multiple = array_filter(
                $registrations,
                static fn (AdapterRegistration $registration): bool => $registration->descriptor->multiple,
            );
            if (count($multiple) === count($registrations)) {
                continue;
            }
            $ids = array_map(
                static fn (AdapterRegistration $registration): string => $registration->descriptor->id,
                $registrations,
            );
            sort($ids, SORT_STRING);
            $this->fail(
                'registry.ambiguous_adapter',
                sprintf('Adapter kind "%s" has multiple active implementations: %s.', $kind, implode(', ', $ids)),
                'Select one adapter explicitly or mark every contributor as multiple.',
            );
        }
    }

    /**
     * @param array<string, AdapterRegistration> $active
     * @return list<AdapterRegistration>
     */
    private function order(array $active): array
    {
        $edges = array_fill_keys(array_keys($active), []);
        $indegree = array_fill_keys(array_keys($active), 0);
        foreach ($active as $id => $registration) {
            foreach ($registration->descriptor->before as $target) {
                if (isset($active[$target])) {
                    $edges[$id][$target] = true;
                }
            }
            foreach ($registration->descriptor->after as $source) {
                if (isset($active[$source])) {
                    $edges[$source][$id] = true;
                }
            }
        }
        foreach ($edges as $targets) {
            foreach (array_keys($targets) as $target) {
                ++$indegree[$target];
            }
        }

        $ordered = [];
        while (count($ordered) < count($active)) {
            $ready = array_keys(array_filter($indegree, static fn (int $degree): bool => $degree === 0));
            $ready = array_values(array_filter(
                $ready,
                static fn (string $id): bool => !isset($ordered[$id]),
            ));
            if ($ready === []) {
                $this->fail(
                    'registry.order_cycle',
                    'Adapter ordering contains a cycle.',
                    'Remove a before/after relation to make ordering acyclic.',
                );
            }
            usort($ready, function (string $left, string $right) use ($active): int {
                $priority = $active[$right]->descriptor->priority <=> $active[$left]->descriptor->priority;
                return $priority !== 0 ? $priority : strcmp($left, $right);
            });
            $next = $ready[0];
            $ordered[$next] = $active[$next];
            $indegree[$next] = -1;
            foreach (array_keys($edges[$next]) as $target) {
                --$indegree[$target];
            }
        }

        return array_values($ordered);
    }

    /**
     * @param list<AdapterRegistration> $ordered
     * @param array<string, AdapterRegistration> $all
     * @return list<AdapterResolution>
     */
    private function resolutions(
        array $ordered,
        array $all,
        AdapterSelection $selection,
        CapabilitySet $capabilities,
        array $replacements,
    ): array
    {
        $activeByKind = [];
        foreach ($ordered as $registration) {
            $activeByKind[$registration->descriptor->kind][] = $registration;
        }
        $allKinds = [];
        foreach ($all as $registration) {
            $allKinds[$registration->descriptor->kind] = true;
        }
        $selectedByKind = $selection->toArray();
        $resolutions = [];
        $kinds = array_keys($allKinds);
        sort($kinds, SORT_STRING);
        foreach ($kinds as $kind) {
            $registrations = $activeByKind[$kind] ?? [];
            $ids = array_map(
                static fn (AdapterRegistration $registration): string => $registration->descriptor->id,
                $registrations,
            );
            $providers = $this->resolutionProviders(
                $kind,
                $all,
                $ids,
                $selectedByKind,
                $capabilities,
                $replacements,
            );
            if ($ids === []) {
                $resolutions[] = new AdapterResolution(
                    $kind,
                    AdapterResolution::UNAVAILABLE,
                    [],
                    'No compatible provider is available in the selected runtime.',
                    $providers,
                );
                continue;
            }
            if (isset($selectedByKind[$kind])) {
                $resolutions[] = new AdapterResolution(
                    $kind,
                    AdapterResolution::EXPLICIT,
                    $ids,
                    'Selected explicitly by trusted resolved configuration.',
                    $providers,
                );
                continue;
            }
            $additive = array_filter(
                $registrations,
                static fn (AdapterRegistration $registration): bool => $registration->descriptor->multiple,
            );
            if (count($additive) === count($registrations)) {
                $resolutions[] = new AdapterResolution(
                    $kind,
                    AdapterResolution::ADDITIVE,
                    $ids,
                    'All compatible providers are additive and run in deterministic order.',
                    $providers,
                );
                continue;
            }
            $resolutions[] = new AdapterResolution(
                $kind,
                AdapterResolution::AUTOMATIC,
                $ids,
                'Automatically selected because exactly one compatible exclusive provider is available.',
                $providers,
            );
        }

        return $resolutions;
    }

    /**
     * @param array<string, AdapterRegistration> $all
     * @param list<string> $activeIds
     * @param array<string, string> $selectedByKind
     * @param array<string, string> $replacements
     * @return list<AdapterResolutionProvider>
     */
    private function resolutionProviders(
        string $kind,
        array $all,
        array $activeIds,
        array $selectedByKind,
        CapabilitySet $capabilities,
        array $replacements,
    ): array {
        $providers = [];
        foreach ($all as $id => $registration) {
            if ($registration->descriptor->kind !== $kind) {
                continue;
            }
            $missing = $registration->descriptor->requirements->missingFrom($capabilities);
            $readiness = in_array($id, $activeIds, true)
                ? AdapterResolutionProvider::READY
                : ($missing !== [] ? AdapterResolutionProvider::MISSING_CAPABILITY : AdapterResolutionProvider::NOT_SELECTED);
            $override = null;
            if (isset($replacements[$id])) {
                $readiness = AdapterResolutionProvider::REPLACED;
                $override = 'adapter:' . $replacements[$id];
            } elseif (($selectedByKind[$kind] ?? null) !== null && ($selectedByKind[$kind] ?? null) !== $id) {
                $override = 'adapters.selection.' . $kind;
            }
            $providers[] = new AdapterResolutionProvider(
                providerId: $id,
                sourceOrigin: $registration->source->origin,
                sourcePackage: $registration->source->package,
                sourceProfileSetting: isset($selectedByKind[$kind])
                    ? 'adapters.selection.' . $kind
                    : 'adapters.enabled',
                implementation: $registration->descriptor->id,
                serviceId: $registration->source->origin === 'typo3_di'
                    ? get_debug_type($registration->adapter)
                    : null,
                apiVersion: $registration->descriptor->apiVersion,
                overrideSource: $override,
                requiredCapabilities: array_values(array_unique([
                    ...$registration->descriptor->requirements->allOf,
                    ...$registration->descriptor->requirements->anyOf,
                ])),
                providedCapabilities: $registration->descriptor->provides,
                missingCapabilities: $missing,
                readiness: $readiness,
            );
        }
        usort($providers, static fn (AdapterResolutionProvider $left, AdapterResolutionProvider $right): int => $left->providerId <=> $right->providerId);

        return $providers;
    }

    private function fail(
        string $code,
        string $message,
        string $remediation,
        ?string $adapterId = null,
        ?string $detail = null,
    ): never {
        throw new DiagnosticException([new Diagnostic(
            code: $code,
            severity: DiagnosticSeverity::ERROR,
            scope: 'registry',
            message: $message,
            detail: $detail,
            remediation: $remediation,
            adapterId: $adapterId,
        )]);
    }
}
