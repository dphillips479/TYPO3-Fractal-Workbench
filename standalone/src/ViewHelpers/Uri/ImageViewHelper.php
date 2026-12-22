<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Uri;

use Typo3Fractal\ViewHelpers\ImageArguments;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

final class ImageViewHelper extends AbstractViewHelper
{
    use ImageArguments;

    public function initializeArguments(): void
    {
        $this->registerImageArguments();
    }

    public function render(): string
    {
        return $this->resolveImage()['url'];
    }
}
