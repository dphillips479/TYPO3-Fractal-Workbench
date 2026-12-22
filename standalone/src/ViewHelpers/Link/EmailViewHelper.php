<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Link;

use Typo3Fractal\Renderer\StandaloneViewHelperContext;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractTagBasedViewHelper;

final class EmailViewHelper extends AbstractTagBasedViewHelper
{
    protected $tagName = 'a';

    public function initializeArguments(): void
    {
        parent::initializeArguments();
        $this->registerArgument('email', 'string', 'Destination email address', true);
        foreach (['subject', 'body', 'cc', 'bcc'] as $name) {
            $this->registerArgument($name, 'string', 'Mailto ' . $name, false, '');
        }
    }

    public function render(): string
    {
        $headers = [];
        foreach (['subject', 'body', 'cc', 'bcc'] as $name) {
            $headers[$name] = $this->arguments[$name];
        }
        $url = $this->renderingContext->getAttribute(StandaloneViewHelperContext::class)->urls->email($this->arguments['email'], $headers);
        $this->tag->addAttribute('href', $url);
        $content = (string)$this->renderChildren();
        $this->tag->setContent($content !== '' ? $content : htmlspecialchars($this->arguments['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        return $this->tag->render();
    }
}
