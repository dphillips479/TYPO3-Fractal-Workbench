<?php

declare(strict_types=1);

namespace Typo3Fractal\Control;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class ControlChoice implements JsonSerializable
{
    public string $label;

    public function __construct(
        public string|int|float|bool|null $value,
        string $label,
    ) {
        if (is_float($value) && !is_finite($value)) {
            throw new InvalidArgumentException('Control choice values must be finite JSON scalars.');
        }
        $this->label = PublicDiagnosticText::required($label, 'control choice label');
    }

    /** @return array{value: string|int|float|bool|null, label: string} */
    public function toArray(): array
    {
        return ['value' => $this->value, 'label' => $this->label];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
