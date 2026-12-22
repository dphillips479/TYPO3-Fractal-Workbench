# Optional quality-audit adapters

Accessibility and visual-regression audits are optional evidence workflows outside the render-critical path. Rendering completes before an audit request exists. A failed, unavailable, denied, or malformed audit never selects another renderer, changes preview fidelity, or presents incomplete evidence as complete.

## Registration and compatibility

Reusable packages continue to register `ScenarioAuditAdapterInterface` through the existing project, Composer, or TYPO3 DI specialist-adapter mechanisms. `AuditRunner` bridges that v1 result into the normalized audit schema without changing the shared provider API.

Packages that can provide normalized findings or visual artifacts may additionally implement `NormalizedScenarioAuditAdapterInterface`. It extends the existing specialist interface, so it remains compatible with the same SDK registration and test-kit workflow.

Trusted application setup wraps each active adapter in `AuditAdapterRegistration` with:

- `accessibility` or `visual` kind;
- `local` or `remote` transport; and
- for remote adapters, an exact credential-free HTTPS origin.

The adapter's `AuditDescriptor` capability requirements are checked again at execution. Missing capabilities return `audit.capability_missing` without invoking the adapter.

## Deterministic targets and results

`AuditTarget::forHtml()` binds alias-qualified component, scenario, profile, visibility, and the exact rendered HTML digest. It derives a stable relative readiness URL:

```text
/fractal/audit-ready?component=ui%3Aatom.button&scenario=default&profile=mobile-dark
```

The normalized schema v1 report contains the target, per-adapter source/status, accessibility findings, visual artifact metadata, applied suppressions, shared diagnostics, and aggregate machine status. It never contains preview HTML or artifact file paths.

Machine status is deterministic:

- `failed` when any adapter result fails;
- `partial` when no result fails but at least one is unavailable; and
- `passed` only when every result passes.

Adapter exceptions become `audit.adapter_failed`. The original exception remains reachable only from `AuditReport::trustedCause()` and is excluded from JSON and the report view.

## Remote and private-preview policy

`AuditExecutionPolicy` denies every remote adapter by default. Enabling remote audits still requires the registration's exact HTTPS origin in the trusted allowlist. A private target needs a second explicit `privatePreviewRemoteEnabled` opt-in. Until all checks pass, the adapter is not invoked and no HTML can leave the process.

This policy grants an already trusted adapter permission to execute; core adds no network client and performs no upload itself. Keep private previews local unless a project owner has intentionally configured the remote service and data boundary.

## Accessibility findings and suppressions

Normalized findings carry portable finding/rule IDs, severity, redacted public text, an optional safe selector, and optional suppression ID.

Every suppression requires:

- a stable ID and exact rule ID;
- a non-empty public justification;
- a strict calendar expiry; and
- explicit component, scenario, or profile scope.

`AuditSuppressionEvaluator` applies only matching, non-expired suppressions at an injected evaluation date. Expired matches remain active findings and emit `audit.suppression_expired`. Passed results cannot contain an unsuppressed finding, a missing suppression record, an out-of-scope suppression, or unused suppression metadata.

## Visual-regression evidence

Visual results can retain logical baseline, current, and diff artifact IDs; SHA-256 digests; bounded dimensions; and the normalized diff ratio. No filesystem or remote-storage path enters the contract. Non-empty artifact sets require matching baseline/current dimensions, and failed visual results require a diff artifact.

The artifacts are evidence metadata only. Capture tooling, baseline approval, storage, and remote service behavior belong to the adapter and its explicitly trusted configuration.

## Imported evidence

`AuditResultParser` reads bounded schema-v1 JSON, rejects duplicate keys and unknown/missing fields, reconstructs every immutable contract, re-evaluates suppression expiry at the supplied/current date, verifies canonical readiness/target identity and aggregate machine status, and marks parsed result provenance as `imported`. Invalid or stale passed evidence fails atomically; no partial report is returned and the source file is never changed.

Validate machine output against [`audit-result-v1.schema.json`](../contracts/audit-result-v1.schema.json). `AuditReportView` provides a self-contained read-only UI for filters, findings, suppressions, artifacts, diagnostics, privacy state, and recovery guidance.

To recover, disable audit adapters. Existing rendering and imported evidence files remain untouched.
