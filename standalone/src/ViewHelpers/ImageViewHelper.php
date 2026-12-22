<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers;

use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractTagBasedViewHelper;

final class ImageViewHelper extends AbstractTagBasedViewHelper
{
    use ImageArguments;

    protected $tagName = 'img';

    public function initializeArguments(): void
    {
        parent::initializeArguments();
        $this->registerImageArguments();
    }

    public function render(): string
    {
        $file = $this->resolveImage();
        $this->tag->addAttribute('src', $file['url']);
        foreach (['width', 'height', 'title'] as $name) {
            if (isset($file[$name]) && !array_key_exists($name, $this->additionalArguments)) {
                $this->tag->addAttribute($name, $file[$name]);
            }
        }
        if (!array_key_exists('alt', $this->additionalArguments)
            && !array_key_exists('alt', $this->arguments['additionalAttributes'] ?? [])
        ) {
            $this->tag->addAttribute('alt', $file['alternative'] ?? '');
        }
        return $this->tag->render();
    }
}
