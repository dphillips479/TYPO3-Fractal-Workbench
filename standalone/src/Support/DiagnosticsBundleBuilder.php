<?php

declare(strict_types=1);

namespace Typo3Fractal\Support;

use Typo3Fractal\Component\ComponentDiscovery;
use Typo3Fractal\Configuration\EffectiveProjectConfiguration;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Graph\ComponentGraphBuilder;
use Typo3Fractal\Graph\ComponentGraphLibrary;

final class DiagnosticsBundleBuilder
{
    /** @param array<string, string|null> $versions */
    public function build(EffectiveProjectConfiguration $configuration, array $versions): DiagnosticsBundle
    {
        $aliases = array_fill_keys(
            array_map(static fn ($library): string => $library->alias, $configuration->libraries),
            null,
        );
        $helperNamespaces = ComponentDiscovery::mergeHelperNamespaces(...array_values(array_map(static fn ($library): array => $library->namespaces, $configuration->libraries)));
        $discovery = new ComponentDiscovery(componentAliases: $aliases, helperNamespaces: $helperNamespaces);
        $graphLibraries = [];
        $librarySummaries = [];
        $diagnostics = [];
        foreach ($configuration->libraries as $library) {
            $definitions = [];
            foreach ($library->templatePaths as $templatePath) {
                $result = $discovery->discoverTolerantly($templatePath->absolute());
                array_push($diagnostics, ...$result->diagnostics);
                foreach ($result->components as $component) {
                    if (isset($definitions[$component->identifier])) {
                        $diagnostics[] = new Diagnostic(
                            code: 'support.component_collision',
                            severity: DiagnosticSeverity::ERROR,
                            scope: 'support.discovery',
                            message: 'A duplicate component identifier was omitted from the support summary.',
                            remediation: 'Resolve the configured library collision and create a new preview.',
                        );
                        continue;
                    }
                    $definitions[$component->identifier] = $component;
                }
            }
            ksort($definitions, SORT_STRING);
            $graphLibraries[] = new ComponentGraphLibrary($library->id, $library->alias, array_values($definitions));
            $librarySummaries[] = [
                'id' => $library->id,
                'alias' => $library->alias,
                'componentCount' => count($definitions),
                'templateRootCount' => count($library->templatePaths),
                'partialRootCount' => count($library->partialPaths),
                'layoutRootCount' => count($library->layoutPaths),
                'namespaceCount' => count($library->namespaces),
            ];
        }
        usort($librarySummaries, static fn (array $left, array $right): int => strcmp($left['id'], $right['id']));

        $graph = (new ComponentGraphBuilder())->buildLibraries($graphLibraries)->toArray();
        $diagnosticSummary = $this->diagnosticSummary($diagnostics, $graph['diagnostics']);
        $enabledAdapters = $configuration->enabledAdapters;
        sort($enabledAdapters, SORT_STRING);

        return new DiagnosticsBundle([
            'schemaVersion' => DiagnosticsBundle::SCHEMA_VERSION,
            'kind' => DiagnosticsBundle::KIND,
            'privacy' => [
                'policy' => 'strict-default-v1',
                'sourceContentIncluded' => false,
                'sensitiveValuesIncluded' => false,
                'privateLocationsIncluded' => false,
                'automaticUpload' => false,
                'networkRequests' => false,
            ],
            'sections' => [
                'runtime' => ['versions' => $this->publicVersions($versions)],
                'configuration' => [
                    'renderer' => $configuration->renderer,
                    'previewMode' => $configuration->previewMode,
                    'previewProfile' => $configuration->previewProfile,
                    'exportProfile' => $configuration->exportProfile,
                    'assetManifestCount' => count($configuration->assetManifests),
                    'enabledAdapters' => $enabledAdapters,
                    'libraries' => $librarySummaries,
                ],
                'components' => [
                    'total' => array_sum(array_column($librarySummaries, 'componentCount')),
                    'libraries' => array_map(
                        static fn (array $library): array => [
                            'id' => $library['id'],
                            'alias' => $library['alias'],
                            'count' => $library['componentCount'],
                        ],
                        $librarySummaries,
                    ),
                ],
                'graph' => [
                    'analysis' => $graph['analysis'],
                    'coverage' => [
                        'components' => $graph['coverage']['components'],
                        'withScenarios' => $graph['coverage']['withScenarios'],
                        'withoutScenarios' => count($graph['coverage']['withoutScenarios']),
                        'templateRelationships' => $graph['coverage']['templateRelationships'],
                        'scenarioCoveredRelationships' => $graph['coverage']['scenarioCoveredRelationships'],
                        'scenarioOnlyRelationships' => $graph['coverage']['scenarioOnlyRelationships'],
                        'crossLibraryRelationships' => $graph['coverage']['crossLibraryRelationships'],
                        'unresolvedRelationships' => count($graph['unresolved']),
                        'cycleGroups' => count($graph['cycles']),
                        'usageEvidence' => count($graph['usage']['evidence']),
                    ],
                ],
                'diagnostics' => [
                    'count' => array_sum(array_column($diagnosticSummary, 'count')),
                    'items' => $diagnosticSummary,
                ],
            ],
            'omitted' => [
                ['category' => 'source-files', 'reason' => 'Template, PHP, JavaScript, CSS, YAML, and configuration file contents are excluded.'],
                ['category' => 'documentation-bodies', 'reason' => 'Component and project documentation content is excluded.'],
                ['category' => 'scenario-values', 'reason' => 'Scenario arguments, slots, defaults, and authored values are excluded.'],
                ['category' => 'rendered-output', 'reason' => 'Rendered HTML, previews, screenshots, and export payloads are excluded.'],
                ['category' => 'absolute-paths', 'reason' => 'Project roots, source locations, browser profiles, and filesystem locations are excluded.'],
                ['category' => 'environment-values', 'reason' => 'Environment variables, process state, and command output are excluded.'],
                ['category' => 'credentials-and-tokens', 'reason' => 'Credentials, authorization values, cookies, tokens, and secrets are excluded.'],
                ['category' => 'backend-users', 'reason' => 'Backend and frontend user identities, groups, sessions, and permissions are excluded.'],
                ['category' => 'request-state', 'reason' => 'HTTP requests, headers, bodies, routing arguments, and server state are excluded.'],
                ['category' => 'browser-state', 'reason' => 'Browser storage, history, profiles, console logs, and page state are excluded.'],
                ['category' => 'automatic-upload', 'reason' => 'The command has no upload, remote destination, or automatic transmission behavior.'],
            ],
        ]);
    }

