<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\Diagnostic;

use const SORT_STRING;

final readonly class ComponentGraph implements JsonSerializable
{
    /** @var list<ComponentGraphNode> */
    private array $nodes;

    /** @var list<ComponentGraphEdge> */
    private array $edges;

    /** @var list<UnresolvedGraphReference> */
    private array $unresolved;

    /** @var list<list<string>> */
    private array $cycles;

    /** @var list<UsageEvidence> */
    private array $usageEvidence;

    /** @var list<UsageInventoryAdapterResult> */
    private array $usageAdapters;

    /** @var list<Diagnostic> */
    private array $diagnostics;

    /**
     * @param list<ComponentGraphNode> $nodes
     * @param list<ComponentGraphEdge> $edges
     * @param list<UnresolvedGraphReference> $unresolved
     * @param list<list<string>> $cycles
     * @param list<UsageEvidence> $usageEvidence
     * @param list<UsageInventoryAdapterResult> $usageAdapters
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(
        array $nodes,
        array $edges = [],
        array $unresolved = [],
        array $cycles = [],
        array $usageEvidence = [],
        array $usageAdapters = [],
        array $diagnostics = [],
    ) {
        if (count($nodes) > 10000 || count($edges) > 100000 || count($usageEvidence) > 10000) {
            throw new InvalidArgumentException('Component graph exceeds its public contract bounds.');
        }
        $nodeIds = [];
        foreach ($nodes as $node) {
            if (!$node instanceof ComponentGraphNode || isset($nodeIds[$node->id])) {
                throw new InvalidArgumentException('Component graph nodes must be typed and uniquely identified.');
            }
            $nodeIds[$node->id] = true;
        }
        usort($nodes, static fn (ComponentGraphNode $left, ComponentGraphNode $right): int => strcmp($left->id, $right->id));
        $edgeIds = [];
        foreach ($edges as $edge) {
            if (!$edge instanceof ComponentGraphEdge || !isset($nodeIds[$edge->source], $nodeIds[$edge->target])) {
                throw new InvalidArgumentException('Component graph edges must connect known typed nodes.');
            }
            $key = $edge->type . '|' . $edge->source . '|' . $edge->target;
            if (isset($edgeIds[$key])) {
                throw new InvalidArgumentException('Component graph edges must be unique by type and endpoints.');
            }
            $edgeIds[$key] = true;
        }
        usort($edges, self::compareEdges(...));
        foreach ($unresolved as $reference) {
            if (!$reference instanceof UnresolvedGraphReference || !isset($nodeIds[$reference->source])) {
                throw new InvalidArgumentException('Unresolved graph references require a known source node.');
            }
        }
        usort($unresolved, static fn (UnresolvedGraphReference $left, UnresolvedGraphReference $right): int => strcmp(
            implode('|', [$left->source, $left->target, $left->type, $left->scenarioId ?? '']),
            implode('|', [$right->source, $right->target, $right->type, $right->scenarioId ?? '']),
        ));
        foreach ($cycles as &$cycle) {
            if (!is_array($cycle) || $cycle === [] || count($cycle) !== count(array_unique($cycle))) {
                throw new InvalidArgumentException('Graph cycle groups must be non-empty unique component lists.');
            }
            foreach ($cycle as $component) {
                if (!is_string($component) || !isset($nodeIds[$component])) {
                    throw new InvalidArgumentException('Graph cycles must reference known components.');
                }
            }
            sort($cycle, SORT_STRING);
        }
        unset($cycle);
        usort($cycles, static fn (array $left, array $right): int => strcmp(implode('|', $left), implode('|', $right)));
        $evidenceIds = [];
        foreach ($usageEvidence as $evidence) {
            if (!$evidence instanceof UsageEvidence || !isset($nodeIds[$evidence->component])) {
                throw new InvalidArgumentException('Usage evidence must target a known graph component.');
            }
            $key = $evidence->providerId . '|' . $evidence->evidenceId . '|' . $evidence->component;
            if (isset($evidenceIds[$key])) {
                throw new InvalidArgumentException('Usage evidence must be unique by provider, evidence ID, and component.');
            }
            $evidenceIds[$key] = true;
        }
        usort($usageEvidence, static fn (UsageEvidence $left, UsageEvidence $right): int => strcmp(
            $left->providerId . '|' . $left->evidenceId . '|' . $left->component,
            $right->providerId . '|' . $right->evidenceId . '|' . $right->component,
        ));
        $adapterIds = [];
        foreach ($usageAdapters as $adapter) {
            if (!$adapter instanceof UsageInventoryAdapterResult || isset($adapterIds[$adapter->id])) {
                throw new InvalidArgumentException('Usage adapter results must be typed and uniquely identified.');
            }
            $adapterIds[$adapter->id] = true;
        }
        usort($usageAdapters, static fn (UsageInventoryAdapterResult $left, UsageInventoryAdapterResult $right): int => strcmp($left->id, $right->id));
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('Component graph diagnostics must use the shared diagnostic contract.');
            }
        }
        $this->nodes = array_values($nodes);
        $this->edges = array_values($edges);
        $this->unresolved = array_values($unresolved);
        $this->cycles = array_values($cycles);
        $this->usageEvidence = array_values($usageEvidence);
        $this->usageAdapters = array_values($usageAdapters);
        $this->diagnostics = array_values($diagnostics);
    }

    /** @return list<ComponentGraphNode> */
    public function nodes(): array
    {
        return $this->nodes;
    }

    /** @return list<ComponentGraphEdge> */
    public function edges(): array
    {
        return $this->edges;
    }

    /** @return list<UsageEvidence> */
    public function usageEvidence(): array
    {
        return $this->usageEvidence;
    }

    /** @return list<string> */
    public function dependenciesOf(string $component): array
    {
        $this->requireNode($component);
        $dependencies = [];
        foreach ($this->compositionEdges() as $edge) {
            if ($edge->source === $component) {
                $dependencies[$edge->target] = true;
            }
        }
        $result = array_keys($dependencies);
        sort($result, SORT_STRING);

        return $result;
    }

    /** @return list<string> */
    public function dependantsOf(string $component): array
    {
        $this->requireNode($component);
        $dependants = [];
        foreach ($this->compositionEdges() as $edge) {
            if ($edge->target === $component) {
                $dependants[$edge->source] = true;
            }
        }
        $result = array_keys($dependants);
        sort($result, SORT_STRING);

        return $result;
    }

    /** @return array{components: list<string>, usageEvidence: list<array<string, mixed>>} */
    public function impactOf(string $component): array
    {
        $this->requireNode($component);
        $seen = [$component => true];
        $queue = [$component];
        $impact = [];
        while ($queue !== []) {
            $target = array_shift($queue);
            foreach ($this->dependantsOf($target) as $dependant) {
                if (isset($seen[$dependant])) {
                    continue;
                }
                $seen[$dependant] = true;
                $impact[] = $dependant;
                $queue[] = $dependant;
            }
        }
        sort($impact, SORT_STRING);
        $usage = array_values(array_filter(
            $this->usageEvidence,
            static fn (UsageEvidence $evidence): bool => $evidence->component === $component,
        ));

        return [
            'components' => $impact,
            'usageEvidence' => array_map(static fn (UsageEvidence $item): array => $item->toArray(), $usage),
        ];
    }

    /** @return list<ComponentGraphEdge> */
    public function crossLibraryEdges(): array
    {
        return array_values(array_filter(
            $this->edges,
            static fn (ComponentGraphEdge $edge): bool => $edge->crossLibrary(),
        ));
    }

    /** @return list<ComponentGraphEdge> */
    public function scenarioOnlyEdges(): array
    {
        return array_values(array_filter(
            $this->edges,
            static fn (ComponentGraphEdge $edge): bool => $edge->type === ComponentGraphEdge::SCENARIO,
        ));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $incoming = [];
        foreach ($this->compositionEdges() as $edge) {
            $incoming[$edge->target] = true;
        }
        foreach ($this->usageEvidence as $evidence) {
            $incoming[$evidence->component] = true;
        }
        $withoutScenarios = [];
        $missingDocumentation = [];
        $unreferenced = [];
        $deprecatedUsage = [];
        $withScenarios = 0;
        foreach ($this->nodes as $node) {
            if ($node->scenarioIds === []) {
                $withoutScenarios[] = $node->id;
            } else {
                ++$withScenarios;
            }
            if (!$node->documented) {
                $missingDocumentation[] = $node->id;
            }
            if (!isset($incoming[$node->id])) {
                $unreferenced[] = $node->id;
            }
            if (isset($incoming[$node->id]) && $node->lifecycle?->isObsolete() === true) {
                $deprecatedUsage[] = $node->id;
            }
        }
        $templateEdges = array_values(array_filter(
            $this->edges,
            static fn (ComponentGraphEdge $edge): bool => $edge->type === ComponentGraphEdge::TEMPLATE,
        ));
        $scenarioOnly = $this->scenarioOnlyEdges();

        return [
            'schemaVersion' => 1,
            'analysis' => [
                'kind' => 'static',
                'runtimeUsageExhaustive' => false,
                'usageMode' => $this->usageAdapters === [] ? 'static-only' : 'adapter-evidence',
            ],
            'nodes' => array_map(static fn (ComponentGraphNode $item): array => $item->toArray(), $this->nodes),
            'edges' => array_map(static fn (ComponentGraphEdge $item): array => $item->toArray(), $this->edges),
            'unresolved' => array_map(static fn (UnresolvedGraphReference $item): array => $item->toArray(), $this->unresolved),
            'cycles' => $this->cycles,
            'coverage' => [
                'components' => count($this->nodes),
                'withScenarios' => $withScenarios,
                'withoutScenarios' => $withoutScenarios,
                'templateRelationships' => count($templateEdges),
                'scenarioCoveredRelationships' => count(array_filter(
                    $templateEdges,
                    static fn (ComponentGraphEdge $edge): bool => $edge->scenarioIds !== [],
                )),
                'scenarioOnlyRelationships' => count($scenarioOnly),
                'crossLibraryRelationships' => count($this->crossLibraryEdges()),
            ],
            'inventory' => [
                'unreferenced' => $unreferenced,
                'deprecatedUsage' => $deprecatedUsage,
                'missingDocumentation' => $missingDocumentation,
                'missingScenarios' => $withoutScenarios,
            ],
            'usage' => [
                'exhaustive' => false,
                'adapters' => array_map(static fn (UsageInventoryAdapterResult $item): array => $item->toArray(), $this->usageAdapters),
                'evidence' => array_map(static fn (UsageEvidence $item): array => $item->toArray(), $this->usageEvidence),
            ],
            'diagnostics' => array_map(static fn (Diagnostic $item): array => $item->toArray(), $this->diagnostics),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** @return list<ComponentGraphEdge> */
    private function compositionEdges(): array
    {
        return array_values(array_filter(
            $this->edges,
            static fn (ComponentGraphEdge $edge): bool => in_array(
                $edge->type,
                [ComponentGraphEdge::TEMPLATE, ComponentGraphEdge::SCENARIO],
                true,
            ),
        ));
    }

    private function requireNode(string $component): void
    {
        GraphIdentifier::assertQualified($component);
        foreach ($this->nodes as $node) {
            if ($node->id === $component) {
                return;
            }
        }
        throw new InvalidArgumentException(sprintf('Unknown graph component "%s".', $component));
    }

    private static function compareEdges(ComponentGraphEdge $left, ComponentGraphEdge $right): int
    {
        return strcmp(
            implode('|', [$left->source, $left->target, $left->type]),
            implode('|', [$right->source, $right->target, $right->type]),
        );
    }
}
