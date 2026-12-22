# Integration migrations for 1.2

## Export capability names

Replace ambiguous `staticExport` checks with:

- `canRenderForExport` for renderability;
- `exportIsSelfContained` for portable output;
- `supportsExportEndpoint` for HTTP availability.

Version-1 input remains accepted with a deprecation diagnostic. Do not infer
self-containment from renderability.

## Configuration and profiles

Keep TYPO3 Extension/Site settings authoritative. Move repeatable adapter
selection into declared `adapters.profiles`; route input may name a declared
profile but never an adapter service. Standalone reuse requires an explicit
version-1 redacted snapshot.

## Registration

Existing specialist `AsTypo3FractalAdapter` providers remain valid. Coherent
integrations may add `FractalAdapterBundleInterface` with version-1 metadata;
specialist contributors remain narrow and private. Replace implicit ordering
with declared `before`/`after`, and replace implicit overrides with explicit
`replaces`.

## Diagnostics and support state

Use shared diagnostic phases and `fully-supported`, `degraded`,
`not-renderable-standalone`, or `cannot-be-analyzed`. Discovery may retain a
qualified component while strict validation still fails; never translate a
warning into a false full-fidelity claim.
