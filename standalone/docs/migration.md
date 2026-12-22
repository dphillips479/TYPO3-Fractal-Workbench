# Migration and recovery

Make migrations in a clean branch with project-owned scenarios, configuration, and generated output backed up or committed. Upgrade the standalone and TYPO3 packages together when both are installed, then run the exact gates in [verification.md](verification.md).

## Upgrade from 1.1 to 1.2

The coordinated 1.2 release is additive for default static preview and the
legacy one-root Standalone path. No configuration, scenario, or database schema
migration is mandatory. Adopt these changes only when their capability is needed:

1. Use named adapter profiles/presets for reusable integration selection; keep
   registration in trusted Composer metadata or TYPO3 DI, never request data.
2. For optional TYPO3-to-Standalone workflows, export a Site snapshot and pass
   both `--snapshot` and its expected `--snapshot-fingerprint`. A snapshot cannot
   supply TYPO3 request/runtime capabilities and does not replace Site settings.
3. Replace adapter `staticExport` assumptions with the three precise export
   booleans described in [deprecations.md](deprecations.md).
4. Add `<Template>.documentation.json` only when localized component Markdown is
   required. Existing adjacent Markdown remains the default and fallback.
5. Treat editor, accessibility, fixture, and performance surfaces as optional
   evidence workflows. None changes project content or configuration implicitly.

Rollback by disabling the selected profile/preset, returning interactive preview
to static mode, and restoring the last verified coordinated package pair. A
snapshot is an explicit copied artifact and may be deleted without changing the
TYPO3 Site.

## One root to configuration v1

The old one-root constructor/CLI behavior remains supported. To adopt named libraries, first run `typo3-fractal init` and inspect its dry-run. Add `fractal.yaml` only after reviewing the proposed relative root and digest. A minimal equivalent is:

```yaml
schemaVersion: 1
libraries:
  default:
    alias: fr
    paths:
      templates: [components]
preview:
  mode: static
```

Move to multiple libraries, namespace mappings, asset manifests, profiles, or adapters one capability at a time. Invalid higher-priority configuration never falls back silently; remove or correct that layer to recover.

## CLI and export

Prefer the unified `typo3-fractal` commands. Existing export binaries remain temporarily available; compare a dry-run and promoted manifest before changing automation. Legacy manifest v1 remains for the legacy profile. Profile-driven rendered/source/review bundles use manifest v2 and must pass bundle verification before promotion. Keep the previous target until the new bundle verifies; failed stages are removed and the old target remains intact.

HTTP export now always publishes a fresh isolated manifest-v2 artifact and uses
`source` when the trusted host does not supply another profile. Migrate HTTP
consumers from `export.targetDirectory` to the opaque `export.artifactId`; the
response intentionally exposes no absolute server path. The configured export
target is a storage base containing `http-artifacts/<artifactId>/`, with bounded
retention and rollback of failed writes. This does not change the legacy CLI:
omitting its `--profile` still requests manifest v1.

## Scenarios and metadata

Scenario technical IDs remain stable when labels change. Convert legacy preview-slot data to ordered scenario text/component nodes and declare insertion rules in the colocated slot policy. Lifecycle metadata is optional schema v1; adding it does not change rendering. Invalid scenario, policy, lifecycle, profile, token, or audit data is rejected or explicitly degraded and must not be deleted merely to make a preview appear complete.

## Rendering, Markdown, and adapters

The normalized render request/result and capability contracts replace renderer-specific assumptions. In TYPO3, use the DI-managed native renderer for request-bound ViewHelpers and AssetCollector behavior. Explicit preset libraries replace the conventional TYPO3 component-root library; custom typed library providers remain additive. Multiple selected libraries require `typo3.native`. Selecting the Standalone fallback with multiple libraries now fails with `renderer.standalone-multiple-libraries` and remediation instead of silently dropping roots. In standalone, declare unsupported capabilities and remediation instead of emulating TYPO3 context.

Markdown now uses CommonMark with raw HTML stripped and unsafe links denied. Review documentation whose output depended on the legacy parser. Adapters should target API v1, declare requirements/provisions, and use the test kit. Reusable standalone registration comes from trusted Composer metadata; TYPO3 registration comes from private tagged/autoconfigured services. The compiled request-local runtime connects context, value, and control providers to preview/inspector work. Audit and export providers run only through explicit audit/export operations, not during registry compilation or ordinary preview. Classic builds receive prepared dependencies and do not discover Composer adapter metadata dynamically.

## Rollback

- configuration: remove the new optional layer and return to the verified one-root path;
- scenario writes: disable the write flag and restore the reviewed project file;
- exports/review: keep or restore the last verified target; incomplete stages are not promoted;
- interactive preview: return to static mode and remove undeclared scripts/assets;
- adapters: disable the stable adapter ID in trusted configuration; do not select a silent substitute;
- diagnostics: delete the explicitly generated local JSON file; nothing was uploaded;
- docs: roll documentation back only with the corresponding implementation so claims never become stale.
