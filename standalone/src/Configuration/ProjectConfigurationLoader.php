<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Throwable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Component\ComponentLibrarySource;
use Typo3Fractal\Component\LibraryRootInspectionPolicy;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticLocation;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Preset\PresetDocumentParser;
use Typo3Fractal\Preset\PresetRegistry;
use Typo3Fractal\Preset\PresetResolver;
use Typo3Fractal\Preset\PresetSelection;
use Typo3Fractal\Registry\AdapterSelection;

final class ProjectConfigurationLoader
{
    private const MAX_BYTES = 1_048_576;
    private const MAX_DEPTH = 20;
    private const MAX_NODES = 5000;

    public function __construct(
        private readonly ?PresetRegistry $presetRegistry = null,
        private readonly ?PresetResolver $presetResolver = null,
        private readonly ?PresetDocumentParser $presetDocumentParser = null,
    ) {}

    /**
     * Layers are ordered from lowest to highest priority. Missing optional layer
     * files are ignored; an existing invalid higher-priority layer fails closed.
     *
     * @param array<string, string> $layers source ID => project-relative YAML file
     */
    public function load(
        string $projectRoot,
        array $layers = ['project' => 'fractal.yaml'],
        ?string $legacyComponentsRoot = null,
    ): EffectiveProjectConfiguration {
        $root = realpath($projectRoot);
        if ($root === false || !is_dir($root)) {
            $this->fail('configuration.root_unavailable', 'The project root is unavailable.', null, null);
        }

        $parsedLayers = [];
        foreach ($layers as $source => $relativeFile) {
            if (!is_string($source) || !is_string($relativeFile)) {
                throw new InvalidArgumentException('Configuration layers must map stable source IDs to relative files.');
            }
            CapabilitySet::assertId($source);
            try {
                $candidate = ProjectPath::output($root, $relativeFile);
            } catch (Throwable $exception) {
                $this->fail(
                    'configuration.path_invalid',
                    'A configuration layer path is invalid.',
                    null,
                    $exception,
                );
            }
            if (!file_exists($candidate->absolute())) {
                continue;
            }
            try {
                $file = ProjectPath::file($root, $relativeFile);
                $parsedLayers[] = [
                    'source' => $source,
                    'file' => $file->relative,
                    'data' => $this->parseLayer($file),
                ];
            } catch (DiagnosticException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                $this->fail(
                    'configuration.layer_invalid',
                    sprintf('Configuration layer "%s" is invalid.', $source),
                    $relativeFile,
                    $exception,
                );
            }
        }

        return $this->resolveParsedLayers($root, $parsedLayers, $legacyComponentsRoot);
    }

    /**
     * Resolve trusted in-memory layers through the exact same schema,
     * precedence, provenance, path-confinement, and fail-closed behavior as
     * file-backed configuration. This is the neutral seam used by TYPO3
     * Extension/Site settings; it never reads global state itself.
     *
     * Layers are ordered from lowest to highest priority.
     *
     * @param array<string, array<string, mixed>> $layers source ID => data
     */
    public function resolve(string $projectRoot, array $layers): EffectiveProjectConfiguration
    {
        $root = realpath($projectRoot);
        if ($root === false || !is_dir($root)) {
            $this->fail('configuration.root_unavailable', 'The project root is unavailable.', null, null);
        }
        $parsedLayers = [];
        foreach ($layers as $source => $data) {
            if (!is_string($source) || !is_array($data) || array_is_list($data)) {
                throw new InvalidArgumentException('Configuration data layers must map stable source IDs to mappings.');
            }
            CapabilitySet::assertId($source);
            try {
                $this->assertAllowedKeys($data, ['schemaVersion', 'libraries', 'renderer', 'assets', 'preview', 'export', 'adapters', 'presets'], 'configuration layer');
                if (($data['schemaVersion'] ?? null) !== 1) {
                    throw new InvalidArgumentException('Every configuration data layer must declare schemaVersion 1.');
                }
                $nodes = 0;
                $this->assertSafeTree($data, 0, $nodes);
                $parsedLayers[] = [
                    'source' => $source,
                    'file' => null,
                    'data' => $data,
                ];
            } catch (Throwable $exception) {
                $this->fail(
                    'configuration.layer_invalid',
                    sprintf('Configuration layer "%s" is invalid.', $source),
                    null,
                    $exception,
                );
            }
        }

        return $this->resolveParsedLayers($root, $parsedLayers, $root);
    }

