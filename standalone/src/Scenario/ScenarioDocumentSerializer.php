<?php

declare(strict_types=1);

namespace Typo3Fractal\Scenario;

use JsonException;
use Typo3Fractal\Validation\CanonicalJsonEncoder;

final class ScenarioDocumentSerializer
{
    /**
     * @throws JsonException
     */
    public function serialize(
        ScenarioDocument $document,
        ?ScenarioSerializationOrder $order = null,
    ): string
    {
        $order ??= new ScenarioSerializationOrder();

        return CanonicalJsonEncoder::encode([
            'schemaVersion' => $document->schemaVersion,
            'component' => $document->componentIdentifier,
            'scenarios' => array_map(
                fn (Scenario $scenario): array => $this->scenario($scenario, $document->componentIdentifier, $order),
                $document->scenarios(),
            ),
        ]);
    }

    /**
     * @return array{id: string, label: string, arguments: object, slots: object}
     */
    private function scenario(
        Scenario $scenario,
        string $componentIdentifier,
        ScenarioSerializationOrder $order,
    ): array {
        return [
            'id' => $scenario->id,
            'label' => $scenario->label,
            'arguments' => (object)$order->arguments($componentIdentifier, $scenario->arguments()),
            'slots' => (object)$this->slots($scenario->slots(), $componentIdentifier, $order),
        ];
    }

    /**
     * @param array<string, list<ScenarioNode>> $slots
     * @return array<string, list<array<string, mixed>>>
     */
    private function slots(
        array $slots,
        string $componentIdentifier,
        ScenarioSerializationOrder $order,
    ): array {
        $serialized = [];
        foreach ($order->slots($componentIdentifier, $slots) as $name => $nodes) {
            $serialized[$name] = array_map(
                fn (ScenarioNode $node): array => $this->node($node, $order),
                $nodes,
            );
        }

        return $serialized;
    }

    /**
     * @return array<string, mixed>
     */
    private function node(ScenarioNode $node, ScenarioSerializationOrder $order): array
    {
        if ($node instanceof TextNode) {
            return [
                'type' => 'text',
                'text' => $node->text,
            ];
        }

        if (!$node instanceof ComponentNode) {
            throw new \LogicException('Scenario documents may contain only supported scenario nodes.');
        }

        return [
            'type' => 'component',
            'component' => $node->componentIdentifier,
            'arguments' => (object)$order->arguments($node->componentIdentifier, $node->arguments()),
            'slots' => (object)$this->slots($node->slots(), $node->componentIdentifier, $order),
        ];
    }
}
