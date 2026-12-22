<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\DiagnosticLocation;

final readonly class ComponentReference implements JsonSerializable
{
    public string $identifier;

    public function __construct(
        public string $alias,
        string $identifier,
        public DiagnosticLocation $location,
    ) {
        if (preg_match('/^[a-z][a-z0-9]*$/D', $alias) !== 1
            || preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]*$/D', $identifier) !== 1
        ) {
            throw new InvalidArgumentException('Component references require a stable alias and identifier.');
        }
        $this->identifier = implode('.', array_map(lcfirst(...), explode('.', $identifier)));
    }

    public function qualifiedIdentifier(): string
    {
        return $this->alias . ':' . $this->identifier;
    }

    /** @return array{alias: string, identifier: string, qualifiedIdentifier: string, location: array<string, mixed>} */
    public function toArray(): array
    {
        return [
            'alias' => $this->alias,
            'identifier' => $this->identifier,
            'qualifiedIdentifier' => $this->qualifiedIdentifier(),
            'location' => $this->location->toArray(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