    /**
     * Resolve trusted portable data first and optional project-local YAML files
     * afterwards. This lets Standalone consume an explicitly selected TYPO3
     * snapshot while keeping its own configuration as a higher-priority,
     * one-way local layer.
     *
     * @param array<string, array<string, mixed>> $dataLayers
     * @param array<string, string> $fileLayers
     */
    public function loadWithDataLayers(
        string $projectRoot,
        array $dataLayers,
        array $fileLayers = ['project' => 'fractal.yaml'],
    ): EffectiveProjectConfiguration {
        $root = realpath($projectRoot);
        if ($root === false || !is_dir($root)) {
            $this->fail('configuration.root_unavailable', 'The project root is unavailable.', null, null);
        }

        $parsedLayers = [];
        foreach ($dataLayers as $source => $data) {
            if (!is_string($source) || !is_array($data) || array_is_list($data)) {
                throw new InvalidArgumentException('Configuration data layers must map stable source IDs to mappings.');
            }
            CapabilitySet::assertId($source);
            try {
                $this->assertAllowedKeys($data, ['schemaVersion', 'libraries', 'renderer', 'assets', 'preview', 'export', 'adapters', 'presets'], 'configuration layer');
                if (($data['schemaVersion'] ?? null) !== 1) {
                    throw new InvalidArgumentException('Every configuration data layer must declare schemaVersion 1.');
                }
                $nodes = 0;
                $this->assertSafeTree($data, 0, $nodes);
                $parsedLayers[] = ['source' => $source, 'file' => null, 'data' => $data];
            } catch (Throwable $exception) {
                $this->fail(
                    'configuration.layer_invalid',
                    sprintf('Configuration layer "%s" is invalid.', $source),
                    null,
                    $exception,
                );
            }
        }
        foreach ($fileLayers as $source => $relativeFile) {
            if (!is_string($source) || !is_string($relativeFile)) {
                throw new InvalidArgumentException('Configuration file layers must map stable source IDs to relative files.');
            }
            CapabilitySet::assertId($source);
            try {
                $candidate = ProjectPath::output($root, $relativeFile);
                if (!file_exists($candidate->absolute())) {
                    continue;
                }
                $file = ProjectPath::file($root, $relativeFile);
                $parsedLayers[] = [
                    'source' => $source,
                    'file' => $file->relative,
                    'data' => $this->parseLayer($file),
                ];
            } catch (DiagnosticException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                $this->fail(
                    'configuration.layer_invalid',
                    sprintf('Configuration layer "%s" is invalid.', $source),
                    $relativeFile,
                    $exception,
                );
            }
        }

        return $this->resolveParsedLayers($root, $parsedLayers, $root);
    }

