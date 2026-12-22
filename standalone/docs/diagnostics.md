# Diagnostics and support states

TYPO3 Fractal uses one additive diagnostic schema in CLI, JSON, Standalone,
and TYPO3 surfaces. Every diagnostic has a stable code, severity, scope,
phase, public message, optional support state and location, and remediation.
Human output is a presentation of the same serialized records used by JSON.

## Phases

The stable phases are `discovery`, `parsing`, `argument_contracts`,
`renderer_construction`, `runtime_rendering`, `asset_resolution`,
`adapter_resolution`, and `export`. New codes are assigned to one of these
phases without changing the diagnostic schema version.

## Component support states

- `cannot_be_analyzed`: discovery found the component, but its contract could
  not be analyzed safely.
- `discoverable_not_renderable_standalone`: the component stays in the
  catalogue, but requires capabilities unavailable to the Standalone renderer.
- `not_renderable_natively`: analysis succeeded, but the native renderer cannot
  satisfy its contract.
- `degraded`: the component can be inspected or rendered with explicitly lower
  confidence or fidelity.
- `fully_supported`: the selected renderer satisfies the analyzed contract.

Catalogue visibility never implies renderability. Preview attempts fail with
the shared `renderer.component_support_unavailable` diagnostic when the selected
backend cannot satisfy the recorded support state.

Unknown Fluid namespaces use stable analysis diagnostics and include the
component location, available renderer candidates, and applicable configuration
keys. They are warnings during tolerant discovery and errors only at a boundary
that promises complete rendering or export.

## Adapter resolution

Run `typo3-fractal doctor --adapter-resolution` to inspect the canonical
per-kind report. Each provider record includes its source origin and Composer
package, source profile/setting, implementation and TYPO3 service identity,
Adapter API version, override source, capability requirements/provisions/gaps,
and readiness. The dashboard and TYPO3 backend module render this same report;
they do not inspect or expose the private DI container.

The report is additive. Consumers of diagnostic schema v1 and CLI output v1
must ignore unknown fields. Rolling back report presentation does not alter
adapter selection or support-state enforcement.
