<?php

declare(strict_types=1);

namespace Example\Typo3Fractal;

use Typo3Fractal\Adapter\AdapterRegistrationSource;
use Typo3Fractal\Adapter\ProjectAdapterBuilder;
use Typo3Fractal\Adapter\Provider\ProjectAdapterPlan;
use Typo3Fractal\Adapter\Standalone\StandaloneAdapterFactoryInterface;

final readonly class ExampleStandaloneAdapterFactory implements StandaloneAdapterFactoryInterface
{
    public function create(AdapterRegistrationSource $source): ProjectAdapterPlan
    {
        return ProjectAdapterBuilder::fromAdapter(new ExampleProjectAdapter(), $source);
    }
}
