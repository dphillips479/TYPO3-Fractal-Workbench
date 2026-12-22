<?php

declare(strict_types=1);

namespace Typo3Fractal\Scenario;

use InvalidArgumentException;
use Typo3Fractal\Validation\JsonValueNormalizer;

final readonly class ComponentNode implements ScenarioNode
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
        public string $componentIdentifier,
        array $arguments = [],
        array $slots = [],
    ) {
        if (!ScenarioConstraints::isComponentIdentifier($componentIdentifier)) {
            throw new InvalidArgumentException('Component nodes require a valid component identifier.');
        }
        $normalizedArguments = [];
        foreach ($arguments as $name => $value) {
            if (!is_string($name) || !ScenarioConstraints::isPropertyName($name)) {
                throw new InvalidArgumentException('Component node argument names are invalid.');
            }
            $normalizedArguments[$name] = JsonValueNormalizer::normalize($value);
        }
        foreach ($slots as $name => $nodes) {
            if (!is_string($name) || !ScenarioConstraints::isPropertyName($name)) {
                throw new InvalidArgumentException('Component node slot names are invalid.');
            }
            foreach ($nodes as $node) {
                if (!$node instanceof ScenarioNode) {
                    throw new InvalidArgumentException('Component node slots may contain only scenario nodes.');
                }
            }
        }

        $this->arguments = JsonValueNormalizer::normalizeObjectMap($normalizedArguments);
        $this->slots = $slots;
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
     * @return array{type: 'component', component: string, arguments: array<string, mixed>, slots: array<string, list<array<string, mixed>>>}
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
            'type' => 'component',
            'component' => $this->componentIdentifier,
            'arguments' => $this->arguments(),
            'slots' => $slots,
        ];
    }

    /**
     * @return array{type: 'component', component: string, arguments: object, slots: object}
     */
    public function jsonSerialize(): array
    {
        $slots = [];
        foreach ($this->slots() as $name => $nodes) {
            $slots[$name] = $nodes;
        }

        return [
            'type' => 'component',
            'component' => $this->componentIdentifier,
            'arguments' => (object) $this->arguments(),
            'slots' => (object) $slots,
        ];
    }
}
