<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Registry\AdapterSelection;

final readonly class EffectiveProjectConfiguration implements JsonSerializable
{
    /**
     * @param array<string, LibraryConfiguration> $libraries
     * @param list<ProjectPath> $assetManifests
     * @param list<string> $enabledAdapters
     * @param array<string, AdapterProfile> $adapterProfiles
     */
    public function __construct(
        public array $libraries,
        public string $renderer,
        public array $assetManifests,
        public string $previewMode,
        public ?string $previewProfile,
        public string $exportProfile,
        public ProjectPath $exportTarget,
        public AdapterSelection $adapterSelection,
        public array $enabledAdapters,
        public ConfigurationProvenance $provenance,
        public ?string $adapterProfile = null,
        public array $adapterProfiles = [],
        public bool $previewInteractiveEnabled = false,
        public array $previewAllowedAssetProviders = [],
        public array $previewAllowedOrigins = [],
        public array $previewAllowedProfiles = [],
        public ?string $previewAssetOrigin = null,
        public string $viteBase = '/',
        public array $viewHelpers = [],
        public array $assetEntryPrefixes = [],
    ) {
        new \Typo3Fractal\Asset\AssetEntryPrefixes($assetEntryPrefixes);
        if ($libraries === []) {
            throw new InvalidArgumentException('Effective configuration requires at least one library.');
        }
        $aliases = [];
        foreach ($libraries as $id => $library) {
            if (!$library instanceof LibraryConfiguration || $id !== $library->id) {
                throw new InvalidArgumentException('Effective libraries must be keyed by their stable IDs.');
            }
            if (isset($aliases[$library->alias])) {
                throw new InvalidArgumentException(sprintf('Library alias "%s" is configured more than once.', $library->alias));
            }
            $aliases[$library->alias] = true;
        }
        if (!in_array($previewMode, ['static', 'interactive'], true)) {
            throw new InvalidArgumentException('Preview mode must be static or interactive.');
        }
        CapabilitySet::assertId($renderer);
        if ($previewProfile !== null) {
            CapabilitySet::assertId($previewProfile);
        }
        foreach ([...$previewAllowedAssetProviders, ...$previewAllowedProfiles] as $stableId) {
            if (!is_string($stableId)) {
                throw new InvalidArgumentException('Preview allowlists must contain stable string IDs.');
            }
            CapabilitySet::assertId($stableId);
        }
        foreach ([$previewAllowedAssetProviders, $previewAllowedOrigins, $previewAllowedProfiles] as $allowlist) {
            if (count($allowlist) !== count(array_unique($allowlist))) {
                throw new InvalidArgumentException('Preview allowlists must not contain duplicates.');
            }
        }
        foreach ($previewAllowedOrigins as $origin) {
            if (!is_string($origin) || !self::isSafeOrigin($origin)) {
                throw new InvalidArgumentException('Preview origin allowlists require exact safe HTTP(S) origins.');
            }
        }
        if ($previewAssetOrigin !== null && !self::isSafeOrigin($previewAssetOrigin)) {
            throw new InvalidArgumentException('Preview asset origin must be an exact safe HTTP(S) origin.');
        }
        new AssetPublicBase($viteBase);
        \Typo3Fractal\Renderer\StandaloneViewHelperContext::validateConfiguration($viewHelpers);
        CapabilitySet::assertId($exportProfile);
        foreach ($assetManifests as $manifest) {
            if (!$manifest instanceof ProjectPath) {
                throw new InvalidArgumentException('Asset manifests must be resolved ProjectPath instances.');
            }
        }
        foreach ($enabledAdapters as $adapterId) {
            CapabilitySet::assertId($adapterId);
        }
        if (count($enabledAdapters) !== count(array_unique($enabledAdapters))) {
            throw new InvalidArgumentException('Enabled adapters must not contain duplicates.');
        }
        foreach ($adapterProfiles as $profileId => $profile) {
            if (!$profile instanceof AdapterProfile || $profileId !== $profile->id) {
                throw new InvalidArgumentException('Adapter profiles must be keyed by their stable IDs.');
            }
        }
        if ($adapterProfile !== null && !isset($adapterProfiles[$adapterProfile])) {
            throw new InvalidArgumentException('The selected adapter profile must be declared.');
        }
    }

    public function library(string $id): LibraryConfiguration
    {
        if (!isset($this->libraries[$id])) {
            throw new InvalidArgumentException(sprintf('Unknown configured library "%s".', $id));
        }

        return $this->libraries[$id];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'libraries' => array_map(
                static fn (LibraryConfiguration $library): array => $library->toArray(),
                $this->libraries,
            ),
            'renderer' => ['adapter' => $this->renderer, ...($this->viewHelpers === [] ? [] : ['viewHelpers' => $this->viewHelpers])],
            'assets' => ['manifests' => array_map(
                static fn (ProjectPath $path): string => $path->relative,
                $this->assetManifests,
            ), ...($this->viteBase === '/' ? [] : ['viteBase' => $this->viteBase]), ...($this->assetEntryPrefixes === [] ? [] : ['entryPrefixes' => $this->assetEntryPrefixes])],
            'preview' => [
                'mode' => $this->previewMode,
                'profile' => $this->previewProfile,
                'interactive' => [
                    'enabled' => $this->previewInteractiveEnabled,
                    'assetProviders' => $this->previewAllowedAssetProviders,
                    'origins' => $this->previewAllowedOrigins,
                    'profiles' => $this->previewAllowedProfiles,
                    'assetOrigin' => $this->previewAssetOrigin,
                ],
            ],
            'export' => ['profile' => $this->exportProfile, 'target' => $this->exportTarget->relative],
            'adapters' => [
                'profile' => $this->adapterProfile,
                'profiles' => array_map(
                    static fn (AdapterProfile $profile): array => $profile->toArray(),
                    $this->adapterProfiles,
                ),
                'selection' => $this->adapterSelection->toArray(),
                'enabled' => $this->enabledAdapters,
            ],
            'provenance' => $this->provenance->toArray(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private static function isSafeOrigin(string $origin): bool
    {
        if ($origin === '' || trim($origin) !== $origin) {
            return false;
        }
        $parts = parse_url($origin);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower((string)$parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (($parts['path'] ?? '') !== '' && ($parts['path'] ?? '') !== '/')
        ) {
            return false;
        }
        $host = strtolower((string)$parts['host']);

        return strtolower((string)$parts['scheme']) === 'https'
            || in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
    }
}
