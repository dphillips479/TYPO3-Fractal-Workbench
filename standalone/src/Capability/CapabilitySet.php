<?php

declare(strict_types=1);

namespace Typo3Fractal\Capability;

use InvalidArgumentException;
use JsonSerializable;

final readonly class CapabilitySet implements JsonSerializable
{
    /** @var array<string, true> */
    private array $capabilities;

    /**
     * @param list<string> $capabilities
     */
    public function __construct(array $capabilities = [])
    {
        $normalized = [];
        foreach ($capabilities as $capability) {
            self::assertId($capability);
            $normalized[$capability] = true;
        }
        ksort($normalized, SORT_STRING);
        $this->capabilities = $normalized;
    }

    public function has(string $capability): bool
    {
        return isset($this->capabilities[$capability]);
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->capabilities);
    }

    /**
     * @param list<string> $capabilities
     */
    public function with(array $capabilities): self
    {
        return new self([...$this->ids(), ...$capabilities]);
    }

    /**
     * @return array<string, true>
     */
    public function toArray(): array
    {
        return $this->capabilities;
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public static function assertId(string $capability): void
    {
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $capability) !== 1) {
            throw new InvalidArgumentException('Capability IDs must be stable lowercase IDs.');
        }
    }
}
