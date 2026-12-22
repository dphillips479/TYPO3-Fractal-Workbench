<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Format;

use InvalidArgumentException;

final class CurrencyViewHelper extends AbstractValueViewHelper
{
    public function initializeArguments(): void
    {
        $this->registerArgument('currencySign', 'string', 'Currency symbol.', false, '');
        $this->registerArgument('decimalSeparator', 'string', 'Decimal separator.', false, ',');
        $this->registerArgument('thousandsSeparator', 'string', 'Thousands separator.', false, '.');
        $this->registerArgument('decimals', 'int', 'Decimal places.', false, 2);
        $this->registerArgument('prependCurrency', 'bool', 'Place currency first.', false, false);
        $this->registerArgument('separateCurrency', 'bool', 'Separate currency by a space.', false, true);
        $this->registerArgument('useDash', 'bool', 'Replace a zero fractional part with a dash.', false, false);
    }

    public function getContentArgumentName(): ?string
    {
        return null;
    }

    public function render(): string
    {
        $input = $this->renderChildren();
        if (!is_scalar($input) && $input !== null) throw new InvalidArgumentException('Numeric formatting requires a number or scalar string.');
        $value = (float)$input;
        if (!is_finite($value)) {
            throw new InvalidArgumentException('Currency values must be finite.');
        }
        $precision = $this->precision();
        $number = number_format($value, $precision, (string)$this->arguments['decimalSeparator'], (string)$this->arguments['thousandsSeparator']);
        if ($this->arguments['useDash'] && $value === floor($value)) {
            $number = explode((string)$this->arguments['decimalSeparator'], $number)[0] . $this->arguments['decimalSeparator'] . '—';
        }
        $symbol = $this->arguments['currencySign'];
        if ($symbol === '') {
            return $number;
        }
        $space = $this->arguments['separateCurrency'] ? ' ' : '';

        return $this->arguments['prependCurrency'] ? $symbol . $space . $number : $number . $space . $symbol;
    }
}
