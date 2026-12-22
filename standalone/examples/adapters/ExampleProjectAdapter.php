<?php

declare(strict_types=1);

namespace Example\Typo3Fractal;

use Typo3Fractal\Adapter\FractalProjectAdapterInterface;
use Typo3Fractal\Adapter\ProjectAdapterBuilder;

final readonly class ExampleProjectAdapter implements FractalProjectAdapterInterface
{
    public function configure(ProjectAdapterBuilder $project): void
    {
        $project
            ->addAssetProvider(new ExampleAssetProvider())
            ->addValueProvider(new ExampleValueProvider());
    }
}
