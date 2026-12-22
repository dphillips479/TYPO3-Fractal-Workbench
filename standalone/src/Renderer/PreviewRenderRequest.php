<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Scenario\ScenarioNode;

/**
 * Normalized render input. It contains a discovered component identity and
 * validated values, never a client-supplied filesystem path.
 */
final readonly class PreviewRenderRequest implements JsonSerializable
{
    /** @var array<string, ComponentInstanceOverride> */
    public array $instanceOverrides;

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, string|list<ScenarioNode>> $slots
     * @param array<string, array{arguments: array<string, mixed>, slots: array<string, string>}> $componentContexts
     * @param array<string, ComponentInstanceOverride|array<string, mixed>> $instanceOverrides
     */
    public function __construct(
        public string $componentIdentifier,
        public array $arguments,
        public array $slots,
        public array $componentContexts = [],
        public bool $instrumentComponentScopes = false,
        array $instanceOverrides = [],
        public string $instanceScope = '',
    ) {
        $this->instanceOverrides = ComponentInstanceOverride::normalize($instanceOverrides);
        if (trim($componentIdentifier) === '') {
            throw new InvalidArgumentException('Render requests require a component identifier.');
        }
    }

    /**
     * @return array{
     *     component: array{identifier: string},
     *     arguments: array<string, mixed>,
     *     slots: array<string, string|list<array<string, mixed>>>,
     *     componentContexts: array<string, array{arguments: array<string, mixed>, slots: array<string, string>}>,
     *     instrumentComponentScopes: bool,
     *     instances: array<string, array<string, mixed>>,
     *     instanceScope: string
     * }
     */
    public function toArray(): array
    {
        $slots = [];
        foreach ($this->slots as $name => $content) {
            $slots[$name] = is_string($content)
                ? $content
                : array_map(static fn (ScenarioNode $node): array => $node->toArray(), $content);
        }

        return [
            'component' => ['identifier' => $this->componentIdentifier],
            'arguments' => $this->arguments,
            'slots' => $slots,
            'componentContexts' => $this->componentContexts,
            'instrumentComponentScopes' => $this->instrumentComponentScopes,
            'instances' => array_map(static fn (ComponentInstanceOverride $value): array => $value->toArray(), $this->instanceOverrides),
            'instanceScope' => $this->instanceScope,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