    /**
     * @param list<array{source: string, file: string|null, data: array<string, mixed>}> $parsedLayers
     */
    private function resolveParsedLayers(
        string $root,
        array $parsedLayers,
        ?string $legacyComponentsRoot,
    ): EffectiveProjectConfiguration {
        $sharedAssets = 'Configuration/Fractal/assets.json';
        try {
            $previewData = (new PreviewDataCatalogue())->loadRaw($root);
            $hasSharedAssets = file_exists($root . '/' . $sharedAssets) || is_link($root . '/' . $sharedAssets);
            if ($hasSharedAssets) ProjectPath::file($root, $sharedAssets);
        } catch (Throwable $exception) {
            $this->fail('configuration.shared-preview-invalid', 'The shared preview catalogue or asset manifest is invalid.', PreviewDataCatalogue::DEFAULT_PATH, $exception);
        }
        if ($parsedLayers === []) {
            $configuration = $this->zeroConfiguration($legacyComponentsRoot ?? $root);
            if ($previewData === [] && !$hasSharedAssets) return $configuration;
            $sources = $configuration->provenance->toArray();
            $this->markProvenance($previewData, '/renderer/viewHelpers', 'preview-data', $sources);
            if ($hasSharedAssets) $this->markProvenance([$sharedAssets], '/assets/manifests', 'preview-data', $sources);
            return new EffectiveProjectConfiguration(...[
                ...get_object_vars($configuration),
                'viewHelpers' => (new PreviewTranslationCatalogue())->resolve($root, $previewData),
                'assetManifests' => $hasSharedAssets ? [ProjectPath::file($root, $sharedAssets)] : [],
                'provenance' => new ConfigurationProvenance($sources),
            ]);
        }
        if ($previewData !== [] || $hasSharedAssets) {
            array_unshift($parsedLayers, [
                'source' => 'preview-data', 'file' => PreviewDataCatalogue::DEFAULT_PATH,
                'data' => ['schemaVersion' => 1, 'renderer' => ['viewHelpers' => $previewData], ...($hasSharedAssets ? ['assets' => ['manifests' => [$sharedAssets]]] : [])],
            ]);
        }

        try {
            [$presetLayers, $parsedLayers] = $this->presetLayers($root, $parsedLayers);
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->fail(
                'configuration.preset_invalid',
                'The selected declarative preset configuration is invalid.',
                null,
                $exception,
            );
        }

        $effective = $this->defaults();
        $provenance = [];
        $this->markProvenance($effective, '', 'default', $provenance);
        // Runtime-specific defaults are lower priority than selected presets.
        // Project, extension, Site and runtime overrides retain their order.
        $defaults = array_filter($parsedLayers, static fn (array $layer): bool => $layer['source'] === 'default');
        $overrides = array_filter($parsedLayers, static fn (array $layer): bool => $layer['source'] !== 'default');
        foreach ([...$defaults, ...$presetLayers, ...$overrides] as $layer) {
            $effective = $this->merge($effective, $layer['data']);
            $this->clearProvenanceForOverlay($layer['data'], '', $provenance);
            $this->markProvenance($layer['data'], '', $layer['source'], $provenance);
        }

        try {
            return $this->build($root, $effective, new ConfigurationProvenance($provenance));
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $last = $parsedLayers[array_key_last($parsedLayers)];
            $this->fail(
                'configuration.invalid',
                'The effective project configuration is invalid.',
                $last['file'],
                $exception,
            );
        }
    }

    private function zeroConfiguration(string $componentsRoot): EffectiveProjectConfiguration
    {
        $root = realpath($componentsRoot);
        if ($root === false || !is_dir($root)) {
            $this->fail(
                'configuration.legacy_root_unavailable',
                'The legacy component root is unavailable.',
                null,
                null,
            );
        }
        $provenance = new ConfigurationProvenance([
            '/libraries/default/alias' => 'default',
            '/libraries/default/paths/templates/0' => 'default',
            '/renderer/adapter' => 'default',
            '/preview/mode' => 'default',
            '/export/profile' => 'default',
            '/export/target' => 'default',
        ]);

        return new EffectiveProjectConfiguration(
            libraries: ['default' => new LibraryConfiguration(
                'default',
                'fr',
                [ProjectPath::directory($root, '.')],
            )],
            renderer: 'standalone',
            assetManifests: [],
            previewMode: 'static',
            previewProfile: null,
            exportProfile: 'default',
            exportTarget: ProjectPath::output($root, 'build/fractal'),
            adapterSelection: AdapterSelection::none(),
            enabledAdapters: [],
            provenance: $provenance,
        );
    }

