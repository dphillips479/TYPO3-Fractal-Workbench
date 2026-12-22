<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Adapter\Provider\ComponentLibraryProviderInterface;
use Typo3Fractal\Adapter\Standalone\StandaloneAdapterPlan;
use Typo3Fractal\Configuration\EffectiveProjectConfiguration;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

use const SORT_STRING;

/** Enumerates only the three explicitly trusted Standalone discovery sources. */
final readonly class SafeComponentLibraryDiscovery
{
    /** @return list<ComponentLibraryDescriptor> */
    public function explicitConfiguration(EffectiveProjectConfiguration $configuration): array
    {
        return array_values(array_map(
            ComponentLibraryDescriptor::fromConfiguration(...),
            $configuration->libraries,
        ));
    }

    /** @return list<ComponentLibraryDescriptor> */
    public function selectedAdapters(StandaloneAdapterPlan $plan, AdapterContext $context): array
    {
        $libraries = [];
        foreach ($plan->registry->registrations as $registration) {
            if (!$registration->adapter instanceof ComponentLibraryProviderInterface) {
                continue;
            }
            foreach ($registration->adapter->libraries($context) as $library) {
                if (!$library instanceof ComponentLibraryDescriptor) {
                    throw new \InvalidArgumentException('Selected library adapters must return immutable library descriptors.');
                }
                $libraries[] = new ComponentLibraryDescriptor(
                    $library->id,
                    $library->alias,
                    $library->templateRootPaths,
                    $library->partialRootPaths,
                    $library->layoutRootPaths,
                    $library->namespaces,
                    new ComponentLibrarySource(
                        ComponentLibrarySource::SELECTED_ADAPTER,
                        $registration->descriptor->id,
                        $registration->source->package,
                    ),
                    $library->discoveryPolicy,
                    $library->allowedRootPaths,
                    $library->excludedTemplateRootPaths,
                );
            }
        }

        return $libraries;
    }

    /** @param list<ComponentLibraryDescriptor> ...$sources @return list<ComponentLibraryDescriptor> */
    public function merge(array ...$sources): array
    {
        $libraries = array_merge(...$sources);
        usort($libraries, static fn (ComponentLibraryDescriptor $left, ComponentLibraryDescriptor $right): int => $left->id <=> $right->id);
        $ids = [];
        $aliases = [];
        $mergedLibraries = [];
        $diagnostics = [];
        foreach ($libraries as $library) {
            if (!$library instanceof ComponentLibraryDescriptor) {
                throw new \InvalidArgumentException('Safe library discovery accepts only immutable descriptors.');
            }
            if (isset($ids[$library->id])) {
                $diagnostics[] = $this->conflict(
                    'library.duplicate_id',
                    sprintf('Manual/discovered library ID "%s" is ambiguous.', $library->id),
                    'Keep one source for each stable library ID.',
                );
            }
            if (isset($aliases[$library->alias])) {
                $diagnostics[] = $this->conflict(
                    'library.duplicate_alias',
                    sprintf('Manual/discovered library alias "%s" is ambiguous.', $library->alias),
                    'Assign one canonical Fluid alias to each library source.',
                );
            }
            $ids[$library->id] = true;
            $aliases[$library->alias] = true;
            foreach ($mergedLibraries as $mergedLibrary) {
                if ($mergedLibrary->id !== $library->id
                    && LibraryPathOverlapPolicy::conflicts($mergedLibrary, $library)
                ) {
                    $diagnostics[] = $this->conflict(
                        'library.path_conflict',
                        sprintf('Manual/discovered libraries "%s" and "%s" have overlapping paths.', $mergedLibrary->id, $library->id),
                        'Select distinct confined roots before rendering.',
                    );
                }
            }
            $mergedLibraries[] = $library;
        }
        if ($diagnostics !== []) {
            throw new DiagnosticException($diagnostics);
        }

        return $libraries;
    }

    private function conflict(string $code, string $message, string $remediation): Diagnostic
    {
        return new Diagnostic($code, DiagnosticSeverity::ERROR, 'library', $message, remediation: $remediation);
    }
}