    /** @param array<string, string|null> $versions @return array<string, string|null> */
    private function publicVersions(array $versions): array
    {
        $result = [];
        foreach (['fractal', 'php', 'fluid', 'typo3'] as $name) {
            $value = $versions[$name] ?? null;
            $result[$name] = is_string($value) && preg_match('/^[A-Za-z0-9][A-Za-z0-9._+-]{0,63}$/D', $value) === 1
                ? $value
                : null;
        }

        return $result;
    }

    /**
     * @param list<Diagnostic> $diagnostics
     * @param list<array<string, mixed>> $graphDiagnostics
     * @return list<array{code: string, severity: string, scope: string, count: int}>
     */
    private function diagnosticSummary(array $diagnostics, array $graphDiagnostics): array
    {
        $summary = [];
        foreach ($diagnostics as $diagnostic) {
            $key = implode('|', [$diagnostic->code, $diagnostic->severity, $diagnostic->scope]);
            $summary[$key] ??= ['code' => $diagnostic->code, 'severity' => $diagnostic->severity, 'scope' => $diagnostic->scope, 'count' => 0];
            ++$summary[$key]['count'];
        }
        foreach ($graphDiagnostics as $diagnostic) {
            $code = $diagnostic['code'] ?? null;
            $severity = $diagnostic['severity'] ?? null;
            $scope = $diagnostic['scope'] ?? null;
            if (!is_string($code) || !is_string($severity) || !is_string($scope)) {
                continue;
            }
            $key = implode('|', [$code, $severity, $scope]);
            $summary[$key] ??= ['code' => $code, 'severity' => $severity, 'scope' => $scope, 'count' => 0];
            ++$summary[$key]['count'];
        }
        ksort($summary, SORT_STRING);

        return array_values($summary);
    }
}
