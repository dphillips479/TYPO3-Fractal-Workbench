<?php

declare(strict_types=1);

namespace Typo3Fractal\Repository;

use JsonSerializable;
use Typo3Fractal\Scenario\ScenarioDocument;

final readonly class ScenarioReadResult implements JsonSerializable
{
    public function __construct(
        public string $componentIdentifier,
        public ScenarioDocument $document,
        public ?string $revision,
        public bool $exists,
    ) {}

    /**
     * @return array{component: string, revision: string|null, document: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'component' => $this->componentIdentifier,
            'revision' => $this->revision,
            'document' => $this->document->toArray(),
        ];
    }

    /** @return array{component: string, revision: string|null, document: ScenarioDocument} */
    public function jsonSerialize(): array
    {
        return [
            'component' => $this->componentIdentifier,
            'revision' => $this->revision,
            'document' => $this->document,
        ];
    }
}
