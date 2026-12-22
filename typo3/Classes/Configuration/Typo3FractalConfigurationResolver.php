<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Configuration;

use DPhillips\Typo3Fractal\Controller\PreviewRendererSelector;
use DPhillips\Typo3Fractal\Service\ComponentRootResolver;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Site\Entity\Site;
use Typo3Fractal\Adapter\Provider\ProviderKind;
use Typo3Fractal\Configuration\ProjectConfigurationLoader;
use Typo3Fractal\Configuration\ResolvedFractalConfiguration;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

/**
 * Resolves trusted TYPO3 configuration without consulting Standalone files.
 * The request is explicit so long-running v14 processes never depend on a
 * stale global request.
 */
final readonly class Typo3FractalConfigurationResolver
{
    public const EXTENSION_KEY = 'typo3_fractal';
    public const ENVIRONMENT_COMPONENT_ROOT = 'TYPO3_FRACTAL_COMPONENTS_ROOT';

    /** @var list<string> */
    private const RUNTIME_FIELDS = ['previewProfile', 'adapterProfile'];

    public function __construct(
        private ExtensionConfiguration $extensionConfiguration,
        private ComponentRootResolver $componentRootResolver,
        private ProjectConfigurationLoader $projectConfigurationLoader,
        private ?Typo3CompiledFluidConfiguration $compiledFluidConfiguration = null,
    ) {}

    /**
     * Runtime selection is trusted controller/CLI input after route-level
     * validation. Roots, service IDs, classes, credentials, and capabilities
     * are deliberately not selectable here.
     *
     * @param array<string, string|null> $runtimeSelection
     */
    public function resolve(
        ServerRequestInterface $request,
        array $runtimeSelection = [],
    ): ResolvedFractalConfiguration {
        $site = $request->getAttribute('site');
        $site = $site instanceof Site ? $site : null;

        return $this->resolveSite($site, $runtimeSelection);
    }

    /**
     * @param array<string, string|null> $runtimeSelection
     */
    public function resolveForSite(
        Site $site,
        array $runtimeSelection = [],
    ): ResolvedFractalConfiguration {
        return $this->resolveSite($site, $runtimeSelection);
    }

    /**
     * @param array<string, string|null> $runtimeSelection
     */
    private function resolveSite(
        ?Site $site,
        array $runtimeSelection,
    ): ResolvedFractalConfiguration {
        $this->assertRuntimeSelection($runtimeSelection);
        $extension = $this->extensionSettings();

        [$componentRootIdentifier, $componentRootSource] = $this->componentRoot($extension, $site);
        $componentRoot = $this->componentRootResolver->resolveResourceIdentifier($componentRootIdentifier);

        $layers = [
            'default' => $this->defaultLayer(),
        ];
        // Keep the declared template directory unchanged while resolving shared
        // catalogues/assets relative to the installed extension, just as authors do.
        $projectRoot = $componentRoot;
        $templatePath = '.';
        if (preg_match('~^EXT:([a-z0-9_]+)/~D', $componentRootIdentifier, $extensionMatch)) {
            $extensionRoot = realpath(\TYPO3\CMS\Core\Utility\ExtensionManagementUtility::extPath($extensionMatch[1]));
            if ($extensionRoot !== false && str_starts_with($componentRoot, $extensionRoot . DIRECTORY_SEPARATOR)) {
                $projectRoot = $extensionRoot;
                $templatePath = substr($componentRoot, strlen($extensionRoot) + 1);
                $registered = $this->compiledFluidConfiguration?->selectedLibrary($componentRoot);
                if ($registered !== null) {
                    $paths = [];
                    foreach (['templates' => $registered->templateRootPaths, 'partials' => $registered->partialRootPaths, 'layouts' => $registered->layoutRootPaths] as $kind => $roots) {
                        $paths[$kind] = [];
                        foreach ($roots as $path) {
                            if (!str_starts_with($path, $projectRoot . DIRECTORY_SEPARATOR)) {
                                throw $this->failure('configuration.collection-roots', 'The selected collection includes paths outside its extension.', 'Declare the cross-extension library through a trusted library adapter or preset.');
                            }
                            $paths[$kind][] = substr($path, strlen($projectRoot) + 1);
                        }
                    }
                    $layers['default']['libraries']['default'] = ['alias' => $registered->alias, 'paths' => $paths, 'namespaces' => $registered->namespaces];
                }
            }
        }
        $extensionLayer = $this->extensionLayer($extension, $componentRootSource === 'extension');
        if (count($extensionLayer) > 1) {
            $layers['extension'] = $extensionLayer;
        }
        $siteLayer = $this->siteLayer($site, $componentRootSource === 'site');
        if (count($siteLayer) > 1) {
            $layers['site'] = $siteLayer;
        }
        $runtimeLayer = $this->runtimeLayer($runtimeSelection, $componentRootSource === 'runtime');
        if (count($runtimeLayer) > 1) {
            $layers['runtime'] = $runtimeLayer;
        }

        if ($templatePath !== '.') {
            foreach ($layers as &$layer) {
                if (($layer['libraries']['default']['paths']['templates'] ?? null) === ['.']) {
                    $layer['libraries']['default']['paths']['templates'] = [$templatePath];
                }
            }
            unset($layer);
        }
        try {
            $effective = $this->partitionConventionalLibrary($this->projectConfigurationLoader->resolve($projectRoot, $layers));

            return ResolvedFractalConfiguration::fromEffective(
                $effective,
                'typo3',
                $site?->getIdentifier(),
            );
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw $this->failure(
                'configuration.typo3-resolution-failed',
                'TYPO3 Fractal configuration could not be resolved.',
                'Correct the trusted Extension or Site settings and try again.',
                $exception,
            );
        }
    }

    /** Keep the portable source snapshot's nested ownership identical to discovery. */
    private function partitionConventionalLibrary(
        \Typo3Fractal\Configuration\EffectiveProjectConfiguration $effective,
    ): \Typo3Fractal\Configuration\EffectiveProjectConfiguration {
        $default = $effective->libraries['default'] ?? null;
        if ($default === null || count($effective->libraries) < 2) {
            return $effective;
        }
        $excluded = [];
        foreach ($default->excludedTemplatePaths as $path) {
            $excluded[$path->absolute()] = $path;
        }
        foreach ($effective->libraries as $id => $library) {
            if ($id === 'default') {
                continue;
            }
            foreach ([...$library->templatePaths, ...$library->partialPaths, ...$library->layoutPaths] as $childPath) {
                foreach ($default->templatePaths as $parentPath) {
                    if (str_starts_with($childPath->absolute(), $parentPath->absolute() . DIRECTORY_SEPARATOR)) {
                        $excluded[$childPath->absolute()] = $childPath;
                        break;
                    }
                }
            }
        }
        if ($excluded === []) {
            return $effective;
        }
        $libraries = $effective->libraries;
        $libraries['default'] = new \Typo3Fractal\Configuration\LibraryConfiguration(...[
            ...get_object_vars($default), 'excludedTemplatePaths' => array_values($excluded),
        ]);
        $conventional = \Typo3Fractal\Component\StandaloneComponentCollection::forLibrary(
            \Typo3Fractal\Component\ComponentLibraryDescriptor::fromConfiguration($libraries['default']),
        );
        if ($conventional->getAvailableComponents() === []) {
            unset($libraries['default']);
        }
        $provenance = new \Typo3Fractal\Configuration\ConfigurationProvenance([
            ...$effective->provenance->toArray(),
            '/libraries/default/paths/excludeTemplates' => 'runtime.library-partition',
        ]);
        return new \Typo3Fractal\Configuration\EffectiveProjectConfiguration(...[
            ...get_object_vars($effective), 'libraries' => $libraries, 'provenance' => $provenance,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function extensionSettings(): array
    {
        try {
            $settings = $this->extensionConfiguration->get(self::EXTENSION_KEY);
            if ($settings === null || $settings === []) {
                return [];
            }
            if (!is_array($settings) || array_is_list($settings)) {
                throw new \InvalidArgumentException('Extension settings must be a mapping.');
            }

            return $settings;
        } catch (\Throwable $exception) {
            throw $this->failure(
                'configuration.extension-settings-invalid',
                'TYPO3 Fractal Extension settings are invalid.',
                'Correct the installation-wide extension configuration.',
                $exception,
            );
        }
    }

    /**
     * @param array<string, mixed> $extension
     * @return array{string, string}
     */
    private function componentRoot(array $extension, ?Site $site): array
    {
        $identifier = 'EXT:typo3_fractal/Resources/Private/Components';
        $source = 'default';
        $extensionRoot = $this->setting($extension, ['library.componentRoot', 'componentRoot']);
        if ($extensionRoot !== null && $extensionRoot !== '') {
            $identifier = $this->normalizedString($extensionRoot, 'Extension component root');
            $source = 'extension';
        }
        $siteRoot = $this->siteSetting($site, 'typo3Fractal.componentRoot');
        if ($siteRoot !== null && $siteRoot !== '') {
            $identifier = $this->normalizedString($siteRoot, 'Site component root');
            $source = 'site';
        }
        $environmentRoot = getenv(self::ENVIRONMENT_COMPONENT_ROOT);
        if (is_string($environmentRoot) && trim($environmentRoot) !== '') {
            $identifier = $this->normalizedString($environmentRoot, 'runtime component root');
            $source = 'runtime';
        }

        return [$identifier, $source];
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultLayer(): array
    {
        return [
            'schemaVersion' => 1,
            'libraries' => [
                'default' => [
                    'alias' => 'fr',
                    'paths' => ['templates' => ['.']],
                    'namespaces' => [],
                ],
            ],
            'renderer' => ['adapter' => PreviewRendererSelector::NATIVE],
            'assets' => ['manifests' => []],
            'preview' => [
                'mode' => 'static',
                'profile' => null,
                'interactive' => [
                    'enabled' => false,
                    'assetProviders' => [],
                    'origins' => [],
                    'profiles' => [],
                ],
            ],
            'export' => ['profile' => 'default', 'target' => 'build/fractal'],
            'adapters' => [
                'profile' => 'typo3-core',
                'profiles' => [
                    'typo3-core' => [
                        'label' => 'TYPO3 Core integration',
                        'selection' => [],
                        'enabled' => [],
                    ],
                ],
                'selection' => [],
                'enabled' => [],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function extensionLayer(array $settings, bool $ownsRoot): array
    {
        $layer = ['schemaVersion' => 1];
        if ($ownsRoot) {
            $layer['libraries'] = ['default' => ['paths' => ['templates' => ['.']]]];
        }
        $renderer = $this->setting($settings, ['preview.renderer', 'renderer.adapter', 'renderer']);
        if ($renderer !== null && $renderer !== '') {
            $layer['renderer'] = ['adapter' => $this->normalizedString($renderer, 'Extension renderer')];
        }
        $viewHelpers = $this->viewHelperSettings($this->setting($settings, ['viewHelpers']));
        if ($viewHelpers !== []) {
            $layer['renderer']['viewHelpers'] = $viewHelpers;
        }
        $preview = $this->previewLayer(
            $this->setting($settings, ['preview.mode', 'previewMode']),
            $this->setting($settings, ['preview.profile', 'previewProfile']),
            $this->setting($settings, ['preview.interactiveEnabled']),
            $this->setting($settings, ['preview.allowedAssetProviders']),
            $this->setting($settings, ['preview.allowedOrigins']),
            $this->setting($settings, ['preview.allowedProfiles']),
            $this->setting($settings, ['preview.assetOrigin']),
        );
        if ($preview !== []) {
            $layer['preview'] = $preview;
        }
        $manifestSetting = $this->setting($settings, ['assets.manifests', 'assetManifests']);
        if ($manifestSetting !== null) {
            $layer['assets'] = ['manifests' => $this->pathList($manifestSetting, 'Extension asset manifests')];
        }
        $prefixes = $this->entryPrefixSettings($this->setting($settings, ['assets.entryPrefixes']));
        if ($prefixes !== null) {
            $layer['assets']['entryPrefixes'] = $prefixes;
        }
        $viteBase = $this->setting($settings, ['assets.viteBase']);
        if ($viteBase !== null && $viteBase !== '') {
            $layer['assets']['viteBase'] = $viteBase;
        }
        $adapters = $this->adapterLayer(
            $this->setting($settings, ['adapters.profile', 'adapterProfile']),
            fn(string $kind): mixed => $this->setting($settings, ['adapters.' . $kind]),
        );
        if ($adapters !== []) {
            $layer['adapters'] = $adapters;
        }
        $presets = $this->presetLayer(
            $this->setting($settings, ['presets.enabled']),
            $this->setting($settings, ['presets.options']),
            'Extension',
        );
        if ($presets !== []) {
            $layer['presets'] = $presets;
        }

        return $layer;
    }

    /**
     * @return array<string, mixed>
     */
    private function siteLayer(?Site $site, bool $ownsRoot): array
    {
        $layer = ['schemaVersion' => 1];
        if ($ownsRoot) {
            $layer['libraries'] = ['default' => ['paths' => ['templates' => ['.']]]];
        }
        $renderer = $this->siteSetting($site, 'typo3Fractal.renderer.adapter');
        if ($renderer !== null && $renderer !== '') {
            $layer['renderer'] = ['adapter' => $this->normalizedString($renderer, 'Site renderer')];
        }
        $viewHelpers = $this->viewHelperSettings($this->siteSetting($site, 'typo3Fractal.viewHelpers'));
        if ($viewHelpers !== []) {
            $layer['renderer']['viewHelpers'] = $viewHelpers;
        }
        $preview = $this->previewLayer(
            $this->siteSetting($site, 'typo3Fractal.preview.mode'),
            $this->siteSetting($site, 'typo3Fractal.preview.profile'),
            $this->siteSetting($site, 'typo3Fractal.preview.interactiveEnabled'),
            $this->siteSetting($site, 'typo3Fractal.preview.allowedAssetProviders'),
            $this->siteSetting($site, 'typo3Fractal.preview.allowedOrigins'),
            $this->siteSetting($site, 'typo3Fractal.preview.allowedProfiles'),
            $this->siteSetting($site, 'typo3Fractal.preview.assetOrigin'),
        );
        if ($preview !== []) {
            $layer['preview'] = $preview;
        }
        $manifestSetting = $this->siteSetting($site, 'typo3Fractal.assets.manifests');
        if ($manifestSetting !== null) {
            $layer['assets'] = ['manifests' => $this->pathList($manifestSetting, 'Site asset manifests')];
        }
        $prefixes = $this->entryPrefixSettings($this->siteSetting($site, 'typo3Fractal.assets.entryPrefixes'));
        if ($prefixes !== null) {
            $layer['assets']['entryPrefixes'] = $prefixes;
        }
        $viteBase = $this->siteSetting($site, 'typo3Fractal.assets.viteBase');
        if ($viteBase !== null && $viteBase !== '') {
            $layer['assets']['viteBase'] = $viteBase;
        }
        $adapters = $this->adapterLayer(
            $this->siteSetting($site, 'typo3Fractal.adapters.profile'),
            fn(string $kind): mixed => $this->siteSetting($site, 'typo3Fractal.adapters.' . $kind),
        );
        if ($adapters !== []) {
            $layer['adapters'] = $adapters;
        }
        $presets = $this->presetLayer(
            $this->siteSetting($site, 'typo3Fractal.presets.enabled'),
            $this->siteSetting($site, 'typo3Fractal.presets.options'),
            'Site',
        );
        if ($presets !== []) {
            $layer['presets'] = $presets;
        }

        return $layer;
    }

    /**
     * @param array<string, string|null> $selection
     * @return array<string, mixed>
     */
    private function runtimeLayer(array $selection, bool $ownsRoot): array
    {
        $layer = ['schemaVersion' => 1];
        if ($ownsRoot) {
            $layer['libraries'] = ['default' => ['paths' => ['templates' => ['.']]]];
        }
        if (array_key_exists('previewProfile', $selection)) {
            $layer['preview'] = ['profile' => $this->nullableStableId($selection['previewProfile'], 'runtime preview profile')];
        }
        if (array_key_exists('adapterProfile', $selection)) {
            $profile = $this->nullableStableId($selection['adapterProfile'], 'runtime adapter profile');
            $layer['adapters'] = ['profile' => $profile];
        }

        return $layer;
    }

    /**
     * @return array<string, mixed>
     */
    private function previewLayer(
        mixed $mode,
        mixed $profile,
        mixed $interactiveEnabled = null,
        mixed $allowedAssetProviders = null,
        mixed $allowedOrigins = null,
        mixed $allowedProfiles = null,
        mixed $assetOrigin = null,
    ): array {
        $preview = [];
        if ($mode !== null && $mode !== '') {
            $preview['mode'] = $this->normalizedString($mode, 'preview mode');
        }
        if ($profile !== null && $profile !== '') {
            $preview['profile'] = $this->nullableStableId($profile, 'preview profile');
        }
        $interactive = [];
        if ($assetOrigin !== null && $assetOrigin !== '') {
            $interactive['assetOrigin'] = $this->normalizedString($assetOrigin, 'preview asset origin');
        }
        if ($interactiveEnabled !== null && $interactiveEnabled !== '') {
            $interactive['enabled'] = $this->boolean($interactiveEnabled, 'preview interactive enabled');
        }
        foreach ([
            'assetProviders' => [$allowedAssetProviders, 'preview allowed asset providers'],
            'origins' => [$allowedOrigins, 'preview allowed origins'],
            'profiles' => [$allowedProfiles, 'preview allowed profiles'],
        ] as $key => [$value, $label]) {
            if ($value !== null && $value !== '') {
                $interactive[$key] = $this->commaList($value, $label);
            }
        }
        if ($interactive !== []) {
            $preview['interactive'] = $interactive;
        }

        return $preview;
    }

    private function boolean(mixed $value, string $field): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) && in_array($value, [0, 1], true)) {
            return $value === 1;
        }
        if (is_string($value) && in_array(strtolower(trim($value)), ['0', '1', 'false', 'true'], true)) {
            return in_array(strtolower(trim($value)), ['1', 'true'], true);
        }

        throw $this->failure(
            'configuration.preview-interactive-flag-invalid',
            sprintf('%s is invalid.', ucfirst($field)),
            'Use an explicit boolean value.',
        );
    }

    /**
     * @return list<string>
     */
    private function commaList(mixed $value, string $field): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\r\n,]+/', $value) ?: [];
        }
        if (!is_array($value) || !array_is_list($value)) {
            throw $this->failure(
                'configuration.preview-allowlist-invalid',
                sprintf('%s must be a list.', ucfirst($field)),
                'Use a comma-separated allowlist without duplicates.',
            );
        }
        $result = [];
        foreach ($value as $entry) {
            if (!is_string($entry) || trim($entry) === '') {
                throw $this->failure(
                    'configuration.preview-allowlist-invalid',
                    sprintf('%s contains an invalid value.', ucfirst($field)),
                    'Use non-empty explicit allowlist values.',
                );
            }
            $result[] = trim($entry);
        }
        if (count($result) !== count(array_unique($result))) {
            throw $this->failure(
                'configuration.preview-allowlist-invalid',
                sprintf('%s contains duplicates.', ucfirst($field)),
                'Keep every allowlisted value exactly once.',
            );
        }

        return $result;
    }

    /**
     * @param callable(string): mixed $provider
     * @return array<string, mixed>
     */
    private function adapterLayer(mixed $profile, callable $provider): array
    {
        $adapters = [];
        if ($profile !== null && $profile !== '') {
            $profileId = $this->nullableStableId($profile, 'adapter profile');
            $adapters['profile'] = $profileId;
        }
        $selection = [];
        foreach (ProviderKind::all() as $kind) {
            $value = $provider($kind);
            if ($value === null || $value === '') {
                continue;
            }
            $selection[$kind] = $this->normalizedString($value, sprintf('%s adapter selection', $kind));
        }
        if ($selection !== []) {
            $adapters['selection'] = $selection;
        }

        return $adapters;
    }

    /**
     * @return array{selected: list<array{id: string, options: array<string, mixed>}>}|array{}
     */
    private function presetLayer(mixed $enabled, mixed $options, string $scope): array
    {
        if (($enabled === null || $enabled === '' || $enabled === [])
            && ($options === null || $options === '' || $options === [])
        ) {
            return [];
        }
        $ids = $this->presetIdList($enabled, $scope);
        if (count($ids) !== count(array_unique($ids))) {
            throw $this->failure(
                'configuration.preset-selection-invalid',
                sprintf('%s preset selection contains duplicate IDs.', $scope),
                'Keep each installed preset ID exactly once.',
            );
        }
        $optionMap = $this->presetOptions($options, $scope);
        foreach (array_keys($optionMap) as $id) {
            if (!in_array($id, $ids, true)) {
                throw $this->failure(
                    'configuration.preset-options-unselected',
                    sprintf('%s options target a preset that is not selected.', $scope),
                    'Remove the orphan options or select the matching installed preset.',
                );
            }
        }
        $selected = [];
        foreach ($ids as $id) {
            $this->nullableStableId($id, strtolower($scope) . ' preset ID');
            $selected[] = ['id' => $id, 'options' => $optionMap[$id] ?? []];
        }

        return ['selected' => $selected];
    }

    /** @return array<string, string>|null */
    private function entryPrefixSettings(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value)) {
            $value = json_decode($value, true, 20, JSON_THROW_ON_ERROR);
        }
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw $this->failure('configuration.asset-entry-prefixes-invalid', 'Asset entry prefixes must be a JSON mapping.', 'Declare exact EXT package and manifest source prefixes in trusted settings.');
        }
        return (new \Typo3Fractal\Asset\AssetEntryPrefixes($value))->prefixes;
    }

    /**
     * @return array<string,mixed>
     */
    private function viewHelperSettings(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (is_string($value)) {
            try {
                $value = json_decode($value, true, 20, JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                throw $this->failure('configuration.viewhelpers-invalid', 'Portable preview settings are invalid JSON.', 'Provide a data-only viewHelpers object in trusted Extension or Site settings.', $exception);
            }
        }
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw $this->failure('configuration.viewhelpers-invalid', 'Portable preview settings require a mapping.', 'Provide a data-only viewHelpers object in trusted Extension or Site settings.');
        }
        return $value;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function presetOptions(mixed $value, string $scope): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (is_string($value)) {
            try {
                $value = json_decode($value, true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                throw $this->failure(
                    'configuration.preset-options-invalid',
                    sprintf('%s preset options are invalid JSON.', $scope),
                    'Provide one JSON object mapping selected preset IDs to option objects.',
                    $exception,
                );
            }
        }
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw $this->failure(
                'configuration.preset-options-invalid',
                sprintf('%s preset options must be a mapping.', $scope),
                'Map each selected preset ID to an option object.',
            );
        }
        foreach ($value as $id => $presetOptions) {
            if (!is_string($id) || !is_array($presetOptions) || ($presetOptions !== [] && array_is_list($presetOptions))) {
                throw $this->failure(
                    'configuration.preset-options-invalid',
                    sprintf('%s preset options have an invalid entry.', $scope),
                    'Map each selected preset ID to an option object.',
                );
            }
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function presetIdList(mixed $value, string $scope): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\r\n,]+/', $value) ?: [];
        }
        if (!is_array($value) || !array_is_list($value)) {
            throw $this->failure(
                'configuration.preset-selection-invalid',
                sprintf('%s preset selection must be a list.', $scope),
                'Use a comma-separated list of installed stable preset IDs.',
            );
        }
        $ids = [];
        foreach ($value as $id) {
            if (!is_string($id)) {
                throw $this->failure(
                    'configuration.preset-selection-invalid',
                    sprintf('%s preset selection contains a non-string value.', $scope),
                    'Use only installed stable preset IDs.',
                );
            }
            $id = trim($id);
            if ($id !== '') {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param array<string, string|null> $runtimeSelection
     */
    private function assertRuntimeSelection(array $runtimeSelection): void
    {
        foreach ($runtimeSelection as $field => $value) {
            if (!is_string($field) || !in_array($field, self::RUNTIME_FIELDS, true)
                || ($value !== null && !is_string($value))
            ) {
                throw $this->failure(
                    'configuration.runtime-selection-forbidden',
                    'A runtime configuration selection is not permitted.',
                    'Select only an advertised preview or adapter profile by stable ID.',
                );
            }
        }
    }

    /**
     * @param array<string, mixed> $settings
     * @param list<string> $paths
     */
    private function setting(array $settings, array $paths): mixed
    {
        foreach ($paths as $path) {
            if (array_key_exists($path, $settings)) {
                return $settings[$path];
            }
            $value = $settings;
            foreach (explode('.', $path) as $segment) {
                if (!is_array($value) || !array_key_exists($segment, $value)) {
                    $value = null;
                    break;
                }
                $value = $value[$segment];
            }
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    private function siteSetting(?Site $site, string $path): mixed
    {
        if (!$site instanceof Site) {
            return null;
        }
        try {
            return $site->getSettings()->get($path, null);
        } catch (\Throwable $exception) {
            throw $this->failure(
                'configuration.site-settings-invalid',
                'TYPO3 Fractal Site settings are invalid.',
                'Correct the selected Site settings.',
                $exception,
            );
        }
    }

    private function normalizedString(mixed $value, string $field): string
    {
        if (!is_string($value) || trim($value) === '' || trim($value) !== $value) {
            throw $this->failure(
                'configuration.value-invalid',
                sprintf('%s is invalid.', $field),
                'Use one normalized non-empty trusted setting value.',
            );
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function pathList(mixed $value, string $field): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\r\n,]+/', $value) ?: [];
        }
        if (!is_array($value) || !array_is_list($value)) {
            throw $this->failure(
                'configuration.value-invalid',
                sprintf('%s are invalid.', $field),
                'Use a comma-separated list of project-relative manifest paths.',
            );
        }
        $paths = [];
        foreach ($value as $path) {
            if (!is_string($path)) {
                throw $this->failure(
                    'configuration.value-invalid',
                    sprintf('%s are invalid.', $field),
                    'Use only project-relative manifest path strings.',
                );
            }
            $path = trim($path);
            if ($path !== '') {
                $paths[] = $path;
            }
        }
        if (count($paths) !== count(array_unique($paths))) {
            throw $this->failure(
                'configuration.value-invalid',
                sprintf('%s contain duplicates.', $field),
                'Declare each project-relative manifest once.',
            );
        }

        return $paths;
    }

    private function nullableStableId(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $value = $this->normalizedString($value, $field);
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $value) !== 1) {
            throw $this->failure(
                'configuration.value-invalid',
                sprintf('%s is invalid.', $field),
                'Use a stable lowercase identifier.',
            );
        }

        return $value;
    }

    private function failure(
        string $code,
        string $message,
        string $remediation,
        ?\Throwable $previous = null,
    ): DiagnosticException {
        return new DiagnosticException([new Diagnostic(
            $code,
            DiagnosticSeverity::ERROR,
            'configuration',
            $message,
            remediation: $remediation,
        )], $previous);
    }
}
