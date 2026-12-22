<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Format;

use InvalidArgumentException;

final class PaddingViewHelper extends AbstractValueViewHelper
{
    public function initializeArguments(): void
    {
        parent::initializeArguments();
        $this->registerArgument('padLength', 'int', 'Result length in UTF-8 characters.', true);
        $this->registerArgument('padString', 'string', 'Padding string.', false, ' ');
        $this->registerArgument('padType', 'string', 'right, left or both.', false, 'right');
    }

    public function render(): string
    {
        if ($this->arguments['padLength'] > 1_048_576) {
            throw new InvalidArgumentException('Standalone padding is limited to one MiB.');
        }
        $value = (string)$this->renderChildren();
        $padding = preg_split('//u', (string)$this->arguments['padString'], -1, PREG_SPLIT_NO_EMPTY);
        $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
        if ($padding === false || $characters === false) {
            throw new InvalidArgumentException('Standalone padding requires UTF-8 text.');
        }
        $missing = (int)$this->arguments['padLength'] - count($characters);
        if ($missing <= 0 || $padding === []) return $value;
        $left = match ($this->arguments['padType']) {
            'left' => $missing,
            'both' => intdiv($missing, 2),
            default => 0,
        };
        $fill = static function (int $length) use ($padding): string {
            return str_repeat(implode('', $padding), intdiv($length, count($padding)))
                . implode('', array_slice($padding, 0, $length % count($padding)));
        };
        return $fill($left) . $value . $fill($missing - $left);
    }
}
