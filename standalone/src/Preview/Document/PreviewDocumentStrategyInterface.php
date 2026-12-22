<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Document;

use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;

interface PreviewDocumentStrategyInterface
{
    public function policy(PreviewAssetCollection $assets): PreviewDocumentPolicy;
}
