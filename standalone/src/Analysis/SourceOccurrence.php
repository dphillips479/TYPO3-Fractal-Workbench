<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

use Typo3Fractal\Diagnostic\DiagnosticLocation;

/** @internal */
final readonly class SourceOccurrence
{
    /** @param array<string, string> $arguments */
    public function __construct(
        public string $alias,
        public string $name,
        public array $arguments,
        public int $offset,
        public DiagnosticLocation $location,
    ) {}

    public function identity(): string
    {
        return $this->alias . ':' . $this->name;
    }
}
