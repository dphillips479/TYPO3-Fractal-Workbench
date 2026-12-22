<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use InvalidArgumentException;
use JsonSerializable;

use const SORT_STRING;

final readonly class ComponentGraphEdge implements JsonSerializable
{
    public const TEMPLATE = 'template';
    public const SCENARIO = 'scenario';
    public const REPLACEMENT = 'replacement';

    /** @var list<string> */
    public array $scenarioIds;

    /** @param list<string> $scenarioIds */
    public function __construct(
        public string $source,
        public string $target,
        public string $type,
        array $scenarioIds = [],
    ) {
        GraphIdentifier::assertQualified($source);
        GraphIdentifier::assertQualified($target);
        if (!in_array($type, [self::TEMPLATE, self::SCENARIO, self::REPLACEMENT], true)) {
            throw new InvalidArgumentException('Graph edge type is unsupported.');
        }
        if (count($scenarioIds) > 512 || count($scenarioIds) !== count(array_unique($scenarioIds))) {
            throw new InvalidArgumentException('Graph edge scenario evidence must be unique and bounded.');
        }
        foreach ($scenarioIds as $scenarioId) {
            if (!is_string($scenarioId)
                || strlen($scenarioId) > 360
                || preg_match('/^[a-z][a-z0-9]*:[A-Za-z0-9._-]+#[A-Za-z0-9._-]+$/D', $scenarioId) !== 1
            ) {
                throw new InvalidArgumentException('Graph edge scenario evidence must use qualified component#scenario IDs.');
            }
        }
        sort($scenarioIds, SORT_STRING);
        $this->scenarioIds = array_values($scenarioIds);
    }

    public function crossLibrary(): bool
    {
        return GraphIdentifier::alias($this->source) !== GraphIdentifier::alias($this->target);
    }

    /** @return array{source: string, target: string, type: string, scenarioIds: list<string>, crossLibrary: bool} */
    public function toArray(): array
    {
        return [
            'source' => $this->source,
            'target' => $this->target,
            'type' => $this->type,
            'scenarioIds' => $this->scenarioIds,
            'crossLibrary' => $this->crossLibrary(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
