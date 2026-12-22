<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Renderer\ComponentInstanceOverride;
use Typo3Fractal\Scenario\ScenarioDocumentParser;
use Typo3Fractal\Scenario\ScenarioNode;
use Typo3Fractal\Validation\ContractViolation;
use Typo3Fractal\Validation\ContractViolationException;

/**
 * @phpstan-type PreviewRequestArray array{
 *     component: array{identifier: string},
 *     context: array{
 *         arguments: array<string, mixed>,
 *         slots: array<string, string|list<array<string, mixed>>>,
 *         instances?: array<string, array<string, mixed>>,
 *         instanceScope?: string,
 *         components?: array<string, array{arguments: array<string, mixed>, slots: array<string, string>}>
 *     },
 *     preview?: array{instrumentComponentScopes: true}
 * }
 */
final readonly class ComponentPreviewRequest implements JsonSerializable
{
    /**
     * @var array<string, array{arguments: array<string, mixed>, slots: array<string, string>}>
     */
    public array $componentContexts;

    /**
     * @var array<string, string|list<ScenarioNode>>
     */
    public array $slots;

    /** @var array<string, ComponentInstanceOverride> */
    public array $instanceOverrides;

    public bool $usesLegacyStringSlots;

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, string|list<ScenarioNode>|list<array<string, mixed>>> $slots
     * @param array<string, array{arguments?: array<string, mixed>, slots?: array<string, string>}> $componentContexts
     * @param array<string, ComponentInstanceOverride|array<string, mixed>> $instanceOverrides
     */
    public function __construct(
        public string $componentIdentifier,
        public array $arguments = [],
        array $slots = [],
        array $componentContexts = [],
        public bool $instrumentComponentScopes = false,
        array $instanceOverrides = [],
        public string $instanceScope = '',
    ) {
        if (trim($componentIdentifier) === '') {
            throw new InvalidArgumentException('Preview requests require a component identifier.');
        }

        $this->instanceOverrides = ComponentInstanceOverride::normalize($instanceOverrides);
        if (strlen($instanceScope) > 256) {
            throw new InvalidArgumentException('Instance scope must be bounded.');
        }
        $this->slots = self::normalizeSlots($componentIdentifier, $slots);
        $usesLegacyStringSlots = false;
        foreach ($this->slots as $content) {
            if (is_string($content)) {
                $usesLegacyStringSlots = true;
                break;
            }
        }
        $this->usesLegacyStringSlots = $usesLegacyStringSlots;
        $this->componentContexts = self::normalizeComponentContexts($componentContexts);
    }

    /** Decode structural maps as PHP arrays while preserving JSON argument values. */
    public static function fromJson(string $json): self
    {
        $object = json_decode($json, false, flags: JSON_THROW_ON_ERROR);
        if (!$object instanceof \stdClass) {
            throw new InvalidArgumentException('Preview request body must be a JSON object.');
        }
        $payload = get_object_vars($object);
        foreach (['component', 'preview'] as $key) {
            if (isset($payload[$key])) $payload[$key] = self::jsonMap($payload[$key], $key);
        }
        if (isset($payload['context'])) {
            $payload['context'] = self::jsonContext($payload['context']);
        }
        if (isset($payload['arguments'])) $payload['arguments'] = self::jsonMap($payload['arguments'], 'arguments');
        if (isset($payload['slots'])) $payload['slots'] = self::jsonSlots($payload['slots']);
        if (isset($payload['componentContexts'])) $payload['componentContexts'] = self::jsonComponents($payload['componentContexts']);
        return self::fromArray($payload);
    }

    /** @return array<string, mixed> */
    private static function jsonMap(mixed $value, string $name): array
    {
        if ($value instanceof \stdClass) return get_object_vars($value);
        // Existing callers use [] for empty structural maps; nonempty lists
        // must never be accepted as maps.
        if ($value === []) return [];
        if ($name === 'slots') throw new InvalidArgumentException('Preview request slots must be an array.');
        throw new InvalidArgumentException(sprintf('Preview %s must be an object.', $name));
    }

    /** @return array<string, mixed> */
    private static function jsonContext(mixed $value): array
    {
        $context = self::jsonMap($value, 'context');
        if (isset($context['arguments'])) $context['arguments'] = self::jsonMap($context['arguments'], 'arguments');
        if (isset($context['slots'])) $context['slots'] = self::jsonSlots($context['slots']);
        if (isset($context['components'])) $context['components'] = self::jsonComponents($context['components']);
        if (isset($context['instances'])) {
            $instances = self::jsonMap($context['instances'], 'instances');
            foreach ($instances as $token => $override) {
                $override = self::jsonMap($override, 'instance override');
                if (isset($override['arguments'])) $override['arguments'] = self::jsonMap($override['arguments'], 'instance arguments');
                if (isset($override['slots'])) $override['slots'] = self::jsonSlots($override['slots']);
                $instances[$token] = $override;
            }
            $context['instances'] = $instances;
        }
        return $context;
    }

    /** @return array<string, mixed> */
    private static function jsonComponents(mixed $value): array
    {
        $components = self::jsonMap($value, 'component contexts');
        foreach ($components as $identifier => $context) {
            $context = self::jsonMap($context, 'component context');
            if (isset($context['arguments'])) $context['arguments'] = self::jsonMap($context['arguments'], 'component arguments');
            if (isset($context['slots'])) $context['slots'] = self::jsonMap($context['slots'], 'component slots');
            $components[$identifier] = $context;
        }
        return $components;
    }

    /** @return array<string, mixed> */
    private static function jsonSlots(mixed $value): array
    {
        $slots = self::jsonMap($value, 'slots');
        foreach ($slots as $name => $nodes) {
            if (!is_array($nodes)) continue; // Legacy strings and invalid values are checked later.
            foreach ($nodes as $index => $node) {
                if (!$node instanceof \stdClass) continue;
                $node = get_object_vars($node);
                if (isset($node['arguments'])) $node['arguments'] = self::jsonMap($node['arguments'], 'node arguments');
                if (isset($node['slots'])) $node['slots'] = self::jsonSlots($node['slots']);
                $nodes[$index] = $node;
            }
            $slots[$name] = $nodes;
        }
        return $slots;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $component = $payload['component'] ?? [];
        if (!is_array($component)) {
            throw new InvalidArgumentException('Preview request component must be an array.');
        }

        $componentIdentifier = $component['identifier'] ?? $payload['componentIdentifier'] ?? null;
        if (!is_string($componentIdentifier)) {
            throw new InvalidArgumentException('Preview requests require a component identifier.');
        }

        $context = $payload['context'] ?? [];
        if (!is_array($context)) {
            throw new InvalidArgumentException('Preview request context must be an array.');
        }

        $arguments = $context['arguments'] ?? $payload['arguments'] ?? [];
        if (!is_array($arguments)) {
            throw new InvalidArgumentException('Preview request arguments must be an array.');
        }

        $slots = $context['slots'] ?? $payload['slots'] ?? [];
        if (!is_array($slots)) {
            throw new InvalidArgumentException('Preview request slots must be an array.');
        }

        $componentContexts = $context['components'] ?? $payload['componentContexts'] ?? [];
        if (!is_array($componentContexts)) {
            throw new InvalidArgumentException('Preview request component contexts must be an array.');
        }

        $preview = $payload['preview'] ?? [];
        if (!is_array($preview)) {
            throw new InvalidArgumentException('Preview request preview options must be an array.');
        }
        $instrumentComponentScopes = $preview['instrumentComponentScopes'] ?? false;
        if (!is_bool($instrumentComponentScopes)) {
            throw new InvalidArgumentException('Preview component scope instrumentation must be a boolean.');
        }

        $instances = $context['instances'] ?? [];
        $instanceScope = $context['instanceScope'] ?? '';
        if (!is_array($instances) || !is_string($instanceScope)) {
            throw new InvalidArgumentException('Invalid component instance context.');
        }

        return new self(
            $componentIdentifier,
            $arguments,
            $slots,
            self::normalizeComponentContexts($componentContexts),
            $instrumentComponentScopes,
            $instances,
            $instanceScope,
        );
    }

    /**
     * @return PreviewRequestArray
     */
    public function toArray(): array
    {
        $context = [
            'arguments' => $this->arguments,
            'slots' => self::slotsToArray($this->slots),
        ];
        if ($this->componentContexts !== []) {
            $context['components'] = $this->componentContexts;
        }

        if ($this->instanceOverrides !== []) {
            $context['instances'] = array_map(static fn (ComponentInstanceOverride $value): array => $value->toArray(), $this->instanceOverrides);
        }
        if ($this->instanceScope !== '') {
            $context['instanceScope'] = $this->instanceScope;
        }

        $request = [
            'component' => [
                'identifier' => $this->componentIdentifier,
            ],
            'context' => $context,
        ];
        if ($this->instrumentComponentScopes) {
            $request['preview'] = ['instrumentComponentScopes' => true];
        }

        return $request;
    }

    public function hasStructuredSlots(): bool
    {
        foreach ($this->slots as $content) {
            if (is_array($content)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return PreviewRequestArray
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param array<mixed> $slots
     * @return array<string, string|list<ScenarioNode>>
     */
    private static function normalizeSlots(string $componentIdentifier, array $slots): array
    {
        $legacy = [];
        $structured = [];
        foreach ($slots as $name => $content) {
            if (!is_string($name) || trim($name) === '') {
                throw new InvalidArgumentException('Preview slot names must not be empty.');
            }
            if (is_string($content)) {
                $legacy[$name] = $content;
                continue;
            }
            if (!is_array($content)) {
                throw new InvalidArgumentException(sprintf(
                    'Preview slot "%s" content must be a legacy string or structured node list.',
                    $name,
                ));
            }

            $structured[$name] = $content;
        }

        $normalized = $legacy;
        if ($structured !== []) {
            $structuredForJson = [];
            foreach ($structured as $name => $nodes) {
                $structuredForJson[$name] = self::structuredNodesForJson($nodes);
            }
            $payload = [
                'schemaVersion' => 1,
                'component' => $componentIdentifier,
                'scenarios' => [
                    (object) [
                        'id' => 'preview',
                        'label' => 'Preview',
                        'arguments' => new \stdClass(),
                        'slots' => (object) $structuredForJson,
                    ],
                ],
            ];
            $json = json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            );
            try {
                $scenario = (new ScenarioDocumentParser())->parse($json, $componentIdentifier)->scenarios()[0];
            } catch (ContractViolationException $exception) {
                $violations = [];
                foreach ($exception->violations() as $violation) {
                    $path = str_starts_with($violation->path, '/scenarios/0')
                        ? '/context' . substr($violation->path, strlen('/scenarios/0'))
                        : $violation->path;
                    $violations[] = new ContractViolation(
                        $violation->code,
                        $path,
                        $violation->message,
                        $violation->sourceComponent,
                        $violation->sourceFile,
                    );
                }
                throw new ContractViolationException($violations);
            }
            foreach ($scenario->slots() as $name => $nodes) {
                $normalized[$name] = $nodes;
            }
        }
        ksort($normalized, SORT_STRING);

        return $normalized;
    }

    /**
     * Associative HTTP decoding cannot distinguish an empty JSON object from an
     * empty JSON array. Restore only the contract's component-node map fields;
     * node lists and values inside argument maps retain their original shape.
     *
     * @param list<mixed> $nodes
     * @return list<mixed>
     */
    private static function structuredNodesForJson(array $nodes): array
    {
        $normalized = [];
        foreach ($nodes as $node) {
            if (!is_array($node) || ($node['type'] ?? null) !== 'component') {
                $normalized[] = $node;
                continue;
            }

            if (isset($node['arguments']) && is_array($node['arguments'])) {
                $node['arguments'] = (object) $node['arguments'];
            }
            if (isset($node['slots']) && is_array($node['slots'])) {
                $slots = [];
                foreach ($node['slots'] as $name => $children) {
                    $slots[$name] = is_array($children)
                        ? self::structuredNodesForJson($children)
                        : $children;
                }
                $node['slots'] = (object) $slots;
            }
            $normalized[] = $node;
        }

        return $normalized;
    }

    /**
     * @param array<string, string|list<ScenarioNode>> $slots
     * @return array<string, string|list<array<string, mixed>>>
     */
    private static function slotsToArray(array $slots): array
    {
        $normalized = [];
        foreach ($slots as $name => $content) {
            $normalized[$name] = is_string($content)
                ? $content
                : array_map(static fn (ScenarioNode $node): array => $node->toArray(), $content);
        }

        return $normalized;
    }

    /**
     * @param array<mixed> $componentContexts
     * @return array<string, array{arguments: array<string, mixed>, slots: array<string, string>}>
     */
    private static function normalizeComponentContexts(array $componentContexts): array
    {
        $normalized = [];
        foreach ($componentContexts as $identifier => $context) {
            if (!is_string($identifier) || trim($identifier) === '') {
                throw new InvalidArgumentException('Preview component context identifiers must not be empty.');
            }
            if (!is_array($context)) {
                throw new InvalidArgumentException(sprintf('Preview component context "%s" must be an array.', $identifier));
            }

            $arguments = $context['arguments'] ?? [];
            if (!is_array($arguments)) {
                throw new InvalidArgumentException(sprintf('Preview component context "%s" arguments must be an array.', $identifier));
            }

            $slots = $context['slots'] ?? [];
            if (!is_array($slots)) {
                throw new InvalidArgumentException(sprintf('Preview component context "%s" slots must be an array.', $identifier));
            }

            $normalized[$identifier] = [
                'arguments' => $arguments,
                'slots' => self::normalizeLegacySlots(
                    $slots,
                    sprintf('Preview component context "%s"', $identifier),
                ),
            ];
        }

        return $normalized;
    }

    /**
     * @param array<mixed> $slots
     * @return array<string, string>
     */
    private static function normalizeLegacySlots(array $slots, string $label): array
    {
        $normalized = [];
        foreach ($slots as $name => $content) {
            if (!is_string($name) || trim($name) === '') {
                throw new InvalidArgumentException($label . ' slot names must not be empty.');
            }
            if (!is_string($content)) {
                throw new InvalidArgumentException(sprintf('%s slot "%s" content must be a string.', $label, $name));
            }

            $normalized[$name] = $content;
        }

        return $normalized;
    }
}
