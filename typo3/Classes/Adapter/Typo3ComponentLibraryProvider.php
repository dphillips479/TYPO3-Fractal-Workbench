<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Adapter;

use DPhillips\Typo3Fractal\Configuration\Typo3CompiledFluidConfiguration;
use DPhillips\Typo3Fractal\DependencyInjection\AsTypo3FractalAdapter;
use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Adapter\Provider\ComponentLibraryProviderInterface;
use Typo3Fractal\Adapter\Provider\ProviderKind;
use Typo3Fractal\Capability\CapabilityRequirement;

#[AsTypo3FractalAdapter]
final readonly class Typo3ComponentLibraryProvider implements ComponentLibraryProviderInterface
{
    public function __construct(private Typo3CompiledFluidConfiguration $compiledFluidConfiguration) {}

    public function adapterDescriptor(): AdapterDescriptor
    {
        return new AdapterDescriptor(
            id: 'typo3.component-library',
            kind: ProviderKind::LIBRARY,
            requirements: new CapabilityRequirement(['fluid.core', 'runtime.typo3']),
            provides: ['library.typo3'],
            multiple: true,
            access: AdapterDescriptor::ACCESS_PACKAGE,
        );
    }

    public function libraries(AdapterContext $context): iterable
    {
        if ($context->runtime !== 'typo3') {
            return;
        }
        yield from $this->compiledFluidConfiguration->libraries($context->siteIdentifier);
    }
}
