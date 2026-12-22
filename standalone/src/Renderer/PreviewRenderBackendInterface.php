<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

interface PreviewRenderBackendInterface
{
    public function id(): string;

    public function capabilities(): RenderCapabilities;

    public function render(PreviewRenderRequest $request): PreviewRenderResult;
}
