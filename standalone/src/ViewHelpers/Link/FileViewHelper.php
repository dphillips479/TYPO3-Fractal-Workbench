<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Link;

use InvalidArgumentException;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractTagBasedViewHelper;

final class FileViewHelper extends AbstractTagBasedViewHelper
{
    protected $tagName = 'a';

    public function initializeArguments(): void
    {
        parent::initializeArguments();
        $this->registerArgument('file', 'mixed', 'Public file fixture, fixture ID or URL', true);
        $this->registerArgument('download', 'bool', 'Download the public file', false, false);
        $this->registerArgument('filename', 'string', 'Alternative download filename', false, '');
        $this->registerArgument('absolute', 'bool', 'Absolute preview URL', false, false);
    }

    public function render(): string
    {
        $url = $this->renderingContext->getAttribute(StandaloneViewHelperContext::class)->urls->file($this->arguments['file'], (bool)$this->arguments['absolute']);
        $this->tag->addAttribute('href', $url);
        if ($this->arguments['download']) {
            $filename = $this->arguments['filename'];
            if (preg_match('/[\x00-\x1f\x7f\/\\\\]/', $filename)) {
                throw new InvalidArgumentException('Standalone download filenames cannot contain paths or control characters.');
            }
            $extension = pathinfo($filename, PATHINFO_EXTENSION);
            if ($extension !== '' && strtolower($extension) !== strtolower(pathinfo((string)parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION))) {
                throw new InvalidArgumentException('Standalone download filename must preserve the file extension.');
            }
            $this->tag->addAttribute('download', $filename === '' ? true : $filename);
        }
        $this->tag->setContent((string)$this->renderChildren());
        return $this->tag->render();
    }
}
