<?php

declare(strict_types=1);

namespace Typo3Fractal\Fixture;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class FixtureDefinition implements JsonSerializable
{
    /** @param list<string> $capabilities @param array<string, mixed> $data */
    public function __construct(
        public string $id,
        public string $qualifier,
        public array $capabilities,
        public array $data,
    ) {
        CapabilitySet::assertId($id);
        if (!in_array($qualifier, ['positive', 'boundary', 'empty', 'invalid'], true)) {
            throw new InvalidArgumentException('Fixture qualifiers are closed to documented evidence classes.');
        }
        foreach ($capabilities as $capability) {
            CapabilitySet::assertId($capability);
        }
        if (count($capabilities) !== count(array_unique($capabilities))) {
            throw new InvalidArgumentException('Fixture capabilities must be unique.');
        }
        json_encode($data, JSON_THROW_ON_ERROR);
    }

    public function compatibleWith(CapabilitySet $available): bool
    {
        foreach ($this->capabilities as $capability) {
            if (!$available->has($capability)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['id' => $this->id, 'qualifier' => $this->qualifier, 'capabilities' => $this->capabilities, 'data' => $this->data];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
