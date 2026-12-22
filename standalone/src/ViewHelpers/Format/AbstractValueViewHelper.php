<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Format;

use InvalidArgumentException;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

abstract class AbstractValueViewHelper extends AbstractViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('value', 'mixed', 'Value to format; defaults to the tag children.');
    }

    public function getContentArgumentName(): ?string
    {
        return 'value';
    }
    protected function number(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        if ((!is_int($value) && !is_float($value) && !is_string($value)) || !is_numeric($value)) {
            throw new InvalidArgumentException('Numeric formatting requires a number or numeric string.');
        }
        return (float)$value;
    }

    protected function precision(): int
    {
        $precision = (int)$this->arguments['decimals'];
        if ($precision < 0 || $precision > 100) {
            throw new InvalidArgumentException('Standalone decimal precision must be between 0 and 100.');
        }
        return $precision;
    }

    protected function encoding(): string
    {
        $encoding = strtoupper((string)$this->arguments['encoding']);
        if (!in_array($encoding, ['UTF-8', 'ISO-8859-1', 'ISO-8859-5', 'ISO-8859-15', 'CP866', 'CP1251', 'CP1252', 'KOI8-R', 'BIG5', 'GB2312', 'BIG5-HKSCS', 'SHIFT_JIS', 'SJIS', 'EUC-JP', 'MACROMAN'], true)) {
            throw new InvalidArgumentException('The requested HTML character encoding is unsupported.');
        }
        return $encoding;
    }
}
