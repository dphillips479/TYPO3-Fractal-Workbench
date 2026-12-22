<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class FractalConfigurationSnapshot implements JsonSerializable
{
    public const SCHEMA_VERSION = 1;
    public const KIND = 'typo3-fractal-site-snapshot';

    /**
     * @param array<string, mixed> $configuration
     * @param list<string> $capabilityRequirements
     * @param list<string> $unavailableCapabilities
     */
    public function __construct(
        public string $sourceSite,
        public string $settingsFingerprint,
        private array $configuration,
        public array $capabilityRequirements = [],
        public array $unavailableCapabilities = [],
    ) {
        if ($sourceSite === '' || strlen($sourceSite) > 128
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $sourceSite) !== 1
        ) {
            throw new InvalidArgumentException('Snapshot source Site identifier is invalid.');
        }
        if (preg_match('/^[0-9a-f]{64}$/D', $settingsFingerprint) !== 1) {
            throw new InvalidArgumentException('Snapshot settings fingerprint is invalid.');
        }
        if (($configuration['schemaVersion'] ?? null) !== 1 || array_is_list($configuration)) {
            throw new InvalidArgumentException('Snapshot configuration must be a schema-v1 mapping.');
        }
        $portable = $configuration;
        if (isset($portable['assets']['entryPrefixes'])) {
            new \Typo3Fractal\Asset\AssetEntryPrefixes($portable['assets']['entryPrefixes']);
            $portable['assets']['entryPrefixes'] = 'explicit-package-source-identities';
        }
        $preview = $portable['renderer']['viewHelpers'] ?? null;
        if ($preview !== null) {
            if (!is_array($preview)) throw new InvalidArgumentException('Snapshot viewHelpers must be a mapping.');
            \Typo3Fractal\Renderer\StandaloneViewHelperContext::validateConfiguration($preview);
            // These typed fields are explicitly public URLs, not filesystem paths.
            foreach (['pages', 'actions', 'resources', 'files', 'contentBlockAssets'] as $field) {
                if (isset($preview[$field])) $preview[$field] = 'explicit-typed-public-fixtures';
            }
            if (isset($preview['translations'])) $preview['translations'] = 'explicit-public-label-catalogue';
            if (isset($preview['baseUri'])) $preview['baseUri'] = 'public-url';
            $portable['renderer']['viewHelpers'] = $preview;
        }
        $this->assertPortable($portable);
        $this->assertCapabilities($capabilityRequirements, 'required');
        $this->assertCapabilities($unavailableCapabilities, 'unavailable');
        if (array_intersect($capabilityRequirements, $unavailableCapabilities) !== []) {
            throw new InvalidArgumentException('Snapshot capabilities cannot be both required and unavailable.');
        }
    }

    /** @return array<string, mixed> */
    public function configuration(): array
    {
        return $this->configuration;
    }

    public function isStaleAgainst(?string $expectedFingerprint): bool
    {
        if ($expectedFingerprint === null) {
            return false;
        }
        if (preg_match('/^[0-9a-f]{64}$/D', $expectedFingerprint) !== 1) {
            throw new InvalidArgumentException('Expected snapshot fingerprint is invalid.');
        }

        return !hash_equals($expectedFingerprint, $this->settingsFingerprint);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'kind' => self::KIND,
            'sourceSite' => $this->sourceSite,
            'settingsFingerprint' => $this->settingsFingerprint,
            'configuration' => $this->configuration,
            'capabilityRequirements' => $this->capabilityRequirements,
            'unavailableCapabilities' => $this->unavailableCapabilities,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** @param list<string> $capabilities */
    private function assertCapabilities(array $capabilities, string $label): void
    {
        if (!array_is_list($capabilities) || count($capabilities) !== count(array_unique($capabilities))) {
            throw new InvalidArgumentException(sprintf('Snapshot %s capabilities must be a unique list.', $label));
        }
        $sorted = $capabilities;
        sort($sorted, SORT_STRING);
        if ($sorted !== $capabilities) {
            throw new InvalidArgumentException(sprintf('Snapshot %s capabilities must be sorted.', $label));
        }
        foreach ($capabilities as $capability) {
            if (!is_string($capability)) {
                throw new InvalidArgumentException('Snapshot capabilities must be stable string IDs.');
            }
            CapabilitySet::assertId($capability);
        }
    }

    private function assertPortable(mixed $value, string $key = ''): void
    {
        if ($key !== '' && preg_match('/(?:password|secret|token|credential|api.?key|private.?key|cookie|session|content|record|service|class|implementation)/i', $key) === 1) {
            throw new InvalidArgumentException('Snapshot configuration contains a forbidden non-portable field.');
        }
        if (is_string($value)) {
            if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1
                || str_starts_with($value, '/')
                || str_starts_with($value, '\\\\')
                || preg_match('/^[A-Za-z]:[\\\\\/]/D', $value) === 1
                || preg_match('~^(?:file|phar)://~i', $value) === 1
                || preg_match('~(?:^|[\\\\/])\.\.(?:[\\\\/]|$)~', $value) === 1
            ) {
                throw new InvalidArgumentException('Snapshot configuration contains a machine-specific or unsafe path.');
            }
            return;
        }
        if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
            return;
        }
        if (!is_array($value)) {
            throw new InvalidArgumentException('Snapshot configuration contains a non-JSON value.');
        }
        foreach ($value as $childKey => $childValue) {
            if (!is_int($childKey) && !is_string($childKey)) {
                throw new InvalidArgumentException('Snapshot configuration contains an invalid key.');
            }
            $this->assertPortable($childValue, (string)$childKey);
        }
    }
}
