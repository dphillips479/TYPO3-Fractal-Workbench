<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Component;

use DPhillips\Typo3Fractal\Service\ComponentRootResolver;
use Typo3Fractal\Component\DiscoveredComponentCollection;

final class FractalComponentCollection extends DiscoveredComponentCollection
{
    protected function componentsRoot(): string
    {
        return (new ComponentRootResolver())->componentsRoot();
    }
}
