<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use Typo3Fractal\Component\ComponentArgument;

interface InspectorControlProviderInterface extends SpecialistProviderInterface
{
    public function control(ComponentArgument $argument, AdapterContext $context): ?ControlDescriptor;
}
