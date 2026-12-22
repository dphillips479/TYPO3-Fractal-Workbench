# Compatibility and release channels

Compatibility claims are limited to the lanes verified by this repository. A semantic package version does not by itself move a feature to a more stable channel.

## Channels

- **Experimental** features are explicit opt-ins. Their data is still validated and secured, but their ergonomics or extension points may change with upgrade notes. Optional audit integrations and new adapter/provider kinds begin here.
- **Preview** is the current product channel. Documented schema/API versions and default safety behavior are real contracts; additive evolution is preferred, and removals require a deprecation notice and at least one coordinated preview release unless a security fix requires immediate denial.
- **Stable** would add a declared long-term support window and stricter removal schedule. No feature or package is stable until a release document explicitly promotes it; no such promotion is claimed here.

## Verified matrix

| Surface | Lowest verified | Highest verified | Boundary |
| --- | --- | --- | --- |
| PHP | 8.2 package minimum | Full 1.2 suite on PHP 8.3; Composer constraint `<9.0` | Both packages |
| Fluid | `^4.3` compatibility path | 5.3.1 in the TYPO3 14.3 lane | Standalone contracts; TYPO3 uses its provided Fluid runtime |
| TYPO3 Composer | 13.4.34 | 14.3.6 | Independent clean matrix lanes; package constraint remains `^13.4 || ^14.0` |
| TYPO3 Classic/TER | Generated prepared dependency payload | Same extension source | No Composer metadata discovery at runtime |
| Configuration | schema v1 legacy one-root default | schema v1 layered multi-library | Unknown versions/fields fail closed |
| Scenario/slot policy | schema v1 | schema v1 | Stable IDs; additive optional fields only |
| Export | manifest v1 legacy | manifest v2 profiles | v2 is required for profiled/review output |
| Adapter API | v1 | v1 | Capability-gated; breaking signatures require a new API major |
| Browser evidence | Chromium and Firefox | WebKit | Independent Standalone and TYPO3 13/14 static/interactive, keyboard, responsive, editor, and accessibility journeys |

The standalone zero-configuration path still accepts one existing root and creates the implicit `default` library with alias `fr`, standalone renderer, static preview, and no adapters/assets. Configured multi-library behavior is additive. TYPO3-only capabilities remain visibly unavailable in standalone mode; they never fall back to lower fidelity.

## Public contract versions

- Adapter API: v1.
- Project configuration: schema v1.
- Scenarios, slot policy, diagnostics, CLI output, presets, profiles, lifecycle,
  graph, review, fixture catalogue, and accessibility evidence: v1.
- Static export: legacy manifest v1 and strict profile-driven manifest v2.

## Deprecation and coordination

Deprecations identify the replacement, first affected release, warning behavior,
earliest removal boundary, and recovery path in [deprecations.md](deprecations.md).
Schema/API version changes require migration notes and independent
lowest/highest lanes before release.

Standalone and TYPO3 package versions are coordinated for release artifacts. TYPO3 `composer.json`, `ext_emconf.php`, documentation release metadata, archive names, and standalone compatibility notes must agree before publication. Local validation builds artifacts only; tags, pushes, TER uploads, registrations, deployments, and license changes remain separate explicit actions.
