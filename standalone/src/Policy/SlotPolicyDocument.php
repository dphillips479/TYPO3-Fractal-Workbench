<?php

declare(strict_types=1);

namespace Typo3Fractal\Policy;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Scenario\ScenarioConstraints;

final readonly class SlotPolicyDocument implements JsonSerializable
{
    /**
     * @param array<string, SlotPolicy> $slots
     */
    public function __construct(
        private array $slots = [],
        public int $schemaVersion = 1,
    ) {
        if ($schemaVersion !== 1) {
            throw new InvalidArgumentException('Only slot-policy schema version 1 is supported.');
        }
        foreach ($slots as $name => $policy) {
            if (!is_string($name) || !ScenarioConstraints::isPropertyName($name)) {
                throw new InvalidArgumentException('Slot policy names are invalid.');
            }
            if (!$policy instanceof SlotPolicy) {
                throw new InvalidArgumentException('Slot policy documents may contain only slot policies.');
            }
        }
    }

    /**
     * @return array<string, SlotPolicy>
     */
    public function slots(): array
    {
        $slots = $this->slots;
        ksort($slots, SORT_STRING);

        return $slots;
    }

    public function forSlot(string $slotName): ?SlotPolicy
    {
        return $this->slots[$slotName] ?? null;
    }

    /**
     * @return array{schemaVersion: 1, slots: array<string, array{text: bool, components: list<string>, categories: list<string>}>}
     */
    public function toArray(): array
    {
        $slots = [];
        foreach ($this->slots() as $name => $policy) {
            $slots[$name] = $policy->toArray();
        }

        return [
            'schemaVersion' => $this->schemaVersion,
            'slots' => $slots,
        ];
    }

    /**
     * @return array{schemaVersion: 1, slots: object}
     */
    public function jsonSerialize(): array
    {
        return [
            'schemaVersion' => $this->schemaVersion,
            'slots' => (object) $this->slots(),
        ];
    }
}
