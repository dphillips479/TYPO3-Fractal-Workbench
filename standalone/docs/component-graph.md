# Component graph and usage inventory

TYPO3 Fractal can build a deterministic static graph from discovered multi-library component catalogues. It combines analyzer-derived Fluid references, structured scenario trees, lifecycle relationships, and optional consumer-supplied usage evidence without rendering templates or claiming complete runtime usage.

## What the graph means

Every node uses an alias-qualified ID such as `ui:molecule.card`, so equal local identifiers in different libraries remain distinct. The schema-v1 graph separates three relationship types:

- `template`: the analyzer found a component reference in a Fluid template;
- `scenario`: a structured scenario inserts a component that the template does not directly reference;
- `replacement`: lifecycle metadata identifies a migration replacement.

A template edge includes the qualified `component#scenario` IDs that exercise the same relationship. This makes scenario coverage distinct from scenario-only composition. Each edge also marks whether it crosses a library boundary.

Cycles are deterministic strongly connected component groups across template and scenario composition edges. Replacement edges are informative migration relationships and do not create composition cycles. Unresolved targets remain visible with their evidence type and scenario ID instead of being dropped or guessed.

The public graph provides:

- direct dependencies and dependants;
- transitive changed-component impact;
- scenario-covered and scenario-only relationship counts;
- cycles, unresolved references, and cross-library boundaries;
- components without scenarios or documentation;
- discovered but unreferenced components;
- referenced deprecated or removed components;
- optional evidence-qualified consumer usage;
- immutable catalogue snapshots and classified contract diffs;
- accessible static HTML and deterministic JSON export.

## Static evidence is not exhaustive usage

Both `analysis.runtimeUsageExhaustive` and `usage.exhaustive` are always `false`. With no usage adapter, `analysis.usageMode` is `static-only`. Supplying an adapter changes it to `adapter-evidence`, but never to an exhaustive claim.

An adapter implements `UsageInventoryAdapterInterface` and receives only the sorted qualified component IDs:

```php
use Typo3Fractal\Graph\UsageEvidence;
use Typo3Fractal\Graph\UsageInventoryAdapterInterface;
use Typo3Fractal\Graph\UsageInventoryRequest;

final readonly class ContentBlockUsage implements UsageInventoryAdapterInterface
{
    public function id(): string { return 'site.content_blocks'; }
    public function label(): string { return 'Configured Content Blocks'; }

    public function collect(UsageInventoryRequest $request): array
    {
        return [new UsageEvidence(
            providerId: $this->id(),
            component: 'ui:atom.button',
            kind: 'content-block',
            evidenceId: 'content-block-call-to-action',
            scope: 'Configured Content Blocks',
            confidence: 'observed',
            summary: 'A static Content Block declaration names this component.',
        )];
    }
}
```

Evidence kinds are `template`, `content-block`, `configuration`, `record`, or `other`. Confidence is `declared`, `observed`, or `inferred`. Evidence IDs and summaries are public identifiers—not filesystem paths or source excerpts.

Adapters are trusted typed collaborators, but their results remain bounded and validated. Unknown targets, mismatched provider IDs, untyped values, and oversized results reject that adapter result atomically. Exceptions become redacted scoped diagnostics while the core static graph remains available. No adapter can mark its result exhaustive.

## Building and exporting

Build directly from the configured multi-library catalogue:

```php
use Typo3Fractal\Graph\ComponentGraphBuilder;
use Typo3Fractal\Graph\ComponentGraphExporter;

$graph = (new ComponentGraphBuilder())->build($workspace, [$usageAdapter]);
$json = (new ComponentGraphExporter())->json($graph);

$dependencies = $graph->dependenciesOf('ui:molecule.card');
$dependants = $graph->dependantsOf('ui:atom.button');
$impact = $graph->impactOf('ui:atom.button');
```

The committed machine contract is [`contracts/component-graph-v1.schema.json`](../contracts/component-graph-v1.schema.json). JSON output is stable, sorted, newline-terminated, and contains no component source or private roots.

`ComponentGraphView` renders a self-contained accessible read-only overview with relationship evidence, coverage, impact, cycles, unresolved targets, inventory, optional usage evidence, and embedded schema-v1 state. It loads no remote assets and performs no mutation.

## Catalogue snapshots and migration diffs

`ComponentCatalogueSnapshot::fromGraph()` captures only argument name/type/optionality, slots, lifecycle status, and qualified replacement. `ComponentContractDiffer` classifies:

- breaking: removed components, removed arguments or slots, changed argument types, newly required arguments, and optional-to-required changes;
- non-breaking: added components, optional arguments or slots, and required-to-optional changes;
- advisory: lifecycle status and replacement changes.

The diff is evidence for a migration ledger. It does not infer PHP call sites, dynamic template names, database state, or runtime execution.

## Security, compatibility, and recovery

The graph serializes qualified identities and bounded public evidence only. It excludes template/documentation/scenario paths and bytes, project roots, adapter classes, credentials, tokens, backend users, request state, and private configuration. Optional adapter errors use the shared redactor.

Graph construction is read-only and has no cache or promoted filesystem output. Removing the graph view/export or omitting usage adapters leaves existing analyzer diagnostics, discovery, rendering, scenarios, and lifecycle behavior unchanged. Zero-configuration one-root consumers can continue without creating a graph.
