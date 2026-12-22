<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Link;

use Typo3Fractal\Renderer\PreviewUrlResolver;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractTagBasedViewHelper;

abstract class AbstractLinkViewHelper extends AbstractTagBasedViewHelper
{
    protected $tagName = 'a';

    abstract protected function operation(): string;

    public function initializeArguments(): void
    {
        parent::initializeArguments();
        foreach (PreviewUrlResolver::argumentDefinitions($this->operation()) as $name => [$type, $required, $default]) {
            $this->registerArgument($name, $type, 'Standalone preview ' . $name, $required, $default);
        }
    }

    public function render(): string
    {
        $url = $this->renderingContext->getAttribute(StandaloneViewHelperContext::class)->urls->resolve($this->operation(), $this->arguments);
        return $this->renderLink($url);
    }

    protected function renderLink(string $url, ?string $content = null): string
    {
        $this->tag->addAttribute('href', $url);
        $this->tag->setContent($content ?? (string)$this->renderChildren());
        return $this->tag->render();
    }
}
