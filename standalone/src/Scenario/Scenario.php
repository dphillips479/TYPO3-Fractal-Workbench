<?php

declare(strict_types=1);

namespace Typo3Fractal\Scenario;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Validation\JsonValueNormalizer;

final readonly class Scenario implements JsonSerializable
{
    /** @var array<string, mixed> */
    private array $arguments;

    /** @var array<string, list<ScenarioNode>> */
    private array $slots;

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, list<ScenarioNode>> $slots
     */
    public function __construct(
        public string $id,
        public string $label,
        array $arguments = [],
        array $slots = [],
    ) {
        if (!ScenarioConstraints::isScenarioId($id)) {
            throw new InvalidArgumentException('Scenario IDs must satisfy the version-1 contract.');
        }
        if (!ScenarioConstraints::isLabel($label)) {
            throw new InvalidArgumentException('Scenario labels must satisfy the version-1 contract.');
        }
        $normalizedArguments = [];
        foreach ($arguments as $name => $value) {
            if (!is_string($name) || !ScenarioConstraints::isPropertyName($name)) {
                throw new InvalidArgumentException('Scenario argument names are invalid.');
            }
            $normalizedArguments[$name] = JsonValueNormalizer::normalize($value);
        }
        foreach ($slots as $name => $nodes) {
            if (!is_string($name) || !ScenarioConstraints::isPropertyName($name)) {
                throw new InvalidArgumentException('Scenario slot names are invalid.');
            }
            foreach ($nodes as $node) {
                if (!$node instanceof ScenarioNode) {
                    throw new InvalidArgumentException('Scenario slots may contain only scenario nodes.');
                }
            }
        }


        $this->arguments = JsonValueNormalizer::normalizeObjectMap($normalizedArguments);
        $this->slots = $slots;
    }

    public function withLabel(string $label): self
    {
        return new self($this->id, $label, $this->arguments, $this->slots);
    }

    /**
     * @return array<string, mixed>
     */
    public function arguments(): array
    {
        return JsonValueNormalizer::normalizeObjectMap($this->arguments);
    }

    /**
     * @return array<string, list<ScenarioNode>>
     */
    public function slots(): array
    {
        $slots = $this->slots;
        ksort($slots, SORT_STRING);

        return $slots;
    }

    /**
     * @return array{id: string, label: string, arguments: array<string, mixed>, slots: array<string, list<array<string, mixed>>>}
     */
    public function toArray(): array
    {
        $slots = [];
        foreach ($this->slots() as $name => $nodes) {
            $slots[$name] = array_map(
                static fn (ScenarioNode $node): array => $node->toArray(),
                $nodes,
            );
        }

        return [
            'id' => $this->id,
            'label' => $this->label,
            'arguments' => $this->arguments(),
            'slots' => $slots,
        ];
    }

    /**
     * @return array{id: string, label: string, arguments: object, slots: object}
     */
    public function jsonSerialize(): array
    {
        $slots = [];
        foreach ($this->slots() as $name => $nodes) {
            $slots[$name] = $nodes;
        }

        return [
            'id' => $this->id,
            'label' => $this->label,
            'arguments' => (object) $this->arguments(),
            'slots' => (object) $slots,
        ];
    }
}
