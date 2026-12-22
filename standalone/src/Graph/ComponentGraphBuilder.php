<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use InvalidArgumentException;
use Throwable;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Component\MultiLibraryComponentCollection;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;
use Typo3Fractal\Scenario\ComponentNode;
use Typo3Fractal\Scenario\ScenarioNode;

use const SORT_STRING;

final class ComponentGraphBuilder
{
    /**
     * @param list<UsageInventoryAdapterInterface> $usageAdapters
     */
    public function build(MultiLibraryComponentCollection $workspace, array $usageAdapters = []): ComponentGraph
    {
        $libraries = [];
        foreach ($workspace->libraries() as $libraryId => $library) {
            $collection = $workspace->collectionForLibrary($libraryId);
            $definitions = array_map(
                static fn (string $identifier): ComponentDefinition => $collection->definitionForIdentifier($identifier),
                $collection->getAvailableComponents(),
            );
            $libraries[] = new ComponentGraphLibrary($libraryId, $library->alias, $definitions);
        }

        return $this->buildLibraries($libraries, $usageAdapters);
    }

    /**
     * @param list<ComponentGraphLibrary> $libraries
     * @param list<UsageInventoryAdapterInterface> $usageAdapters
     */
    public function buildLibraries(array $libraries, array $usageAdapters = []): ComponentGraph
    {
        if (count($usageAdapters) > 32) {
            throw new InvalidArgumentException('A component graph accepts at most 32 usage inventory adapters.');
        }
        $libraryIds = [];
        $libraryAliases = [];
        foreach ($libraries as $library) {
            if (!$library instanceof ComponentGraphLibrary
                || isset($libraryIds[$library->id])
                || isset($libraryAliases[$library->alias])
            ) {
                throw new InvalidArgumentException('Graph libraries must be typed with unique IDs and aliases.');
            }
            $libraryIds[$library->id] = true;
            $libraryAliases[$library->alias] = true;
        }
        usort($libraries, static fn (ComponentGraphLibrary $left, ComponentGraphLibrary $right): int => strcmp($left->id, $right->id));
        $nodes = [];
        $definitions = [];
        $templateReferences = [];
        $scenarioReferences = [];
        $replacementReferences = [];
        foreach ($libraries as $library) {
            foreach ($library->components as $definition) {
                $componentIdentifier = $definition->identifier;
                $qualifiedIdentifier = GraphIdentifier::qualify($library->alias, $componentIdentifier);
                $definitions[$qualifiedIdentifier] = $definition;
                $scenarioIds = array_map(
                    static fn ($scenario): string => $scenario->id,
                    $definition->scenarioDocument?->scenarios() ?? [],
                );
                $nodes[] = new ComponentGraphNode(
                    id: $qualifiedIdentifier,
                    libraryId: $library->id,
                    libraryAlias: $library->alias,
                    componentIdentifier: $componentIdentifier,
                    label: $definition->displayName,
                    documented: $definition->documentation !== null && trim($definition->documentation) !== '',
                    arguments: array_map(
                        static fn ($argument): array => [
                            'name' => $argument->name,
                            'type' => $argument->type,
                            'optional' => $argument->optional,
                        ],
                        $definition->arguments,
                    ),
                    slots: $definition->slots,
                    scenarioIds: $scenarioIds,
                    lifecycle: $definition->lifecycle,
                );
                foreach ($definition->dependencies as $dependency) {
                    $target = GraphIdentifier::qualify($library->alias, $dependency);
                    $templateReferences[$qualifiedIdentifier . '|' . $target] = [$qualifiedIdentifier, $target];
                }
                foreach ($definition->scenarioDocument?->scenarios() ?? [] as $scenario) {
                    $scenarioId = $qualifiedIdentifier . '#' . $scenario->id;
                    foreach ($scenario->slots() as $scenarioNodes) {
                        $this->collectScenarioReferences(
                            $scenarioNodes,
                            $qualifiedIdentifier,
                            $scenarioId,
                            $scenarioReferences,
                        );
                    }
                }
                if ($definition->lifecycle?->replacement !== null) {
                    $target = GraphIdentifier::qualify($library->alias, $definition->lifecycle->replacement);
                    $replacementReferences[$qualifiedIdentifier . '|' . $target] = [$qualifiedIdentifier, $target];
                }
            }
        }
        $nodeIds = array_fill_keys(array_keys($definitions), true);
        $edges = [];
        $unresolved = [];
        foreach ($templateReferences as $key => [$source, $target]) {
            $scenarioIds = array_keys($scenarioReferences[$key] ?? []);
            if (!isset($nodeIds[$target])) {
                $unresolved[] = new UnresolvedGraphReference($source, $target, ComponentGraphEdge::TEMPLATE);
                continue;
            }
            $edges[] = new ComponentGraphEdge($source, $target, ComponentGraphEdge::TEMPLATE, $scenarioIds);
        }
        foreach ($scenarioReferences as $key => $scenarioIds) {
            [$source, $target] = explode('|', $key, 2);
            if (!isset($nodeIds[$source])) {
                // The closest known parent is already retained as unresolved;
                // children of an unavailable component cannot be attributed safely.
                continue;
            }
            if (isset($templateReferences[$key])) {
                continue;
            }
            foreach (array_keys($scenarioIds) as $scenarioId) {
                if (!isset($nodeIds[$target])) {
                    $unresolved[] = new UnresolvedGraphReference($source, $target, ComponentGraphEdge::SCENARIO, $scenarioId);
                }
            }
            if (isset($nodeIds[$target])) {
                $edges[] = new ComponentGraphEdge($source, $target, ComponentGraphEdge::SCENARIO, array_keys($scenarioIds));
            }
        }
        foreach ($replacementReferences as [$source, $target]) {
            if (!isset($nodeIds[$target])) {
                $unresolved[] = new UnresolvedGraphReference($source, $target, ComponentGraphEdge::REPLACEMENT);
                continue;
            }
            $edges[] = new ComponentGraphEdge($source, $target, ComponentGraphEdge::REPLACEMENT);
        }

        [$usageEvidence, $adapterResults, $diagnostics] = $this->collectUsageEvidence(array_keys($nodeIds), $usageAdapters);
        $compositionEdges = array_values(array_filter(
            $edges,
            static fn (ComponentGraphEdge $edge): bool => in_array(
                $edge->type,
                [ComponentGraphEdge::TEMPLATE, ComponentGraphEdge::SCENARIO],
                true,
            ),
        ));

        return new ComponentGraph(
            nodes: $nodes,
            edges: $edges,
            unresolved: $unresolved,
            cycles: $this->cycleGroups(array_keys($nodeIds), $compositionEdges),
            usageEvidence: $usageEvidence,
            usageAdapters: $adapterResults,
            diagnostics: $diagnostics,
        );
    }

