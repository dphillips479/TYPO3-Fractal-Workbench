<?php

declare(strict_types=1);

namespace Example\Typo3Fractal;

use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Adapter\Provider\PreviewValueProviderDescriptor;
use Typo3Fractal\Adapter\Provider\PreviewValueProviderInterface;
use Typo3Fractal\Adapter\Provider\PreviewValueRequest;
use Typo3Fractal\Adapter\Provider\PreviewValueResult;
use Typo3Fractal\Adapter\Provider\ProviderKind;

final readonly class ExampleValueProvider implements PreviewValueProviderInterface
{
    public function adapterDescriptor(): AdapterDescriptor
    {
        return new AdapterDescriptor(
            id: 'example.values',
            kind: ProviderKind::VALUE,
            multiple: true,
            access: AdapterDescriptor::ACCESS_PACKAGE,
            cache: AdapterDescriptor::CACHE_NONE,
        );
    }

    public function descriptor(): PreviewValueProviderDescriptor
    {
        return new PreviewValueProviderDescriptor(
            id: 'example.values',
            outputType: 'mixed',
            cache: 'none',
            persistable: false,
        );
    }

    public function values(PreviewValueRequest $request): PreviewValueResult
    {
        return new PreviewValueResult([]);
    }
}
