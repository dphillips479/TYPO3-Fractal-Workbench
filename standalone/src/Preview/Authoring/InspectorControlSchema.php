<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Authoring;

use JsonSerializable;

final readonly class InspectorControlSchema implements JsonSerializable
{
    /**
     * @param array<string, mixed> $schema
     * @param list<array<string, mixed>> $providers
     * @param list<array<string, mixed>> $diagnostics
     */
    public function __construct(
        public array $schema,
        public array $providers = [],
        public array $diagnostics = [],
    ) {}

    /** @return array{schema: array<string, mixed>, providers: list<array<string, mixed>>, diagnostics: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return [
            'schema' => $this->schema,
            'providers' => $this->providers,
            'diagnostics' => $this->diagnostics,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
