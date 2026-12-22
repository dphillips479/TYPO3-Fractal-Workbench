<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use InvalidArgumentException;

use const SORT_STRING;

final readonly class UsageInventoryRequest
{
    /** @var list<string> */
    public array $components;

    /** @param list<string> $components */
    public function __construct(array $components)
    {
        if (count($components) > 10000 || count($components) !== count(array_unique($components))) {
            throw new InvalidArgumentException('Usage inventory component IDs must be unique and bounded.');
        }
        foreach ($components as $component) {
            GraphIdentifier::assertQualified($component);
        }
        sort($components, SORT_STRING);
        $this->components = array_values($components);
    }
}
