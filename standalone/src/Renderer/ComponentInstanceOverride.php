<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use InvalidArgumentException;
use Typo3Fractal\Preview\ComponentPreviewRequest;
use Typo3Fractal\Scenario\ScenarioNode;
use Typo3Fractal\Value\ScenarioValueNormalizer;

/** Data-only changes to one invocation, identified by a server-rendered token. */
final readonly class ComponentInstanceOverride
{
    public array $arguments;

    /** @var array<string, list<ScenarioNode>> */
    public array $slots;

    public function __construct(public string $componentIdentifier, array $arguments = [], array $slots = [])
    {
        if ($componentIdentifier === '' || count($arguments) + count($slots) > 128) {
            throw new InvalidArgumentException('Invalid component instance override.');
        }
        $this->arguments = (new ScenarioValueNormalizer())->scenarioSafe($arguments);
        $slotData = [];
        foreach ($slots as $name => $nodes) {
            if (!is_array($nodes)) {
                throw new InvalidArgumentException('Instance slots require structured scenario nodes, not raw HTML.');
            }
            $slotData[$name] = [];
            foreach ($nodes as $node) {
                if ($node instanceof \Typo3Fractal\Scenario\TextNode || $node instanceof \Typo3Fractal\Scenario\ComponentNode) {
                    $node = $node->toArray();
                }
                $slotData[$name][] = (new ScenarioValueNormalizer())->scenarioSafe($node);
            }
        }
        $this->slots = (new ComponentPreviewRequest($componentIdentifier, slots: $slotData))->slots;
    }

    /** @return array<string, self> */
    public static function normalize(array $overrides): array
    {
        if (count($overrides) > 128) {
            throw new InvalidArgumentException('At most 128 component instances can be edited per request.');
        }
        $normalized = [];
        foreach ($overrides as $token => $override) {
            if (!is_string($token) || preg_match('/^i[0-9a-f]{64}$/D', $token) !== 1) {
                throw new InvalidArgumentException('Invalid component instance token.');
            }
            if ($override instanceof self) {
                $normalized[$token] = $override;
                continue;
            }
            if (!is_array($override) || array_diff(array_keys($override), ['component', 'arguments', 'slots']) !== []
                || !is_string($override['component'] ?? null)
                || !is_array($override['arguments'] ?? []) || !is_array($override['slots'] ?? [])
            ) {
                throw new InvalidArgumentException('Invalid component instance override contract.');
            }
            $normalized[$token] = new self($override['component'], $override['arguments'] ?? [], $override['slots'] ?? []);
        }
        return $normalized;
    }

    public function toArray(): array
    {
        return [
            'component' => $this->componentIdentifier,
            'arguments' => $this->arguments,
            'slots' => array_map(static fn (array $nodes): array => array_map(
                static fn (ScenarioNode $node): array => $node->toArray(), $nodes,
            ), $this->slots),
        ];
    }
}
