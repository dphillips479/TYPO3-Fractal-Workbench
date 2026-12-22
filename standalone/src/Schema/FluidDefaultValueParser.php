<?php

declare(strict_types=1);

namespace Typo3Fractal\Schema;

use LogicException;
use Throwable;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContext;
use TYPO3Fluid\Fluid\Core\ViewHelper\ViewHelperResolver;
use TYPO3Fluid\Fluid\ViewHelpers\ArgumentViewHelper;

/** @internal Evaluates collection literals without running template ViewHelpers. */
final class FluidDefaultValueParser
{
    public function parseCollection(string $source): array|string
    {
        $context = new RenderingContext();
        $context->setViewHelperResolver(new class extends ViewHelperResolver {
            public function resolveViewHelperClassName(string $namespaceIdentifier, string $methodIdentifier): string
            {
                if ($namespaceIdentifier === 'f' && $methodIdentifier === 'argument') {
                    return ArgumentViewHelper::class;
                }
                throw new LogicException('Collection defaults must not execute ViewHelpers.');
            }
        });

        try {
            // Fluid treats collection literals as values inside arguments, not as
            // top-level output. Quote using Fluid's escaping rules, not HTML entities.
            $quoted = str_replace(['\\', '"'], ['\\\\', '\\"'], $source);
            $parsed = $context->getTemplateParser()->parse(
                '<f:argument name="value" type="array" default="' . $quoted . '" />',
            );
            $value = $parsed->getArgumentDefinitions()['value']->getDefaultValue();

            return is_array($value) ? $value : $source;
        } catch (Throwable) {
            // Keep unresolved expressions visible for correction in the inspector.
            return $source;
        }
    }
}
