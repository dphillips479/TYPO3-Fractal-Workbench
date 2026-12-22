<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Component\ComponentLibraryDescriptor;

final readonly class StaticComponentLibraryProvider implements ComponentLibraryProviderInterface
{
    public function __construct(
        private ComponentLibraryDescriptor $library,
        private AdapterDescriptor $adapterDescriptor,
    ) {}

    public function adapterDescriptor(): AdapterDescriptor
    {
        return $this->adapterDescriptor;
    }

    public function libraries(AdapterContext $context): iterable
    {
        yield $this->library;
    }
}
