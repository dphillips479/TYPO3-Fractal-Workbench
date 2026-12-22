<?php

declare(strict_types=1);

namespace Typo3Fractal\Registry;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;

/**
 * Typed trusted-bootstrap selection. HTTP/request payloads are never accepted by
 * the compiler and cannot name implementations, services, roots, or capabilities.
 */
final readonly class AdapterSelection implements JsonSerializable
{
    /** @var array<string, string> */
    private array $selected;

    /**
     * @param array<string, string> $selectedByKind
     */
    private function __construct(array $selectedByKind)
    {
        foreach ($selectedByKind as $kind => $adapterId) {
            if (!is_string($kind) || !is_string($adapterId)) {
                throw new InvalidArgumentException('Adapter selections must map kind IDs to adapter IDs.');
            }
            CapabilitySet::assertId($kind);
            CapabilitySet::assertId($adapterId);
        }
        ksort($selectedByKind, SORT_STRING);
        $this->selected = $selectedByKind;
    }

    /**
     * @param array<string, string> $selectedByKind
     */
    public static function fromBootstrapConfiguration(array $selectedByKind): self
    {
        return new self($selectedByKind);
    }

    public static function none(): self
    {
        return new self([]);
    }

    public function forKind(string $kind): ?string
    {
        return $this->selected[$kind] ?? null;
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return $this->selected;
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
