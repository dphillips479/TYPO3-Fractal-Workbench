<?php

declare(strict_types=1);

namespace Example\Typo3Fractal;

use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Adapter\Provider\AssetRequest;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Adapter\Provider\PreviewAssetProviderInterface;
use Typo3Fractal\Adapter\Provider\ProviderKind;

final readonly class ExampleAssetProvider implements PreviewAssetProviderInterface
{
    public function adapterDescriptor(): AdapterDescriptor
    {
        return new AdapterDescriptor(
            id: 'example.assets',
            kind: ProviderKind::ASSET,
            multiple: true,
            access: AdapterDescriptor::ACCESS_PACKAGE,
        );
    }

    public function supports(AssetRequest $request): bool
    {
        return false;
    }

    public function assets(AssetRequest $request): PreviewAssetCollection
    {
        return new PreviewAssetCollection([]);
    }
}
