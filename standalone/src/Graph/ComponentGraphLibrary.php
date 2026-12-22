<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use InvalidArgumentException;
use Typo3Fractal\Component\ComponentDefinition;

final readonly class ComponentGraphLibrary
{
    /** @var list<ComponentDefinition> */
    public array $components;

    /** @param list<ComponentDefinition> $components */
    public function __construct(public string $id, public string $alias, array $components)
    {
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $id) !== 1
            || preg_match('/^[a-z][a-z0-9]*$/D', $alias) !== 1
        ) {
            throw new InvalidArgumentException('Graph libraries require stable IDs and Fluid aliases.');
        }
        $componentIds = [];
        foreach ($components as $component) {
            if (!$component instanceof ComponentDefinition || isset($componentIds[$component->identifier])) {
                throw new InvalidArgumentException('Graph libraries accept uniquely identified component definitions.');
            }
            $componentIds[$component->identifier] = true;
        }
        usort($components, static fn (ComponentDefinition $left, ComponentDefinition $right): int => strcmp($left->identifier, $right->identifier));
        $this->components = array_values($components);
    }
}
