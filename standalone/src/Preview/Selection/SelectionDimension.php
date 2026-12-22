<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Selection;

use InvalidArgumentException;
use JsonSerializable;

final readonly class SelectionDimension implements JsonSerializable
{
    /** @param list<SelectionOption> $options */
    public function __construct(
        public string $key,
        public string $label,
        public array $options,
        public bool $inherited = false,
        public ?string $source = null,
    ) {
        if (!in_array($key, ['id', 'library', 'language', 'theme', 'adapterProfile'], true)) {
            throw new InvalidArgumentException('Review selection dimensions are closed to known safe query keys.');
        }
        if ($label === '' || strlen($label) > 120 || $options === []) {
            throw new InvalidArgumentException('Selection dimensions require a bounded label and at least one option.');
        }
        $values = [];
        $selected = 0;
        foreach ($options as $option) {
            if (!$option instanceof SelectionOption || isset($values[$option->value])) {
                throw new InvalidArgumentException('Selection dimension options must be typed and unique.');
            }
            $values[$option->value] = true;
            $selected += (int)$option->selected;
        }
        if ($selected !== 1) {
            throw new InvalidArgumentException('Selection dimensions require exactly one compatible active option.');
        }
    }

    public function selected(): SelectionOption
    {
        foreach ($this->options as $option) {
            if ($option->selected) {
                return $option;
            }
        }
        throw new \LogicException('A validated selection dimension always has an active option.');
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'options' => array_map(static fn (SelectionOption $option): array => $option->toArray(), $this->options),
            'selected' => $this->selected()->value,
            'inherited' => $this->inherited,
            'source' => $this->source,
            'visible' => count($this->options) > 1,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
