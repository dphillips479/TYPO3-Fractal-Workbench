<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\DiagnosticLocation;

final readonly class NamespaceDeclaration implements JsonSerializable
{
    public function __construct(
        public string $alias,
        public string $phpNamespace,
        public DiagnosticLocation $location,
    ) {
        if (preg_match('/^[a-z][a-z0-9]*$/D', $alias) !== 1
            || preg_match('/^[A-Z][A-Za-z0-9]*(?:\\\\[A-Z][A-Za-z0-9]*)*$/D', $phpNamespace) !== 1
        ) {
            throw new InvalidArgumentException('Fluid namespace declarations must use safe aliases and PHP namespaces.');
        }
    }

    /** @return array{alias: string, phpNamespace: string, location: array<string, mixed>} */
    public function toArray(): array
    {
        return [
            'alias' => $this->alias,
            'phpNamespace' => $this->phpNamespace,
            'location' => $this->location->toArray(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
