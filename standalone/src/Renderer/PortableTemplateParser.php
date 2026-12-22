<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use ReflectionMethod;
use TYPO3Fluid\Fluid\Core\Parser\ParsingState;
use TYPO3Fluid\Fluid\Core\Parser\TemplateParser;

/** Projects parsed argument metadata without rewriting a single source byte. */
final class PortableTemplateParser extends TemplateParser
{
    public function parse(string $templateString, ?string $templateIdentifier = null, ?string $originalTemplatePath = null): ParsingState
    {
        $state = (new ReflectionMethod(TemplateParser::class, 'parse'))->getNumberOfParameters() >= 3
            ? parent::parse($templateString, $templateIdentifier ?? '', $originalTemplatePath)
            : parent::parse($templateString, $templateIdentifier);
        $state->setArgumentDefinitions(array_map(PortableComponentDefinition::argument(...), $state->getArgumentDefinitions()));
        return $state;
    }
}
