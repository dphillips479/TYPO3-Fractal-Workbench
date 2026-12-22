<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

interface PreviewAssetProviderInterface extends SpecialistProviderInterface
{
    public function supports(AssetRequest $request): bool;

    public function assets(AssetRequest $request): PreviewAssetCollection;
}
