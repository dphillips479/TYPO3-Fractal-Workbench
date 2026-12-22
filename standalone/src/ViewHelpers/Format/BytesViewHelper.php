<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Format;

use InvalidArgumentException;

final class BytesViewHelper extends AbstractValueViewHelper
{
    public function initializeArguments(): void
    {
        parent::initializeArguments();
        $this->registerArgument('decimals', 'int', 'Decimal places.', false, 0);
        $this->registerArgument('decimalSeparator', 'string', 'Decimal separator.', false, '.');
        $this->registerArgument('thousandsSeparator', 'string', 'Thousands separator.', false, ',');
        $this->registerArgument('units', 'string', 'Comma-separated units.', false, 'B,KB,MB,GB,TB,PB,EB,ZB,YB');
    }

    public function render(): string
    {
        $input = $this->renderChildren();
        $value = is_numeric($input) ? max(0, (float)$input) : 0.0;
        if (!is_finite($value)) {
            throw new InvalidArgumentException('Byte counts must be finite.');
        }
        $units = array_values(array_filter(array_map(trim(...), explode(',', (string)$this->arguments['units'])), static fn (string $unit): bool => $unit !== ''));
        if (count($units) > 32 || $units === []) {
            throw new InvalidArgumentException('Byte units must contain between 1 and 32 non-empty units.');
        }
        $unit = 0;
        while ($value > 0 && $value < 1) {
            $value *= 1024;
            --$unit;
        }
        while (abs($value) >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            ++$unit;
        }

        return number_format(round($value, 4 * $this->precision()), $this->precision(), (string)$this->arguments['decimalSeparator'], (string)$this->arguments['thousandsSeparator']) . ' ' . ($units[$unit] ?? '');
    }
}
