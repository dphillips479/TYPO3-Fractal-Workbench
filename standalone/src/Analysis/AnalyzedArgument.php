<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

use JsonSerializable;
use Typo3Fractal\Component\ComponentArgument;
use Typo3Fractal\Diagnostic\DiagnosticLocation;

final readonly class AnalyzedArgument implements JsonSerializable
{
    public function __construct(
        public string $name,
        public ?string $type,
        public bool $optional,
        public ?string $default,
        public ?string $description,
        public DiagnosticLocation $location,
    ) {}

    public function componentArgument(): ComponentArgument
    {
        return new ComponentArgument(
            $this->name,
            $this->type,
            $this->optional,
            $this->default,
            $this->description,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->type,
            'optional' => $this->optional,
            'default' => $this->default,
            'description' => $this->description,
            'location' => $this->location->toArray(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
