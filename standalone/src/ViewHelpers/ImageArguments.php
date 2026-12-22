<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers;

trait ImageArguments
{
    protected function registerImageArguments(): void
    {
        foreach (['src', 'width', 'height', 'minWidth', 'minHeight', 'maxWidth', 'maxHeight', 'fileExtension'] as $name) {
            $this->registerArgument($name, 'string', 'Standalone image ' . $name . '.');
        }
        $this->registerArgument('image', 'mixed', 'A data-only file fixture or configured ID.');
        $this->registerArgument('treatIdAsReference', 'bool', 'Use the reference:ID fixture.', false, false);
        $this->registerArgument('crop', 'mixed', 'Only false or no override is portable.');
        $this->registerArgument('cropVariant', 'string', 'Prepared crop variant.', false, 'default');
        $this->registerArgument('absolute', 'bool', 'Resolve against configured baseUri.', false, false);
    }

    /** @return array<string, mixed> */
    protected function resolveImage(): array
    {
        foreach (['minWidth', 'minHeight', 'maxWidth', 'maxHeight'] as $name) {
            if (($this->arguments[$name] ?? '') !== '' && ($this->arguments[$name] ?? null) !== null) {
                throw new \InvalidArgumentException('Standalone images require prepared variants with width/height; ' . $name . ' processing requires TYPO3.');
            }
        }
        if (($this->arguments['crop'] ?? false) !== false && ($this->arguments['crop'] ?? '') !== '') {
            throw new \InvalidArgumentException('Standalone images use prepared cropVariant fixtures; arbitrary crop processing requires TYPO3.');
        }
        $image = $this->arguments['image'] ?? null;
        $src = $this->arguments['src'] ?? null;
        if ($image !== null && $src !== null && $src !== '') {
            throw new \InvalidArgumentException('Specify either image or src.');
        }
        return $this->renderingContext->getAttribute(\Typo3Fractal\Renderer\StandaloneViewHelperContext::class)
            ->image($image ?? $src, $this->arguments);
    }
}
