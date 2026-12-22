<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Link;

use InvalidArgumentException;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;

final class TypolinkViewHelper extends AbstractLinkViewHelper
{
    protected function operation(): string
    {
        return 'typolink';
    }

    public function initializeArguments(): void
    {
        parent::initializeArguments();
        foreach (['target', 'class', 'title', 'textWrap'] as $name) {
            $this->registerArgument($name, 'string', 'Typolink ' . $name, false, '');
        }
        $this->registerArgument('parts-as', 'string', 'Variable containing the resolved typolink parts', false, 'typoLinkParts');
    }

    public function render(): string
    {
        $parts = $this->renderingContext->getAttribute(StandaloneViewHelperContext::class)->urls->typolink($this->arguments['parameter'], $this->arguments);
        foreach (['target', 'class', 'title'] as $name) {
            $value = $this->arguments[$name] !== '' ? $this->arguments[$name] : $parts[$name];
            if ($value !== '') {
                $this->tag->addAttribute($name, $value);
            }
        }
        $variables = $this->renderingContext->getVariableProvider();
        $name = $this->arguments['parts-as'];
        $existed = $variables->exists($name);
        $previous = $existed ? $variables->get($name) : null;
        $variables->add($name, $parts);
        try {
            $content = (string)$this->renderChildren();
        } finally {
            $variables->remove($name);
            if ($existed) {
                $variables->add($name, $previous);
            }
        }
        if ($content === '') {
            $content = htmlspecialchars($parts['url'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        if ($this->arguments['textWrap'] !== '') {
            $wrap = explode('|', $this->arguments['textWrap'], 2);
            if (count($wrap) !== 2) {
                throw new InvalidArgumentException('Standalone typolink textWrap must contain a | separator.');
            }
            $content = $wrap[0] . $content . $wrap[1];
        }
        return $this->renderLink($parts['url'], $content);
    }
}
