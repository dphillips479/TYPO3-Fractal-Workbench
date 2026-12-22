<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class ResolvedFractalConfiguration implements JsonSerializable
{
    public const SCHEMA_VERSION = 1;

    /** @var array<string, ResolvedConfigurationValue> */
    private array $values;

    /**
     * @param array<string, ResolvedConfigurationValue> $values
     */
    public function __construct(
        public EffectiveProjectConfiguration $effective,
        public string $runtime,
        public ?string $sourceSite,
        array $values,
        public ?string $sourceSnapshotFingerprint = null,
        public bool $sourceSnapshotStale = false,
    ) {
        CapabilitySet::assertId($runtime);
        if ($sourceSite !== null && ($sourceSite === '' || strlen($sourceSite) > 128
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $sourceSite) !== 1
        )) {
            throw new InvalidArgumentException('Resolved configuration source Site identifier is invalid.');
        }
        foreach ($values as $pointer => $value) {
            if (!$value instanceof ResolvedConfigurationValue || $pointer !== $value->pointer) {
                throw new InvalidArgumentException('Resolved configuration values must be keyed by their JSON pointers.');
            }
        }
        if ($sourceSnapshotFingerprint !== null
            && preg_match('/^[0-9a-f]{64}$/D', $sourceSnapshotFingerprint) !== 1
        ) {
            throw new InvalidArgumentException('Resolved configuration snapshot fingerprint is invalid.');
        }
        if ($sourceSnapshotStale && $sourceSnapshotFingerprint === null) {
            throw new InvalidArgumentException('A stale snapshot state requires a source fingerprint.');
        }
        ksort($values, SORT_STRING);
        $this->values = $values;
    }

    /**
     * Build a fully inspectable resolved model from the existing typed
     * configuration without changing its runtime behavior.
     *
     * @param array<string, ResolvedConfigurationValue> $overrides
     */
    public static function fromEffective(
        EffectiveProjectConfiguration $effective,
        string $runtime,
        ?string $sourceSite = null,
        array $overrides = [],
        ?string $sourceSnapshotFingerprint = null,
        bool $sourceSnapshotStale = false,
    ): self {
        $public = $effective->toArray();
        unset($public['schemaVersion'], $public['provenance']);
        $values = [];
        self::flatten($public, '', $values, $effective->provenance);
        foreach ($overrides as $pointer => $override) {
            if (!$override instanceof ResolvedConfigurationValue || $pointer !== $override->pointer) {
                throw new InvalidArgumentException('Resolved configuration overrides must be keyed value records.');
            }
            if (!isset($values[$pointer])) {
                throw new InvalidArgumentException(sprintf('Resolved configuration override "%s" does not address an effective value.', $pointer));
            }
            $values[$pointer] = $override;
        }

        return new self(
            $effective,
            $runtime,
            $sourceSite,
            $values,
            $sourceSnapshotFingerprint,
            $sourceSnapshotStale,
        );
    }

    public function value(string $pointer): ResolvedConfigurationValue
    {
        if (!isset($this->values[$pointer])) {
            throw new InvalidArgumentException(sprintf('Unknown resolved configuration pointer "%s".', $pointer));
        }

        return $this->values[$pointer];
    }

    /** @return array<string, ResolvedConfigurationValue> */
    public function values(): array
    {
        return $this->values;
    }

    public function settingsFingerprint(): string
    {
        $effective = $this->effective->toArray();
        unset($effective['provenance']);
        $effective = self::canonicalize($effective);

        return hash('sha256', json_encode($effective, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $effective = $this->effective->toArray();
        unset($effective['provenance']);

        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'runtime' => $this->runtime,
            'sourceSite' => $this->sourceSite,
            'settingsFingerprint' => $this->settingsFingerprint(),
            'sourceSnapshot' => $this->sourceSnapshotFingerprint === null ? null : [
                'settingsFingerprint' => $this->sourceSnapshotFingerprint,
                'stale' => $this->sourceSnapshotStale,
            ],
            'effective' => $effective,
            'values' => array_map(
                static fn (ResolvedConfigurationValue $value): array => $value->toArray(),
                $this->values,
            ),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param array<array-key, mixed> $value
     * @param array<string, ResolvedConfigurationValue> $values
     */
    private static function flatten(
        array $value,
        string $pointer,
        array &$values,
        ConfigurationProvenance $provenance,
    ): void {
        if ($value === []) {
            $resolvedPointer = $pointer !== '' ? $pointer : '/';
            if ($resolvedPointer !== '/') {
                $values[$resolvedPointer] = self::resolvedValue($resolvedPointer, [], $provenance);
            }
            return;
        }
        foreach ($value as $key => $item) {
            $child = $pointer . '/' . self::escapePointerToken((string)$key);
            if (is_array($item) && $item !== []) {
                self::flatten($item, $child, $values, $provenance);
                continue;
            }
            $values[$child] = self::resolvedValue($child, $item, $provenance);
        }
    }

    private static function resolvedValue(
        string $pointer,
        mixed $value,
        ConfigurationProvenance $provenance,
    ): ResolvedConfigurationValue {
        $source = self::provenanceSource($pointer, $provenance) ?? 'default';

        return new ResolvedConfigurationValue(
            $pointer,
            $value,
            new ResolvedConfigurationOrigin($source, self::sourceLabel($source)),
        );
    }

    private static function provenanceSource(string $pointer, ConfigurationProvenance $provenance): ?string
    {
        $candidate = $pointer;
        while ($candidate !== '') {
            $source = $provenance->sourceFor($candidate);
            if ($source !== null) {
                return $source;
            }
            $separator = strrpos($candidate, '/');
            $candidate = $separator === false ? '' : substr($candidate, 0, $separator);
        }

        return $provenance->sourceFor('');
    }

    private static function sourceLabel(string $source): string
    {
        return match ($source) {
            'default' => 'Safe Fractal default',
            'extension' => 'TYPO3 Extension settings',
            'site' => 'TYPO3 Site settings',
            'runtime' => 'Explicit runtime selection',
            'snapshot' => 'Explicit TYPO3 Site snapshot',
            'package' => 'Package configuration',
            'project' => 'Project configuration',
            'local' => 'Local configuration',
            default => 'Configuration source ' . $source,
        };
    }

    private static function escapePointerToken(string $token): string
    {
        return str_replace(['~', '/'], ['~0', '~1'], $token);
    }

    private static function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $key => $item) {
            $value[$key] = self::canonicalize($item);
        }

        return $value;
    }
}
