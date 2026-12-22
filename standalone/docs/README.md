# Documentation map

Guides for the TYPO3 Fractal Standalone package.

## Start by goal

| Goal | Guide |
| --- | --- |
| Use TYPO3 ViewHelpers without CMS | [Standalone ViewHelpers](standalone-viewhelpers.md) |
| Install and open one component root | [Standalone runtime](standalone-runtime.md) |
| Adopt versioned multi-library configuration | [Configuration](configuration.md) |
| Use the unified command line | [CLI](cli.md) |
| Add GitHub or GitLab validation | [CI guidance](ci.md) |
| Diagnose support and adapter selection | [Diagnostics](diagnostics.md) |
| Give editors a read-only component reference | [Editor component guide](editor-review.md) |
| Understand the workbench and role entry paths | [Workbench](workbench.md) |
| Author scenarios and slot policies | [Scenarios](scenarios.md) |
| Compose safe reusable preview data | [Synthetic fixtures](fixtures.md) |
| Add project/package/TYPO3 adapters | [Adapter SDK](adapters/README.md) |
| Author a public integration package | [Integration-author guide](integration-authors/README.md) |
| Configure built assets and preview isolation | [Interactive preview security](interactive-preview-security.md) and [security](security.md) |
| Render safe component Markdown | [Documentation rendering](documentation.md) |
| Create reproducible exports | [Static export consumer guide](static-export-consumer.md) |
| Inspect lifecycle and dependency evidence | [Metadata](component-metadata.md) and [component graph](component-graph.md) |
| Exercise themes, viewports, locale, and media | [Preview profiles](preview-profiles.md) |
| Inspect design-token evidence | [Design tokens](design-tokens.md) |
| Import accessibility/visual evidence | [Quality-audit adapters](audit-adapters.md) |
| Review qualified accessibility evidence | [Accessibility review](accessibility-review.md) |
| Refresh after targeted file changes | [Watch](watch.md) |
| Build a read-only review artifact | [Review](review.md) |
| Create a local redacted support summary | [Support bundle](support.md) |
| Plan adoption or an upgrade | [Compatibility](compatibility.md), [migration](migration.md), and [limitations](limitations.md) |
| Review compatibility bridges | [Deprecations](deprecations.md) |
| Reproduce repository gates | [Verification](verification.md) |
| Diagnose large-library performance | [Performance profiling](performance.md) |

## Contract map

The current public versions are configuration v1, scenario v1, slot-policy v1, shared diagnostic v1, CLI output v1, adapter API v1, profile catalogue v1, lifecycle metadata v1, graph v1, review catalogue/report v1, diagnostics bundle v1, legacy export manifest v1, and profile-driven export manifest v2. Optional fields may be added within a version; consumers must ignore unknown additive fields. A semantic or shape break requires a new explicit version and migration notes.

The implementation covers these boundaries:

- normalized standalone and TYPO3-native rendering with explicit capabilities and safe failures;
- deterministic library, namespace, asset, adapter, control, and value-provider selection;
- parser-backed non-executing Fluid analysis with an explicit degraded result;
- tolerant discovery that retains valid components while strict validation still fails;
- [safe, source-attributed component-library discovery](library-discovery.md) with bounded broad-root diagnostics;
- static-by-default previews with CSP/sandbox policy and opt-in constrained interactivity;
- staged, verified, atomic export/review/support writes with explicit overwrite or confirmation gates;
- evidence-qualified graph, profile, token, audit, lifecycle, watch, review, localization, and usage features that do not overstate runtime completeness.

## Trust boundary

Only trusted local configuration, package metadata, and TYPO3 DI registration can select adapters, renderers, paths, services, classes, commands, credentials, or capabilities. Browser/HTTP input carries stable public identifiers and structured values only. The project never starts a configured build command, never uploads diagnostics automatically, and never treats a partial/degraded result as full fidelity.

The standalone package does not create TYPO3 request context. The TYPO3 extension supplies that context through its native renderer and DI-managed adapter registry; see the extension manual shipped beside the TYPO3 package.

- [Shared Fluid authoring and TYPO3 handoff](shared-authoring.md)
