<?php

declare(strict_types=1);

namespace DPhillips\SharedAuthoring\Component;

use Typo3Fractal\Component\DiscoveredComponentCollection;
use Typo3Fractal\Component\ComponentDiscovery;

/** Public class-based Fluid collection: preserves partial and layout roots on both majors. */
final class SharedComponentCollection extends DiscoveredComponentCollection
{
    protected function componentDiscovery(): ComponentDiscovery
    {
        return new ComponentDiscovery(componentAliases: ['demo' => null]);
    }

    protected function componentsRoot(): string
    {
        return dirname(__DIR__, 2) . '/Resources/Private/Components';
    }

    protected function partialRootPaths(): array
    {
        return [dirname(__DIR__, 2) . '/Resources/Private/Partials'];
    }

    protected function layoutRootPaths(): array
    {
        return [dirname(__DIR__, 2) . '/Resources/Private/Layouts'];
    }
}
