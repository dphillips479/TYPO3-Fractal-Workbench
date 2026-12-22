<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;
use Typo3Fractal\Metadata\ComponentLifecycleMetadata;

final readonly class ComponentCatalogueSnapshot implements JsonSerializable
{
    /** @var array<string, array{arguments: list<array{name: string, type: ?string, optional: bool}>, slots: list<string>, status: ?string, replacement: ?string}> */
    private array $components;

    /**
     * @param array<string, array{arguments: list<array{name: string, type: ?string, optional: bool}>, slots: list<string>, status: ?string, replacement: ?string}> $components
     */
    public function __construct(public string $id, array $components)
    {
        if (strlen($id) > 120 || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]*$/D', $id) !== 1) {
            throw new InvalidArgumentException('Catalogue snapshot IDs must be bounded stable public IDs.');
        }
        if (count($components) > 10000) {
            throw new InvalidArgumentException('Catalogue snapshots accept at most 10,000 components.');
        }
        ksort($components, SORT_STRING);
        foreach ($components as $component => &$contract) {
            GraphIdentifier::assertQualified($component);
            if (!is_array($contract)
                || array_keys($contract) !== ['arguments', 'slots', 'status', 'replacement']
                || !is_array($contract['arguments'])
                || !is_array($contract['slots'])
                || ($contract['status'] !== null && !is_string($contract['status']))
                || ($contract['replacement'] !== null && !is_string($contract['replacement']))
            ) {
                throw new InvalidArgumentException('Catalogue snapshot component contracts are invalid.');
            }
            if ($contract['status'] !== null && !in_array($contract['status'], ComponentLifecycleMetadata::statuses(), true)) {
                throw new InvalidArgumentException('Catalogue snapshot lifecycle status is unsupported.');
            }
            $argumentNames = [];
            foreach ($contract['arguments'] as $argument) {
                if (!is_array($argument)
                    || array_keys($argument) !== ['name', 'type', 'optional']
                    || !is_string($argument['name'])
                    || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $argument['name']) !== 1
                    || ($argument['type'] !== null && !is_string($argument['type']))
                    || !is_bool($argument['optional'])
                    || isset($argumentNames[$argument['name']])
                ) {
                    throw new InvalidArgumentException('Catalogue snapshot arguments are invalid.');
                }
                if ($argument['type'] !== null
                    && (strlen($argument['type']) > 120
                        || PublicDiagnosticText::redact($argument['type']) !== trim($argument['type']))
                ) {
                    throw new InvalidArgumentException('Catalogue snapshot argument types must be bounded public text.');
                }
                $argumentNames[$argument['name']] = true;
            }
            usort($contract['arguments'], static fn (array $left, array $right): int => strcmp($left['name'], $right['name']));
            $slotNames = [];
            foreach ($contract['slots'] as $slot) {
                if (!is_string($slot)
                    || preg_match('/^[A-Za-z_][A-Za-z0-9_-]*$/D', $slot) !== 1
                    || isset($slotNames[$slot])
                ) {
                    throw new InvalidArgumentException('Catalogue snapshot slots are invalid.');
                }
                $slotNames[$slot] = true;
            }
            sort($contract['slots'], SORT_STRING);
            if ($contract['replacement'] !== null) {
                GraphIdentifier::assertQualified($contract['replacement']);
            }
        }
        unset($contract);
        $this->components = $components;
    }

    public static function fromGraph(string $id, ComponentGraph $graph): self
    {
        $components = [];
        foreach ($graph->nodes() as $node) {
            $replacement = $node->lifecycle?->replacement;
            if ($replacement !== null) {
                $replacement = GraphIdentifier::qualify($node->libraryAlias, $replacement);
            }
            $components[$node->id] = [
                'arguments' => $node->arguments,
                'slots' => $node->slots,
                'status' => $node->lifecycle?->status,
                'replacement' => $replacement,
            ];
        }

        return new self($id, $components);
    }

    /** @return array<string, array{arguments: list<array{name: string, type: ?string, optional: bool}>, slots: list<string>, status: ?string, replacement: ?string}> */
    public function components(): array
    {
        return $this->components;
    }

    /** @return array{schemaVersion: 1, id: string, components: array<string, mixed>} */
    public function toArray(): array
    {
        return ['schemaVersion' => 1, 'id' => $this->id, 'components' => $this->components];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
