<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Uri;

use Typo3Fractal\Renderer\PreviewUrlResolver;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

abstract class AbstractUriViewHelper extends AbstractViewHelper
{
    abstract protected function operation(): string;

    public function initializeArguments(): void
    {
        foreach (PreviewUrlResolver::argumentDefinitions($this->operation()) as $name => [$type, $required, $default]) {
            $this->registerArgument($name, $type, 'Standalone preview ' . $name, $required, $default);
        }
    }

    public function render(): string
    {
        return $this->renderingContext->getAttribute(StandaloneViewHelperContext::class)->urls->resolve($this->operation(), $this->arguments);
    }
}
