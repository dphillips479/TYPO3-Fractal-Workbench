<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class ConfigurationProvenance implements JsonSerializable
{
    /** @var array<string, string> */
    private array $sources;

    /** @param array<string, string> $sources */
    public function __construct(array $sources)
    {
        foreach ($sources as $pointer => $source) {
            if (!is_string($pointer) || ($pointer !== '' && !str_starts_with($pointer, '/'))) {
                throw new InvalidArgumentException('Configuration provenance keys must be JSON pointers.');
            }
            CapabilitySet::assertId($source);
        }
        ksort($sources, SORT_STRING);
        $this->sources = $sources;
    }

    public function sourceFor(string $pointer): ?string
    {
        return $this->sources[$pointer] ?? null;
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return $this->sources;
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
