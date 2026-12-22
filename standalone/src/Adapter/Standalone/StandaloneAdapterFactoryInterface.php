<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Standalone;

use Typo3Fractal\Adapter\AdapterRegistrationSource;
use Typo3Fractal\Adapter\Provider\ProjectAdapterPlan;

interface StandaloneAdapterFactoryInterface
{
    public function create(AdapterRegistrationSource $source): ProjectAdapterPlan;
}
