<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use Typo3Fractal\Component\ComponentLibraryDescriptor;

interface ComponentLibraryProviderInterface extends SpecialistProviderInterface
{
    /** @return iterable<ComponentLibraryDescriptor> */
    public function libraries(AdapterContext $context): iterable;
}
