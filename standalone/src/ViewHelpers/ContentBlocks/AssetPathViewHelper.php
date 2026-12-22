<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\ContentBlocks;

use InvalidArgumentException;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/** Resolve explicit public asset declarations without bootstrapping Content Blocks. */
final class AssetPathViewHelper extends AbstractViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('name', 'string', 'Content Block name, or the current data/settings name.');
    }

    public function render(): string
    {
        $name = $this->arguments['name'] ?? null;
        if ($name === null || $name === '') {
            $variables = $this->renderingContext->getVariableProvider();
            $name = $variables->getByPath('data._name') ?? $variables->getByPath('settings._content_block_name');
        }
        $context = $this->renderingContext->getAttribute(StandaloneViewHelperContext::class);
        $path = is_string($name) ? ($context->configuration['contentBlockAssets'][$name] ?? null) : null;
        if (!is_string($path)) {
            throw new InvalidArgumentException('Select a Content Block name and declare its exact public asset path in viewHelpers.contentBlockAssets.');
        }
        return $path;
    }
}
