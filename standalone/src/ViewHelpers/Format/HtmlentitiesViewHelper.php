<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Format;

final class HtmlentitiesViewHelper extends AbstractValueViewHelper
{
    protected $escapeOutput = false;
    protected $escapeChildren = false;

    public function initializeArguments(): void
    {
        parent::initializeArguments();
        $this->registerArgument('keepQuotes', 'bool', 'Keep single and double quotes.', false, false);
        $this->registerArgument('encoding', 'string', 'Character encoding.', false, 'UTF-8');
        $this->registerArgument('doubleEncode', 'bool', 'Encode existing entities.', false, true);
    }

    public function render(): mixed
    {
        $value = $this->renderChildren();
        if (!is_string($value) && !$value instanceof \Stringable) return $value;
        return htmlentities((string)$value, ($this->arguments['keepQuotes'] ? ENT_NOQUOTES : ENT_QUOTES), $this->encoding(), $this->arguments['doubleEncode']);
    }
}
