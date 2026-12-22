<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Image;

use InvalidArgumentException;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;
use Typo3Fractal\ViewHelpers\ImageArguments;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

final class SrcsetViewHelper extends AbstractViewHelper
{
    use ImageArguments;

    public function initializeArguments(): void
    {
        $this->registerImageArguments();
        $this->registerArgument('srcset', 'string', 'Comma separated width or density descriptors.', true);
        $this->registerArgument('referenceWidth', 'int', 'Base width for density descriptors.');
    }

    public function getContentArgumentName(): string
    {
        return 'image';
    }

    public function render(): string
    {
        $descriptors = explode(',', $this->arguments['srcset']);
        if (count($descriptors) > 32) throw new InvalidArgumentException('At most 32 srcset candidates are supported.');
        $context = $this->renderingContext->getAttribute(StandaloneViewHelperContext::class);
        $result = [];
        $type = null;
        $seen = [];
        foreach ($descriptors as $descriptor) {
            $descriptor = trim($descriptor);
            if (preg_match('/^([1-9][0-9]{0,5})w$/D', $descriptor, $matches)) {
                $width = (int)$matches[1];
                $currentType = 'w';
            } elseif (preg_match('/^((?:[1-9][0-9]*(?:\.[0-9]+)?|0?\.[0-9]+))x$/D', $descriptor, $matches)
                && (float)$matches[1] > 0 && ($this->arguments['referenceWidth'] ?? 0) > 0
            ) {
                $width = (int)round((float)$matches[1] * $this->arguments['referenceWidth']);
                $currentType = 'x';
            } else {
                throw new InvalidArgumentException('srcset requires positive width descriptors or density descriptors with referenceWidth.');
            }
            $canonical = (string)(float)$matches[1];
            if (($type !== null && $type !== $currentType) || isset($seen[$canonical])) {
                throw new InvalidArgumentException('srcset descriptors must be unique and use one descriptor type.');
            }
            $seen[$canonical] = true;
            $type = $currentType;
            $arguments = [...$this->arguments, 'width' => (string)$width];
            if (($arguments['crop'] ?? false) !== false && ($arguments['crop'] ?? '') !== '') {
                throw new InvalidArgumentException('Standalone srcset uses prepared cropVariant fixtures.');
            }
            $file = $context->image($this->arguments['image'] ?? $this->arguments['src'] ?? $this->renderChildren(), $arguments);
            if (preg_match('/[\s,]/', $file['url'])) {
                throw new InvalidArgumentException('srcset fixture URLs must encode whitespace and commas.');
            }
            $result[$descriptor] = $file['url'] . ' ' . $descriptor;
        }
        return implode(', ', $result);
    }
}
