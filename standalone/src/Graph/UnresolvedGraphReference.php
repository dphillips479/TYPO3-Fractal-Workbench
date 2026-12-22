<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use InvalidArgumentException;
use JsonSerializable;

final readonly class UnresolvedGraphReference implements JsonSerializable
{
    public function __construct(
        public string $source,
        public string $target,
        public string $type,
        public ?string $scenarioId = null,
    ) {
        GraphIdentifier::assertQualified($source);
        GraphIdentifier::assertQualified($target);
        if (!in_array($type, [ComponentGraphEdge::TEMPLATE, ComponentGraphEdge::SCENARIO, ComponentGraphEdge::REPLACEMENT], true)) {
            throw new InvalidArgumentException('Unresolved graph reference type is unsupported.');
        }
        if ($scenarioId !== null
            && preg_match('/^[a-z][a-z0-9]*:[A-Za-z0-9._-]+#[A-Za-z0-9._-]+$/D', $scenarioId) !== 1
        ) {
            throw new InvalidArgumentException('Unresolved scenario evidence must be a qualified component#scenario ID.');
        }
    }

    /** @return array{source: string, target: string, type: string, scenarioId: ?string} */
    public function toArray(): array
    {
        return [
            'source' => $this->source,
            'target' => $this->target,
            'type' => $this->type,
            'scenarioId' => $this->scenarioId,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
