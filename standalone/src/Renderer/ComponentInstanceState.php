<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Validation\ContractViolation;
use Typo3Fractal\Validation\ContractViolationException;
use Typo3Fractal\Value\ScenarioValueNormalizer;

/** Request-local invocation tree shared by every collection/alias in a render. */
final class ComponentInstanceState
{
    private array $stack = [];
    private array $instances = [];
    private array $consumed = [];
    private int $roots = 0;

    /** @param array<string, ComponentInstanceOverride> $overrides */
    public function __construct(private readonly string $scope, private readonly array $overrides = []) {}

    /** @return array{string, array<string, mixed>, array<string, list<\Typo3Fractal\Scenario\ScenarioNode>>} */
    public function enter(string $identifier, ComponentDefinition $definition, array $arguments): array
    {
        $parent = array_key_last($this->stack);
        $path = $parent === null ? 'root.' . ++$this->roots
            : $this->stack[$parent]['lineage'] . '.' . ++$this->stack[$parent]['children'];
        $safe = [];
        $unavailable = [];
        foreach ($arguments as $name => $value) {
            try {
                $safe[$name] = (new ScenarioValueNormalizer())->scenarioSafe($value);
            } catch (\InvalidArgumentException) {
                // Native runtime objects stay inside TYPO3 and never become client data.
                $unavailable[] = $name;
            }
        }
        $token = 'i' . hash('sha256', $this->scope . $path . $identifier . self::fingerprint($safe));
        $override = $this->overrides[$token] ?? null;
        $slots = [];
        if ($override !== null) {
            if ($override->componentIdentifier !== $identifier) {
                self::invalid('Instance component identity does not match the rendered invocation.');
            }
            $declared = $definition->argumentsByName();
            foreach ($override->arguments as $name => $value) {
                $argument = $declared[$name] ?? null;
                if ($argument === null || in_array($name, $unavailable, true)
                    || !self::matchesType($value, $argument->type)
                ) {
                    self::invalid(sprintf('Invalid argument "%s" for instance of "%s".', $name, $identifier));
                }
            }
            $arguments = array_replace($arguments, $override->arguments);
            $safe = array_replace($safe, $override->arguments);
            $slots = $override->slots;
            $this->consumed[$token] = true;
        }
        $this->instances[$token] = [
            'token' => $token, 'component' => $identifier, 'root' => $parent === null,
            'parent' => $parent === null ? null : $this->stack[$parent]['token'],
            'arguments' => $safe, 'unavailableArguments' => $unavailable, 'slots' => [],
        ];
        $this->stack[] = [
            'token' => $token, 'children' => 0,
            'lineage' => $token . self::fingerprint($override?->toArray() ?? []),
        ];
        return [$token, $arguments, $slots];
    }

    public function recordSlot(string $token, string $name, string $html): void
    {
        // Observe slots only when Fluid actually evaluates them. Never render a
        // lazy slot twice merely to populate the inspector.
        $this->instances[$token]['slots'][$name] = preg_replace('/<!--t3f-component-(?:start|end):[0-9a-f]+(?::i[0-9a-f]{64})?-->/', '', $html);
    }

    public function leave(): void
    {
        array_pop($this->stack);
    }

    public function inventory(): array
    {
        if (array_diff_key($this->overrides, $this->consumed) !== []) {
            self::invalid('Component instance is stale or was not rendered. Render the current context again.');
        }
        return array_values($this->instances);
    }

    public static function fingerprint(mixed $value): string
    {
        return hash('sha256', json_encode(self::canonical($value), JSON_THROW_ON_ERROR));
    }

    private static function canonical(mixed $value): mixed
    {
        if ($value instanceof \Typo3Fractal\Scenario\ScenarioNode) {
            $value = $value->toArray();
        }
        $object = $value instanceof \stdClass;
        if ($object) $value = get_object_vars($value);
        if (is_array($value)) {
            if ($object || !array_is_list($value)) ksort($value, SORT_STRING);
            $value = array_map(self::canonical(...), $value);
            return $object ? (object)$value : $value;
        }
        // Do not invoke native objects' serialization hooks to derive identities.
        return is_object($value) || is_resource($value) ? ['unavailable' => get_debug_type($value)] : $value;
    }

    private static function matchesType(mixed $value, ?string $type): bool
    {
        $type = $type === null ? null : trim($type);
        if ($type === null || $type === 'mixed') {
            return true;
        }
        if (str_starts_with($type, '?')) {
            return $value === null || self::matchesType($value, substr($type, 1));
        }
        if (str_contains($type, '|')) {
            foreach (explode('|', $type) as $part) {
                if (self::matchesType($value, $part)) return true;
            }
            return false;
        }
        if (str_ends_with($type, '[]') || preg_match('/^array<(.+)>$/D', $type, $collectionType) === 1) {
            if (!is_array($value) && !$value instanceof \stdClass) return false;
            $parts = isset($collectionType[1]) ? explode(',', $collectionType[1], 2) : [substr($type, 0, -2)];
            $itemType = trim($parts[count($parts) - 1]);
            foreach ((array)$value as $key => $item) {
                if (count($parts) === 2 && !self::matchesType($key, trim($parts[0]))) return false;
                if (!self::matchesType($item, $itemType)) return false;
            }
            return true;
        }
        // Overrides are already data-only; project only the explicitly supported CMS types.
        $portable = PortableComponentDefinition::type($type);
        if ($portable !== null) return self::matchesType($value, $portable);
        return match (strtolower($type)) {
            'string' => is_string($value),
            'boolean', 'bool' => is_bool($value),
            'integer', 'int' => is_int($value),
            'float', 'double', 'number' => is_int($value) || is_float($value),
            'array' => is_array($value) || $value instanceof \stdClass,
            'object' => $value instanceof \stdClass,
            'null' => $value === null,
            default => false,
        };
    }

    public static function invalid(string $message): never
    {
        throw new ContractViolationException([new ContractViolation(
            \Typo3Fractal\Validation\ViolationCode::INVALID_ARGUMENT_VALUE, '/context/instances', $message,
        )]);
    }
}