    /** @return array<string, mixed> */
    private function parseLayer(ProjectPath $file): array
    {
        $size = filesize($file->absolute());
        if (!is_int($size) || $size > self::MAX_BYTES) {
            $this->fail(
                'configuration.file_too_large',
                'A configuration layer exceeds the one MiB limit.',
                $file->relative,
                null,
            );
        }
        $contents = file_get_contents($file->absolute());
        if (!is_string($contents)) {
            $this->fail('configuration.read_failed', 'A configuration layer could not be read.', $file->relative, null);
        }
        try {
            $parsed = Yaml::parse($contents, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (ParseException $exception) {
            $line = $exception->getParsedLine();
            $this->fail(
                'configuration.yaml_invalid',
                'A configuration layer contains invalid YAML.',
                $file->relative,
                $exception,
                is_int($line) && $line > 0 ? $line : null,
            );
        }
        if (!is_array($parsed) || array_is_list($parsed)) {
            $this->fail(
                'configuration.document_invalid',
                'A configuration layer must contain a YAML mapping.',
                $file->relative,
                null,
            );
        }
        $this->assertAllowedKeys($parsed, ['schemaVersion', 'libraries', 'renderer', 'assets', 'preview', 'export', 'adapters', 'presets'], 'configuration layer');
        if (($parsed['schemaVersion'] ?? null) !== 1) {
            $this->fail(
                'configuration.unsupported_version',
                'Every configuration layer must declare schemaVersion 1.',
                $file->relative,
                null,
            );
        }
        $nodes = 0;
        $this->assertSafeTree($parsed, 0, $nodes);

        return $parsed;
    }

    /** @return array<string, mixed> */
    private function defaults(): array
    {
        return [
            'schemaVersion' => 1,
            'libraries' => [],
            'renderer' => ['adapter' => 'standalone'],
            'assets' => ['manifests' => []],
            'preview' => ['mode' => 'static', 'profile' => null],
            'export' => ['profile' => 'default', 'target' => 'build/fractal'],
            'adapters' => ['profile' => null, 'profiles' => [], 'selection' => [], 'enabled' => []],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function build(
        string $projectRoot,
        array $data,
        ConfigurationProvenance $provenance,
    ): EffectiveProjectConfiguration {
        $this->assertAllowedKeys($data, ['schemaVersion', 'libraries', 'renderer', 'assets', 'preview', 'export', 'adapters'], 'configuration');
        if (($data['schemaVersion'] ?? null) !== 1) {
            throw new InvalidArgumentException('Unsupported effective configuration version.');
        }
        $librariesData = $this->mapping($data['libraries'] ?? null, 'libraries');
        if ($librariesData === []) {
            throw new InvalidArgumentException('Configured projects require at least one named library.');
        }
        $libraries = [];
        foreach ($librariesData as $id => $libraryData) {
            CapabilitySet::assertId((string)$id);
            $library = $this->mapping($libraryData, sprintf('library %s', $id));
            $this->assertAllowedKeys($library, ['alias', 'paths', 'namespaces', 'discovery'], sprintf('library %s', $id));
            $paths = $this->mapping($library['paths'] ?? null, sprintf('library %s paths', $id));
            $this->assertAllowedKeys($paths, ['templates', 'partials', 'layouts', 'excludeTemplates'], sprintf('library %s paths', $id));
            $discovery = $this->mapping($library['discovery'] ?? [], sprintf('library %s discovery', $id));
            $this->assertAllowedKeys(
                $discovery,
                ['maximumTemplateFiles', 'sampleSize', 'minimumComponentDensity', 'broadRootConfirmed'],
                sprintf('library %s discovery', $id),
            );
            $libraries[(string)$id] = new LibraryConfiguration(
                (string)$id,
                $this->string($library['alias'] ?? null, sprintf('library %s alias', $id)),
                $this->directoryPaths($projectRoot, $paths['templates'] ?? null, true),
                $this->directoryPaths($projectRoot, $paths['partials'] ?? [], false),
                $this->directoryPaths($projectRoot, $paths['layouts'] ?? [], false),
                $this->namespaces($library['namespaces'] ?? []),
                new ComponentLibrarySource(
                    ComponentLibrarySource::EXPLICIT_CONFIGURATION,
                    'project-configuration',
                    sprintf('libraries.%s', $id),
                ),
                new LibraryRootInspectionPolicy(
                    maximumTemplateFiles: $this->integer($discovery['maximumTemplateFiles'] ?? 500, sprintf('library %s discovery maximum template files', $id)),
                    sampleSize: $this->integer($discovery['sampleSize'] ?? 12, sprintf('library %s discovery sample size', $id)),
                    minimumComponentDensity: $this->number($discovery['minimumComponentDensity'] ?? 0.25, sprintf('library %s discovery minimum component density', $id)),
                    broadRootConfirmed: $this->booleanValue($discovery['broadRootConfirmed'] ?? false, sprintf('library %s discovery broad root confirmed', $id)),
                ),
                $this->directoryPaths($projectRoot, $paths['excludeTemplates'] ?? [], false),
            );
        }

        $renderer = $this->mapping($data['renderer'] ?? null, 'renderer');
        $this->assertAllowedKeys($renderer, ['adapter', 'viewHelpers'], 'renderer');
        $rendererId = $this->stableId($renderer['adapter'] ?? null, 'renderer adapter');

        $assets = $this->mapping($data['assets'] ?? null, 'assets');
        $this->assertAllowedKeys($assets, ['manifests', 'viteBase', 'entryPrefixes'], 'assets');
        $assetManifests = array_map(
            static fn (string $path): ProjectPath => ProjectPath::file($projectRoot, $path),
            $this->stringList($assets['manifests'] ?? [], 'asset manifests'),
        );

        $preview = $this->mapping($data['preview'] ?? null, 'preview');
        $this->assertAllowedKeys($preview, ['mode', 'profile', 'interactive'], 'preview');
        $previewMode = $this->string($preview['mode'] ?? null, 'preview mode');
        $previewProfile = $this->nullableStableId($preview['profile'] ?? null, 'preview profile');
        $interactive = $this->mapping($preview['interactive'] ?? [], 'preview interactive configuration');
        $this->assertAllowedKeys($interactive, ['enabled', 'assetProviders', 'origins', 'profiles', 'assetOrigin'], 'preview interactive configuration');
        $interactiveEnabled = $interactive['enabled'] ?? false;
        if (!is_bool($interactiveEnabled)) {
            throw new InvalidArgumentException('Preview interactive enabled must be a boolean.');
        }
        $allowedAssetProviders = $this->stringList($interactive['assetProviders'] ?? [], 'preview interactive asset providers');
        $allowedOrigins = $this->stringList($interactive['origins'] ?? [], 'preview interactive origins');
        $allowedProfiles = $this->stringList($interactive['profiles'] ?? [], 'preview interactive profiles');
        $assetOrigin = isset($interactive['assetOrigin']) ? $this->string($interactive['assetOrigin'], 'preview asset origin') : null;

        $export = $this->mapping($data['export'] ?? null, 'export');
        $this->assertAllowedKeys($export, ['profile', 'target'], 'export');
        $exportProfile = $this->stableId($export['profile'] ?? null, 'export profile');
        $exportTarget = ProjectPath::output($projectRoot, $this->string($export['target'] ?? null, 'export target'));

        $adapters = $this->mapping($data['adapters'] ?? null, 'adapters');
        $this->assertAllowedKeys($adapters, ['profile', 'profiles', 'selection', 'enabled'], 'adapters');
        $profileId = $this->nullableStableId($adapters['profile'] ?? null, 'adapter profile');
        $profilesData = $this->mapping($adapters['profiles'] ?? [], 'adapter profiles');
        $profiles = [];
        foreach ($profilesData as $id => $profileData) {
            CapabilitySet::assertId((string)$id);
            $profile = $this->mapping($profileData, sprintf('adapter profile %s', $id));
            $this->assertAllowedKeys($profile, ['label', 'selection', 'enabled'], sprintf('adapter profile %s', $id));
            $profileSelection = $this->mapping($profile['selection'] ?? [], sprintf('adapter profile %s selection', $id));
            foreach ($profileSelection as $kind => $adapterId) {
                if (!is_string($kind) || !is_string($adapterId)) {
                    throw new InvalidArgumentException('Adapter profile selections must map stable IDs to stable IDs.');
                }
            }
            $profiles[(string)$id] = new AdapterProfile(
                (string)$id,
                $this->string($profile['label'] ?? null, sprintf('adapter profile %s label', $id)),
                AdapterSelection::fromBootstrapConfiguration($profileSelection),
                $this->stringList($profile['enabled'] ?? [], sprintf('adapter profile %s enabled adapters', $id)),
            );
        }
        $selection = $this->mapping($adapters['selection'] ?? [], 'adapter selection');
        foreach ($selection as $kind => $adapterId) {
            if (!is_string($kind) || !is_string($adapterId)) {
                throw new InvalidArgumentException('Adapter selections must map stable IDs to stable IDs.');
            }
        }
        $enabled = $this->stringList($adapters['enabled'] ?? [], 'enabled adapters');
        foreach ($enabled as $adapterId) {
            CapabilitySet::assertId($adapterId);
        }

        if ($profileId !== null) {
            if (!isset($profiles[$profileId])) {
                $this->fail('configuration.adapter-profile-unknown', 'The selected adapter profile is not declared.', null, null);
            }
            $profile = $profiles[$profileId];
            $selection = [...$selection, ...$profile->selection->toArray()];
            $enabled = array_values(array_unique([...$enabled, ...$profile->enabledAdapters]));
            $sources = $provenance->toArray();
            foreach ($profile->selection->toArray() as $kind => $adapterId) {
                $sources['/adapters/selection/' . $kind] = 'profile.' . $profileId;
            }
            if ($profile->enabledAdapters !== []) {
                $sources['/adapters/enabled'] = 'profile.' . $profileId;
            }
            $provenance = new ConfigurationProvenance($sources);
        }

        return new EffectiveProjectConfiguration(
            $libraries,
            $rendererId,
            $assetManifests,
            $previewMode,
            $previewProfile,
            $exportProfile,
            $exportTarget,
            AdapterSelection::fromBootstrapConfiguration($selection),
            $enabled,
            $provenance,
            $profileId,
            $profiles,
            $interactiveEnabled,
            $allowedAssetProviders,
            $allowedOrigins,
            $allowedProfiles,
            $assetOrigin,
            $this->string($assets['viteBase'] ?? '/', 'Vite public base'),
            (new PreviewTranslationCatalogue())->resolve($projectRoot, $this->mapping($renderer['viewHelpers'] ?? [], 'renderer viewHelpers')),
            $this->mapping($assets['entryPrefixes'] ?? [], 'asset entry prefixes'),
        );
    }

    /** @return array<string, string> */
    private function namespaces(mixed $value): array
    {
        $mapping = $this->mapping($value, 'namespaces');
        foreach ($mapping as $alias => $namespace) {
            if (!is_string($alias) || !is_string($namespace)) {
                throw new InvalidArgumentException('Namespaces must map aliases to PHP namespace prefixes.');
            }
        }

        return $mapping;
    }

    /** @return list<ProjectPath> */
    private function directoryPaths(string $projectRoot, mixed $value, bool $required): array
    {
        $paths = $this->stringList($value, 'library paths');
        if ($required && $paths === []) {
            throw new InvalidArgumentException('Library template paths must not be empty.');
        }

        return array_map(
            static fn (string $path): ProjectPath => ProjectPath::directory($projectRoot, $path),
            $paths,
        );
    }

    /** @return array<string, mixed> */
    private function mapping(mixed $value, string $field): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new InvalidArgumentException(sprintf('%s must be a mapping.', ucfirst($field)));
        }

        return $value;
    }

    /** @return list<string> */
    private function stringList(mixed $value, string $field): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException(sprintf('%s must be a list.', ucfirst($field)));
        }
        foreach ($value as $entry) {
            if (!is_string($entry) || $entry === '') {
                throw new InvalidArgumentException(sprintf('%s must contain non-empty strings.', ucfirst($field)));
            }
        }
        if (count($value) !== count(array_unique($value))) {
            throw new InvalidArgumentException(sprintf('%s must not contain duplicates.', ucfirst($field)));
        }

        return $value;
    }

