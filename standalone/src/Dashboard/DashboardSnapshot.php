<?php

declare(strict_types=1);

namespace Typo3Fractal\Dashboard;

use Composer\InstalledVersions;
use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Adapter\AdapterRegistration;
use Typo3Fractal\Adapter\Standalone\StandaloneAdapterPlan;
use Typo3Fractal\Configuration\ConfigurationProvenance;
use Typo3Fractal\Configuration\EffectiveProjectConfiguration;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Preview\ComponentPreviewRenderer;
use Typo3Fractal\Preview\Document\PreviewDocumentPolicy;
use Typo3Fractal\Renderer\RenderCapabilities;
use Typo3Fractal\Registry\AdapterResolution;

use const SORT_STRING;

final readonly class DashboardSnapshot implements JsonSerializable
{
    public const SCHEMA_VERSION = 1;

    /** @var array{fractal: string, php: string, fluid: string, typo3: string} */
    public array $versions;

    /** @var list<DashboardLibrary> */
    public array $libraries;

    /** @var list<DashboardCapability> */
    public array $capabilities;

    /** @var list<DashboardAsset> */
    public array $assets;

    /** @var list<DashboardAdapter> */
    public array $adapters;

    /** @var list<Diagnostic> */
    public array $diagnostics;

    /** @var list<AdapterResolution> */
    public array $adapterResolution;

    /** @var array{validation: DashboardResult, export: DashboardResult} */
    public array $lastResults;

    /**
     * @param array{fractal: string, php: string, fluid: string, typo3: string} $versions
     * @param list<DashboardLibrary> $libraries
     * @param list<DashboardCapability> $capabilities
     * @param list<DashboardAsset> $assets
     * @param list<DashboardAdapter> $adapters
     * @param list<Diagnostic> $diagnostics
     * @param array{validation?: DashboardResult, export?: DashboardResult} $lastResults
     */
    public function __construct(
        array $versions,
        public string $renderer,
        public string $securityMode,
        array $libraries,
        array $capabilities,
        array $assets = [],
        array $adapters = [],
        public ConfigurationProvenance $configurationProvenance = new ConfigurationProvenance([]),
        array $diagnostics = [],
        array $lastResults = [],
        public bool $exportAvailable = false,
        public string $runtime = 'standalone',
        array $adapterResolution = [],
    ) {
        $versionKeys = array_keys($versions);
        sort($versionKeys, SORT_STRING);
        if ($versionKeys !== ['fluid', 'fractal', 'php', 'typo3']) {
            throw new InvalidArgumentException('Dashboard versions must contain only the canonical public version fields.');
        }
        foreach (['fractal', 'php', 'fluid', 'typo3'] as $versionName) {
            $version = $versions[$versionName] ?? null;
            if (!is_string($version) || strlen($version) > 80
                || preg_match('/^(?:unavailable|development|[A-Za-z0-9][A-Za-z0-9.+_-]*)$/D', $version) !== 1
            ) {
                throw new InvalidArgumentException('Dashboard versions must be bounded public version identifiers.');
            }
        }
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $renderer) !== 1) {
            throw new InvalidArgumentException('Dashboard renderer IDs must be stable lowercase IDs.');
        }
        if (!in_array($securityMode, ['static', 'interactive'], true)) {
            throw new InvalidArgumentException('Dashboard security mode must be static or interactive.');
        }
        if (!in_array($runtime, ['standalone', 'typo3'], true)) {
            throw new InvalidArgumentException('Dashboard runtime must be standalone or TYPO3.');
        }
        $libraryIds = [];
        $libraryAliases = [];
        foreach ($libraries as $library) {
            if (!$library instanceof DashboardLibrary) {
                throw new InvalidArgumentException('Dashboard snapshots accept only dashboard libraries.');
            }
            if (isset($libraryIds[$library->id]) || isset($libraryAliases[$library->alias])) {
                throw new InvalidArgumentException('Dashboard library IDs and aliases must be unique.');
            }
            $libraryIds[$library->id] = true;
            $libraryAliases[$library->alias] = true;
        }
        if ($libraries === []) {
            throw new InvalidArgumentException('Dashboard snapshots require at least one library.');
        }
        self::assertTypedList($capabilities, DashboardCapability::class, 'capabilities');
        self::assertTypedList($assets, DashboardAsset::class, 'assets');
        self::assertTypedList($adapters, DashboardAdapter::class, 'adapters');
        self::assertTypedList($diagnostics, Diagnostic::class, 'diagnostics');
        self::assertTypedList($adapterResolution, AdapterResolution::class, 'adapter resolution');
        self::assertUniqueIds($capabilities, 'capability');
        self::assertUniqueIds($assets, 'asset');
        self::assertUniqueIds($adapters, 'adapter');
        foreach ($lastResults as $operation => $result) {
            if (!in_array($operation, ['validation', 'export'], true)
                || !$result instanceof DashboardResult
                || $result->operation !== $operation
            ) {
                throw new InvalidArgumentException('Dashboard last results must be keyed by their typed operation.');
            }
        }

        $this->versions = [
            'fractal' => $versions['fractal'],
            'php' => $versions['php'],
            'fluid' => $versions['fluid'],
            'typo3' => $versions['typo3'],
        ];
        $this->libraries = array_values($libraries);
        $this->capabilities = array_values($capabilities);
        $this->assets = array_values($assets);
        $this->adapters = array_values($adapters);
        $this->diagnostics = array_values($diagnostics);
        $this->adapterResolution = array_values($adapterResolution);
        $this->lastResults = [
            'validation' => $lastResults['validation'] ?? DashboardResult::notRun('validation'),
            'export' => $lastResults['export'] ?? DashboardResult::notRun('export'),
        ];
    }

    /**
     * Builds the public zero-configuration dashboard from already trusted,
     * validated runtime objects. No request field, path, class, or factory name
     * is accepted by this boundary.
     *
     * @param list<DashboardLibrary> $libraries
     * @param list<Diagnostic> $diagnostics
     * @param array{validation?: DashboardResult, export?: DashboardResult} $lastResults
     */
    public static function fromRenderer(
        ComponentPreviewRenderer $renderer,
        PreviewDocumentPolicy $policy,
        array $libraries = [],
        ?StandaloneAdapterPlan $adapterPlan = null,
        ?EffectiveProjectConfiguration $projectConfiguration = null,
        array $diagnostics = [],
        array $lastResults = [],
        bool $exportAvailable = false,
    ): self {
        if ($libraries === []) {
            $libraries = $projectConfiguration instanceof EffectiveProjectConfiguration
                ? self::projectLibraries($renderer, $projectConfiguration)
                : self::defaultLibraries($renderer);
        }
        $capabilities = [];
        foreach ($renderer->capabilities()->canonical() as $id => $available) {
            $capabilities[] = new DashboardCapability(
                id: $id,
                available: $available,
                remediation: $available ? null : self::capabilityRemediation($id),
            );
        }
        $capabilities[] = new DashboardCapability(
            id: 'preview.' . $policy->mode,
            available: true,
            source: 'security',
        );

        $assets = [];
        foreach ($renderer->previewAssets()->assets as $asset) {
            $assets[] = new DashboardAsset(
                id: $asset->id,
                type: $asset->type,
                providerId: $asset->provenance?->providerId,
            );
        }

        $adapterPlan ??= StandaloneAdapterPlan::convention();
        $adapters = [];
        foreach ($adapterPlan->registry->registrations as $registration) {
            if (!$registration instanceof AdapterRegistration) {
                continue;
            }
            $adapters[] = new DashboardAdapter(
                id: $registration->descriptor->id,
                kind: $registration->descriptor->kind,
                available: true,
                package: $registration->source->package,
                apiVersion: $registration->descriptor->apiVersion,
            );
        }
        if (!$renderer->capabilities()->typo3RequestContext) {
            $adapters[] = new DashboardAdapter(
                id: 'typo3.runtime',
                kind: 'runtime',
                available: false,
                remediation: 'Open this project through the TYPO3 backend or frontend integration when request-bound services are required.',
            );
        }

        foreach ($adapterPlan->registry->diagnostics as $diagnostic) {
            $diagnostics[] = $diagnostic;
        }
        foreach ($renderer->capabilities()->migrationDiagnostics() as $diagnostic) {
            $diagnostics[] = $diagnostic;
        }
        $configurationProvenance = new ConfigurationProvenance([
            ...($projectConfiguration?->provenance->toArray() ?? []),
            ...$adapterPlan->configurationProvenance->toArray(),
        ]);

        return new self(
            versions: self::runtimeVersions(),
            renderer: $renderer->backendId(),
            securityMode: $policy->mode,
            libraries: $libraries,
            capabilities: $capabilities,
            assets: $assets,
            adapters: $adapters,
            configurationProvenance: $configurationProvenance,
            diagnostics: $diagnostics,
            lastResults: $lastResults,
            exportAvailable: $exportAvailable,
            runtime: $renderer->capabilities()->typo3RequestContext ? 'typo3' : 'standalone',
            adapterResolution: $adapterPlan->registry->resolutions,
        );
    }

    public function libraryForComponent(string $identifier): ?DashboardLibrary
    {
        foreach ($this->libraries as $library) {
            if (in_array($identifier, $library->componentIdentifiers(), true)) {
                return $library;
            }
        }

        return null;
    }

    /** @return array{valid: int, degraded: int, invalid: int, total: int} */
    public function health(): array
    {
        $health = ['valid' => 0, 'degraded' => 0, 'invalid' => 0, 'total' => 0];
        foreach ($this->libraries as $library) {
            foreach ($library->health() as $status => $count) {
                $health[$status] += $count;
            }
        }

        return $health;
    }

    /** @return list<array{identifier: string, libraries: list<string>, message: string, remediation: string}> */
    public function collisions(): array
    {
        $librariesByLocalIdentifier = [];
        foreach ($this->libraries as $library) {
            foreach ($library->components as $component) {
                $parts = explode(':', $component->identifier, 2);
                $localIdentifier = $parts[1] ?? $parts[0];
                $librariesByLocalIdentifier[$localIdentifier][] = $library->id;
            }
        }
        ksort($librariesByLocalIdentifier, SORT_STRING);
        $collisions = [];
        foreach ($librariesByLocalIdentifier as $identifier => $libraryIds) {
            $libraryIds = array_values(array_unique($libraryIds));
            sort($libraryIds, SORT_STRING);
            if (count($libraryIds) < 2) {
                continue;
            }
            $collisions[] = [
                'identifier' => $identifier,
                'libraries' => $libraryIds,
                'message' => sprintf('The local component ID "%s" exists in multiple libraries.', $identifier),
                'remediation' => 'Use the displayed library alias when selecting or composing this component.',
            ];
        }

        return $collisions;
    }

    /** @return array<string, string> */
    public function viewHelperNamespaces(): array
    {
        $namespaces = ['f' => 'TYPO3Fluid\\Fluid\\ViewHelpers'];
        foreach ($this->libraries as $library) {
            $namespaces[$library->alias] = 'component:' . $library->id;
            foreach ($library->namespaces as $alias => $namespace) {
                $namespaces[$alias] = $namespace;
            }
        }
        ksort($namespaces, SORT_STRING);

        return $namespaces;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $availableAdapters = [];
        $unavailableAdapters = [];
        foreach ($this->adapters as $adapter) {
            if ($adapter->available) {
                $availableAdapters[] = $adapter->toArray();
            } else {
                $unavailableAdapters[] = $adapter->toArray();
            }
        }

        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'versions' => $this->versions,
            'runtime' => [
                'renderer' => $this->renderer,
                'securityMode' => $this->securityMode,
                'interactivePreview' => $this->securityMode === 'interactive',
                'exportAvailable' => $this->exportAvailable,
            ],
            'workspace' => [
                'libraries' => array_map(
                    static fn (DashboardLibrary $library): array => $library->toArray(),
                    $this->libraries,
                ),
                'scopes' => [
                    ['id' => 'workspace', 'label' => 'Complete workspace', 'componentCount' => $this->health()['total']],
                    ...array_map(
                        static fn (DashboardLibrary $library): array => [
                            'id' => $library->id,
                            'label' => $library->label,
                            'componentCount' => $library->health()['total'],
                        ],
                        $this->libraries,
                    ),
                ],
                'collisions' => $this->collisions(),
            ],
            'viewHelpers' => $this->viewHelperNamespaces(),
            'assets' => [
                'state' => $this->assets === [] ? 'none' : 'resolved',
                'count' => count($this->assets),
                'items' => array_map(
                    static fn (DashboardAsset $asset): array => $asset->toArray(),
                    $this->assets,
                ),
            ],
            'health' => $this->health(),
            'capabilities' => array_map(
                static fn (DashboardCapability $capability): array => $capability->toArray(),
                $this->capabilities,
            ),
            'adapters' => [
                'runtime' => $this->runtime,
                'active' => $availableAdapters,
                'unavailable' => $unavailableAdapters,
                'configurationProvenance' => $this->configurationProvenance->toArray(),
                'resolution' => array_map(
                    static fn (AdapterResolution $resolution): array => $resolution->toArray(),
                    $this->adapterResolution,
                ),
            ],
            'diagnostics' => array_map(
                static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(),
                $this->diagnostics,
            ),
            'lastResults' => [
                'validation' => $this->lastResults['validation']->toArray(),
                'export' => $this->lastResults['export']->toArray(),
            ],
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** @return array{fractal: string, php: string, fluid: string, typo3: string} */
    private static function runtimeVersions(): array
    {
        return [
            'fractal' => self::packageVersion('dphillips/typo3-fractal') ?? 'development',
            'php' => PHP_VERSION,
            'fluid' => self::packageVersion('typo3fluid/fluid') ?? 'unavailable',
            'typo3' => self::packageVersion('typo3/cms-core') ?? 'unavailable',
        ];
    }

    private static function packageVersion(string $package): ?string
    {
        if (!class_exists(InstalledVersions::class) || !InstalledVersions::isInstalled($package)) {
            return null;
        }
        $version = InstalledVersions::getPrettyVersion($package);
        if (!is_string($version)) {
            return null;
        }
        $version = ltrim($version, 'v');

        return preg_match('/^[A-Za-z0-9][A-Za-z0-9.+_-]{0,79}$/D', $version) === 1 ? $version : null;
    }

    private static function componentCategory(string $relativeTemplatePath): string
    {
        $category = strtolower(explode('/', $relativeTemplatePath, 2)[0]);
        $category = preg_replace('/[^a-z0-9._-]+/', '-', $category) ?? '';
        // A root-level filename may include the variant separator "--". Only
        // the derived category needs a single separator, never the component ID.
        $category = preg_replace('/[._-]{2,}/', '-', $category) ?? '';
        return trim($category, '-_.') ?: 'component';
    }

    /** @return list<DashboardLibrary> */
    private static function defaultLibraries(ComponentPreviewRenderer $renderer): array
    {
        $componentsByAlias = [];
        foreach ($renderer->components() as $component) {
            $parts = explode(':', $component->identifier, 2);
            $alias = isset($parts[1]) ? $parts[0] : 'fr';
            $componentsByAlias[$alias][] = new DashboardComponent(
                identifier: $component->identifier,
                label: $component->displayName,
                category: self::componentCategory($component->relativeTemplatePath),
                dependencies: $component->dependencies,
                lifecycle: $component->lifecycle,
                diagnostics: $component->diagnostics,
                supportState: $component->supportState,
            );
        }
        ksort($componentsByAlias, SORT_STRING);
        $libraries = [];
        foreach ($componentsByAlias as $alias => $components) {
            $id = $alias === 'fr' ? 'default' : $alias;
            $libraries[] = new DashboardLibrary(
                id: $id,
                alias: $alias,
                label: $alias === 'fr' ? 'Default components' : ucfirst($alias) . ' components',
                version: null,
                namespaces: [],
                components: $components,
            );
        }

        return $libraries !== [] ? $libraries : [new DashboardLibrary(
            id: 'default',
            alias: 'fr',
            label: 'Default components',
            version: null,
            namespaces: [],
            components: [],
        )];
    }

    /** @return list<DashboardLibrary> */
    private static function projectLibraries(
        ComponentPreviewRenderer $renderer,
        EffectiveProjectConfiguration $configuration,
    ): array {
        $definitions = $renderer->components();
        $singleLibrary = count($configuration->libraries) === 1;
        $libraries = [];
        foreach ($configuration->libraries as $library) {
            $components = [];
            foreach ($definitions as $component) {
                $parts = explode(':', $component->identifier, 2);
                $qualifiedAlias = isset($parts[1]) ? $parts[0] : null;
                if (!$singleLibrary && $qualifiedAlias !== $library->alias) {
                    continue;
                }
                if ($singleLibrary && $qualifiedAlias !== null && $qualifiedAlias !== $library->alias) {
                    continue;
                }
                $components[] = new DashboardComponent(
                    identifier: $component->identifier,
                    label: $component->displayName,
                    category: self::componentCategory($component->relativeTemplatePath),
                    dependencies: $component->dependencies,
                    lifecycle: $component->lifecycle,
                    diagnostics: $component->diagnostics,
                    supportState: $component->supportState,
                );
            }
            $libraries[] = new DashboardLibrary(
                id: $library->id,
                alias: $library->alias,
                label: ucwords(str_replace(['-', '_', '.'], ' ', $library->id)),
                version: null,
                namespaces: $library->namespaces,
                components: $components,
            );
        }

        return $libraries;
    }

    private static function capabilityRemediation(string $id): string
    {
        return match ($id) {
            RenderCapabilities::TYPO3_REQUEST_CONTEXT,
            RenderCapabilities::TYPO3_VIEW_HELPERS => 'Use the TYPO3-native renderer for request-bound TYPO3 services and ViewHelpers.',
            RenderCapabilities::CUSTOM_NAMESPACES => 'Configure the required namespace through a compatible renderer or adapter.',
            RenderCapabilities::TEMPLATE_PARTIAL_LAYOUT_PATHS => 'Configure a renderer that supports the declared template, partial, and layout roots.',
            RenderCapabilities::ASSET_COLLECTION => 'Declare built assets through a compatible asset provider.',
            RenderCapabilities::INTERACTIVE_SCRIPTS => 'Select the explicit development-only interactive preview profile when scripts are required.',
            default => 'Select a renderer or adapter that explicitly provides this capability.',
        };
    }

    /** @param array<mixed> $values */
    private static function assertTypedList(array $values, string $class, string $field): void
    {
        foreach ($values as $value) {
            if (!$value instanceof $class) {
                throw new InvalidArgumentException(sprintf('Dashboard %s must use %s values.', $field, $class));
            }
        }
    }

    /** @param array<object> $values */
    private static function assertUniqueIds(array $values, string $field): void
    {
        $ids = [];
        foreach ($values as $value) {
            /** @var mixed $id */
            $id = $value->id ?? null;
            if (!is_string($id) || isset($ids[$id])) {
                throw new InvalidArgumentException(sprintf('Dashboard %s IDs must be unique.', $field));
            }
            $ids[$id] = true;
        }
    }
}
