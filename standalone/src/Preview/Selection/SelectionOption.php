<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Selection;

use InvalidArgumentException;
use JsonSerializable;

final readonly class SelectionOption implements JsonSerializable
{
    public function __construct(
        public string $value,
        public string $label,
        public bool $selected = false,
        public bool $compatible = true,
        public ?string $reason = null,
    ) {
        foreach ([$value, $label] as $text) {
            if ($text === '' || strlen($text) > 180
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text) === 1
            ) {
                throw new InvalidArgumentException('Selection values and labels must be bounded public text.');
            }
        }
        if (!$compatible && ($reason === null || trim($reason) === '')) {
            throw new InvalidArgumentException('Incompatible selection options require an explanation.');
        }
        if ($selected && !$compatible) {
            throw new InvalidArgumentException('An incompatible selection option cannot be active.');
        }
    }

    /** @return array{value: string, label: string, selected: bool, compatible: bool, reason: string|null} */
    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'label' => $this->label,
            'selected' => $this->selected,
            'compatible' => $this->compatible,
            'reason' => $this->reason,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
