<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

use JsonSerializable;
use Typo3Fractal\Diagnostic\DiagnosticLocation;

final readonly class AnalyzedSlot implements JsonSerializable
{
    public function __construct(public string $name, public DiagnosticLocation $location) {}

    /** @return array{name: string, location: array<string, mixed>} */
    public function toArray(): array
    {
        return ['name' => $this->name, 'location' => $this->location->toArray()];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
