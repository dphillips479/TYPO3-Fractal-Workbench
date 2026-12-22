<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Format;

/** Deliberately emits decoded HTML; templates must supply trusted content. */
final class HtmlentitiesDecodeViewHelper extends AbstractValueViewHelper
{
    protected $escapeOutput = false;
    protected $escapeChildren = false;

    public function initializeArguments(): void
    {
        parent::initializeArguments();
        $this->registerArgument('keepQuotes', 'bool', 'Keep quote entities.', false, false);
        $this->registerArgument('encoding', 'string', 'Character encoding.', false, 'UTF-8');
    }

    public function render(): mixed
    {
        $value = $this->renderChildren();
        if (!is_string($value) && !$value instanceof \Stringable) return $value;
        return html_entity_decode((string)$value, ($this->arguments['keepQuotes'] ? ENT_NOQUOTES : ENT_COMPAT), $this->encoding());
    }
}
