<?php

declare(strict_types=1);

namespace Typo3Fractal\Repository;

use JsonSerializable;
use Typo3Fractal\Scenario\ScenarioDocument;

final readonly class ScenarioWriteResult implements JsonSerializable
{
    public function __construct(
        public string $componentIdentifier,
        public ScenarioDocument $document,
        public string $revision,
    ) {}

    /**
     * @return array{component: string, revision: string, document: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'component' => $this->componentIdentifier,
            'revision' => $this->revision,
            'document' => $this->document->toArray(),
        ];
    }

    /** @return array{component: string, revision: string, document: ScenarioDocument} */
    public function jsonSerialize(): array
    {
        return [
            'component' => $this->componentIdentifier,
            'revision' => $this->revision,
            'document' => $this->document,
        ];
    }
}