    /**
     * @param list<ScenarioNode> $nodes
     * @param array<string, array<string, true>> $references
     */
    private function collectScenarioReferences(
        array $nodes,
        string $owner,
        string $scenarioId,
        array &$references,
    ): void {
        foreach ($nodes as $node) {
            if (!$node instanceof ComponentNode) {
                continue;
            }
            $target = GraphIdentifier::qualify(GraphIdentifier::alias($owner), $node->componentIdentifier);
            $references[$owner . '|' . $target][$scenarioId] = true;
            foreach ($node->slots() as $children) {
                $this->collectScenarioReferences($children, $target, $scenarioId, $references);
            }
        }
    }

    /**
     * @param list<string> $components
     * @param list<UsageInventoryAdapterInterface> $adapters
     * @return array{0: list<UsageEvidence>, 1: list<UsageInventoryAdapterResult>, 2: list<Diagnostic>}
     */
    private function collectUsageEvidence(array $components, array $adapters): array
    {
        $request = new UsageInventoryRequest($components);
        $known = array_fill_keys($request->components, true);
        $evidence = [];
        $results = [];
        $diagnostics = [];
        $adapterIds = [];
        foreach ($adapters as $adapter) {
            if (!$adapter instanceof UsageInventoryAdapterInterface) {
                throw new InvalidArgumentException('Graph usage adapters must implement UsageInventoryAdapterInterface.');
            }
            $id = $adapter->id();
            if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $id) !== 1 || isset($adapterIds[$id])) {
                throw new InvalidArgumentException('Graph usage adapter IDs must be stable and unique.');
            }
            $adapterIds[$id] = true;
            $label = PublicDiagnosticText::required($adapter->label(), 'usage adapter label');
            try {
                $collected = $adapter->collect($request);
                if (count($collected) > 10000) {
                    throw new InvalidArgumentException('Usage adapter evidence exceeds the 10,000-item bound.');
                }
                $accepted = [];
                $acceptedIds = [];
                foreach ($collected as $item) {
                    if (!$item instanceof UsageEvidence
                        || $item->providerId !== $id
                        || !isset($known[$item->component])
                    ) {
                        throw new InvalidArgumentException('Usage adapter evidence is untyped, mismatched, or targets an unknown component.');
                    }
                    $evidenceKey = $item->evidenceId . '|' . $item->component;
                    if (isset($acceptedIds[$evidenceKey])) {
                        throw new InvalidArgumentException('Usage adapter evidence contains a duplicate evidence/component pair.');
                    }
                    $acceptedIds[$evidenceKey] = true;
                    $accepted[] = $item;
                }
                array_push($evidence, ...$accepted);
                $results[] = new UsageInventoryAdapterResult($id, $label, 'available', count($accepted));
            } catch (Throwable $exception) {
                $results[] = new UsageInventoryAdapterResult($id, $label, 'failed', 0);
                $detail = PublicDiagnosticText::redact($exception->getMessage());
                $diagnostics[] = new Diagnostic(
                    code: 'graph.usage_adapter_failed',
                    severity: DiagnosticSeverity::WARNING,
                    scope: 'graph.usage',
                    message: sprintf('Usage adapter "%s" could not provide evidence.', $id),
                    detail: $detail === '' ? null : $detail,
                    remediation: 'Inspect the trusted adapter failure; the static component graph remains available.',
                    adapterId: $id,
                );
            }
        }

        return [$evidence, $results, $diagnostics];
    }

    /**
     * @param list<string> $nodes
     * @param list<ComponentGraphEdge> $edges
     * @return list<list<string>>
     */
    private function cycleGroups(array $nodes, array $edges): array
    {
        sort($nodes, SORT_STRING);
        $adjacency = array_fill_keys($nodes, []);
        $selfEdges = [];
        foreach ($edges as $edge) {
            $adjacency[$edge->source][$edge->target] = true;
            if ($edge->source === $edge->target) {
                $selfEdges[$edge->source] = true;
            }
        }
        $index = 0;
        $stack = [];
        $onStack = [];
        $indices = [];
        $lowLinks = [];
        $groups = [];
        $visit = function (string $node) use (&$visit, &$index, &$stack, &$onStack, &$indices, &$lowLinks, &$groups, $adjacency, $selfEdges): void {
            $indices[$node] = $index;
            $lowLinks[$node] = $index;
            ++$index;
            $stack[] = $node;
            $onStack[$node] = true;
            $targets = array_keys($adjacency[$node]);
            sort($targets, SORT_STRING);
            foreach ($targets as $target) {
                if (!isset($indices[$target])) {
                    $visit($target);
                    $lowLinks[$node] = min($lowLinks[$node], $lowLinks[$target]);
                } elseif (isset($onStack[$target])) {
                    $lowLinks[$node] = min($lowLinks[$node], $indices[$target]);
                }
            }
            if ($lowLinks[$node] !== $indices[$node]) {
                return;
            }
            $group = [];
            do {
                $member = array_pop($stack);
                unset($onStack[$member]);
                $group[] = $member;
            } while ($member !== $node);
            if (count($group) > 1 || isset($selfEdges[$node])) {
                sort($group, SORT_STRING);
                $groups[] = $group;
            }
        };
        foreach ($nodes as $node) {
            if (!isset($indices[$node])) {
                $visit($node);
            }
        }

        return $groups;
    }
}
