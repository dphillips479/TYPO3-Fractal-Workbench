<?php

declare(strict_types=1);

namespace Typo3Fractal\Scenario;

use InvalidArgumentException;

final readonly class ScenarioSerializationOrder
{
    /**
     * @param array<string, list<string>> $argumentsByComponent
     * @param array<string, list<string>> $slotsByComponent
     */
    public function __construct(
        private array $argumentsByComponent = [],
        private array $slotsByComponent = [],
    ) {
        $this->validate($argumentsByComponent);
        $this->validate($slotsByComponent);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function arguments(string $componentIdentifier, array $arguments): array
    {
        return $this->orderMap($arguments, $this->argumentsByComponent[$componentIdentifier] ?? []);
    }

    /**
     * @param array<string, list<ScenarioNode>> $slots
     * @return array<string, list<ScenarioNode>>
     */
    public function slots(string $componentIdentifier, array $slots): array
    {
        return $this->orderMap($slots, $this->slotsByComponent[$componentIdentifier] ?? []);
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string> $declarationOrder
     * @return array<string, mixed>
     */
    private function orderMap(array $values, array $declarationOrder): array
    {
        $ordered = [];
        foreach ($declarationOrder as $name) {
            if (array_key_exists($name, $values)) {
                $ordered[$name] = $values[$name];
                unset($values[$name]);
            }
        }

        ksort($values, SORT_STRING);

        return [...$ordered, ...$values];
    }

    /**
     * @param array<string, list<string>> $declarations
     */
    private function validate(array $declarations): void
    {
        foreach ($declarations as $componentIdentifier => $names) {
            if (!is_string($componentIdentifier) || trim($componentIdentifier) === '') {
                throw new InvalidArgumentException('Serialization-order component identifiers must not be empty.');
            }
            if (count(array_unique($names, SORT_STRING)) !== count($names)) {
                throw new InvalidArgumentException('Serialization-order declarations must not contain duplicate names.');
            }
            foreach ($names as $name) {
                if (!is_string($name) || !ScenarioConstraints::isPropertyName($name)) {
                    throw new InvalidArgumentException('Serialization-order declaration names are invalid.');
                }
            }
        }
    }
}