    private function string(mixed $value, string $field): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('%s must be a non-empty string.', ucfirst($field)));
        }

        return trim($value);
    }

    private function stableId(mixed $value, string $field): string
    {
        $id = $this->string($value, $field);
        CapabilitySet::assertId($id);

        return $id;
    }

    private function nullableStableId(mixed $value, string $field): ?string
    {
        return $value === null ? null : $this->stableId($value, $field);
    }

    private function integer(mixed $value, string $field): int
    {
        if (!is_int($value)) {
            throw new InvalidArgumentException(sprintf('%s must be an integer.', ucfirst($field)));
        }

        return $value;
    }

    private function number(mixed $value, string $field): float
    {
        if (!is_float($value) && !is_int($value)) {
            throw new InvalidArgumentException(sprintf('%s must be a number.', ucfirst($field)));
        }

        return (float)$value;
    }

    private function booleanValue(mixed $value, string $field): bool
    {
        if (!is_bool($value)) {
            throw new InvalidArgumentException(sprintf('%s must be a boolean.', ucfirst($field)));
        }

        return $value;
    }

    /** @param array<string, mixed> $mapping @param list<string> $allowed */
    private function assertAllowedKeys(array $mapping, array $allowed, string $scope): void
    {
        foreach (array_keys($mapping) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new InvalidArgumentException(sprintf('Unknown %s field "%s".', $scope, (string)$key));
            }
        }
    }

    private function assertSafeTree(mixed $value, int $depth, int &$nodes): void
    {
        if (++$nodes > self::MAX_NODES || $depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException('Configuration nesting or node limit exceeded.');
        }
        if (is_object($value) || is_resource($value)) {
            throw new InvalidArgumentException('Configuration objects and resources are forbidden.');
        }
        if (!is_array($value)) {
            return;
        }
        foreach ($value as $key => $child) {
            if (is_string($key) && preg_match('/^(password|passwd|secret|token|api[_-]?key|credential)$/i', $key) === 1) {
                throw new InvalidArgumentException('Configuration secrets are forbidden.');
            }
            $this->assertSafeTree($child, $depth + 1, $nodes);
        }
    }

    private function merge(mixed $base, mixed $overlay): mixed
    {
        if (!is_array($base) || !is_array($overlay) || array_is_list($base) || array_is_list($overlay)) {
            return $overlay;
        }
        foreach ($overlay as $key => $value) {
            $base[$key] = array_key_exists($key, $base) ? $this->merge($base[$key], $value) : $value;
        }

        return $base;
    }

    /**
     * Resolve explicitly selected data-only presets before regular layers so
     * project, Extension, and Site values remain the authoritative overrides.
     *
     * @param list<array{source: string, file: string|null, data: array<string, mixed>}> $parsedLayers
     * @return array{list<array{source: string, file: null, data: array<string, mixed>}>, list<array{source: string, file: string|null, data: array<string, mixed>}>>}
     */
    private function presetLayers(string $root, array $parsedLayers): array
    {
        $raw = [];
        foreach ($parsedLayers as $layer) {
            $raw = $this->merge($raw, $layer['data']);
        }

        $presetConfiguration = $raw['presets'] ?? [];
        if (!is_array($presetConfiguration) || ($presetConfiguration !== [] && array_is_list($presetConfiguration))) {
            throw new InvalidArgumentException('Presets must be a mapping.');
        }
        $this->assertAllowedKeys($presetConfiguration, ['catalogs', 'selected'], 'presets');

        $registry = $this->presetRegistry ?? new PresetRegistry();
        $catalogs = $this->stringList($presetConfiguration['catalogs'] ?? [], 'preset catalogs');
        if ($catalogs !== []) {
            $parser = $this->presetDocumentParser ?? new PresetDocumentParser();
            $documents = [];
            foreach ($catalogs as $catalog) {
                $documents[] = $parser->parseFile(ProjectPath::file($root, $catalog)->absolute());
            }
            $registry = $registry->with($documents);
        }

        $selections = $this->presetSelections($presetConfiguration['selected'] ?? [], 'selected presets');
        $adapters = $raw['adapters'] ?? [];
        if (is_array($adapters) && ($adapters === [] || !array_is_list($adapters))) {
            $profileId = $adapters['profile'] ?? null;
            $profiles = $adapters['profiles'] ?? [];
            if (is_string($profileId) && is_array($profiles) && isset($profiles[$profileId])
                && is_array($profiles[$profileId]) && !array_is_list($profiles[$profileId])
            ) {
                $selections = [
                    ...$this->presetSelections($profiles[$profileId]['presets'] ?? [], sprintf('adapter profile %s presets', $profileId)),
                    ...$selections,
                ];
            }
        }

        $presetLayers = array_map(
            static fn (array $layer): array => ['source' => $layer['source'], 'file' => null, 'data' => $layer['data']],
            ($this->presetResolver ?? new PresetResolver())->resolve($root, $registry, $selections),
        );

        $stripped = [];
        foreach ($parsedLayers as $layer) {
            unset($layer['data']['presets']);
            $profiles = $layer['data']['adapters']['profiles'] ?? null;
            if (is_array($profiles) && ($profiles === [] || !array_is_list($profiles))) {
                foreach ($profiles as &$profile) {
                    if (is_array($profile) && !array_is_list($profile)) {
                        unset($profile['presets']);
                    }
                }
                unset($profile);
                $layer['data']['adapters']['profiles'] = $profiles;
            }
            $stripped[] = $layer;
        }

        return [$presetLayers, $stripped];
    }

    /** @return list<PresetSelection> */
    private function presetSelections(mixed $value, string $field): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException(sprintf('%s must be a list.', ucfirst($field)));
        }
        $selections = [];
        foreach ($value as $index => $selection) {
            if (!is_array($selection) || array_is_list($selection)) {
                throw new InvalidArgumentException(sprintf('%s entry %d must be a mapping.', ucfirst($field), $index));
            }
            $this->assertAllowedKeys($selection, ['id', 'options'], $field . ' entry');
            $id = $selection['id'] ?? null;
            $options = $selection['options'] ?? [];
            if (!is_string($id) || !is_array($options) || ($options !== [] && array_is_list($options))) {
                throw new InvalidArgumentException(sprintf('%s entries require a stable ID and option mapping.', ucfirst($field)));
            }
            $selections[] = new PresetSelection($id, $options);
        }

        return $selections;
    }

    /** @param array<string, string> $provenance */
    private function markProvenance(mixed $value, string $pointer, string $source, array &$provenance): void
    {
        if (!is_array($value) || $value === []) {
            $provenance[$pointer] = $source;
            return;
        }
        foreach ($value as $key => $child) {
            $escaped = str_replace(['~', '/'], ['~0', '~1'], (string)$key);
            $this->markProvenance($child, $pointer . '/' . $escaped, $source, $provenance);
        }
    }

    /** @param array<string, string> $provenance */
    private function clearProvenanceForOverlay(mixed $value, string $pointer, array &$provenance): void
    {
        unset($provenance[$pointer]);
        if (!is_array($value) || array_is_list($value) || $value === []) {
            foreach (array_keys($provenance) as $existing) {
                if ($existing === $pointer || str_starts_with($existing, $pointer . '/')) {
                    unset($provenance[$existing]);
                }
            }
            return;
        }
        foreach ($value as $key => $child) {
            $escaped = str_replace(['~', '/'], ['~0', '~1'], (string)$key);
            $this->clearProvenanceForOverlay($child, $pointer . '/' . $escaped, $provenance);
        }
    }

    private function fail(
        string $code,
        string $message,
        ?string $source,
        ?Throwable $previous,
        ?int $line = null,
    ): never {
        $location = $source !== null ? new DiagnosticLocation($source, $line) : null;
        throw new DiagnosticException([new Diagnostic(
            code: $code,
            severity: DiagnosticSeverity::ERROR,
            scope: 'configuration',
            message: $message,
            location: $location,
            remediation: 'Correct the trusted project configuration and load it again.',
        )], $previous);
    }
}
