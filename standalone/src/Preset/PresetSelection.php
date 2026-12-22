<?php

declare(strict_types=1);

namespace Typo3Fractal\Preset;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class PresetSelection implements JsonSerializable
{
    /** @param array<string, mixed> $options */
    public function __construct(public string $id, public array $options = [])
    {
        CapabilitySet::assertId($id);
        if ($options !== [] && array_is_list($options)) {
            throw new InvalidArgumentException('Preset options must be a mapping.');
        }
    }

    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'options' => $this->options];
    }
}
