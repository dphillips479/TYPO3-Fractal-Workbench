<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use Typo3Fractal\Renderer\PreviewRenderRequest;

final readonly class PreviewContextRequest
{
    public function __construct(
        public AdapterContext $context,
        public PreviewRenderRequest $renderRequest,
    ) {}
}
