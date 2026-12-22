<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use Typo3Fractal\Adapter\AdapterDescriptor;

interface SpecialistProviderInterface
{
    public function adapterDescriptor(): AdapterDescriptor;
}
