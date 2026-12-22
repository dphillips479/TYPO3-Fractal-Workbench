<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ResolvedConfigurationValue implements JsonSerializable
{
    public const STATUS_RESOLVED = 'resolved';
    public const STATUS_AUTOMATIC = 'automatic';
    public const STATUS_LEGACY = 'legacy';
    public const STATUS_UNAVAILABLE = 'unavailable';
    public const STATUS_CONFLICT = 'conflict';

    /**
     * @param scalar|array<array-key, mixed>|null $value
     * @param list<ResolvedConfigurationOrigin> $conflicts
     */
    public function __construct(
        public string $pointer,
        public mixed $value,
        public ResolvedConfigurationOrigin $origin,
        public string $status = self::STATUS_RESOLVED,
        public array $conflicts = [],
    ) {
        if ($pointer === '' || !str_starts_with($pointer, '/')) {
            throw new InvalidArgumentException('Resolved configuration values require a non-root JSON pointer.');
        }
        if (!in_array($status, self::statuses(), true)) {
            throw new InvalidArgumentException('Resolved configuration value status is unsupported.');
        }
        if (!$this->isSerializableValue($value)) {
            throw new InvalidArgumentException('Resolved configuration values must contain only JSON-compatible data.');
        }
        foreach ($conflicts as $conflict) {
            if (!$conflict instanceof ResolvedConfigurationOrigin) {
                throw new InvalidArgumentException('Resolved configuration conflicts must contain origin records.');
            }
        }
        if ($status === self::STATUS_CONFLICT && $conflicts === []) {
            throw new InvalidArgumentException('A conflicting resolved value must identify at least one conflicting origin.');
        }
        if ($status !== self::STATUS_CONFLICT && $conflicts !== []) {
            throw new InvalidArgumentException('Only conflicting resolved values may expose conflicting origins.');
        }
    }

    /** @return list<string> */
    public static function statuses(): array
    {
        return [
            self::STATUS_RESOLVED,
            self::STATUS_AUTOMATIC,
            self::STATUS_LEGACY,
            self::STATUS_UNAVAILABLE,
            self::STATUS_CONFLICT,
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'pointer' => $this->pointer,
            'value' => $this->value,
            'origin' => $this->origin->toArray(),
            'status' => $this->status,
            'conflicts' => array_map(
                static fn (ResolvedConfigurationOrigin $origin): array => $origin->toArray(),
                $this->conflicts,
            ),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private function isSerializableValue(mixed $value): bool
    {
        if ($value === null || is_scalar($value)) {
            return true;
        }
        if (!is_array($value)) {
            return false;
        }
        foreach ($value as $key => $item) {
            if ((!is_int($key) && !is_string($key)) || !$this->isSerializableValue($item)) {
                return false;
            }
        }

        return true;
    }
}
