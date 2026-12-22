# Workbench guide

The workbench is a compact component-development surface shared by the standalone and TYPO3 integrations where their capabilities overlap. The active renderer and unsupported capabilities are always visible; a request never chooses the renderer, adapter, root, service, class, or capability.

## Navigation and context

Named libraries use unique aliases. Component IDs are qualified when necessary, and collisions are reported instead of resolved by registration order. Library, category, lifecycle, and tag filters operate on public catalogue data. The inspector renders accessible controls from the analyzed component contract and optional deterministic providers; unsupported control types remain explicit.

Tolerant discovery keeps valid components visible while invalid components retain scoped diagnostics. Strict validation and export still fail when required input is invalid. Parser-backed Fluid analysis does not execute templates or ViewHelpers; a degraded lexical result states its lower fidelity.

## Onboarding, dashboard, and role help

The onboarding panel detects public library/capability identity, previews every proposed sample byte and digest, requires a one-time confirmation, refuses overwrite, and verifies the new files. The capability dashboard summarizes runtime versions, libraries, health, namespaces, adapters, assets, capabilities, collisions, and last local results without exposing roots, credentials, backend users, or request state.

The top-bar role menu links component authors to context/controls, reviewers to documentation, integrators to the dashboard, and setup users to onboarding. Product labels are complete in English and German; project/component names, authored values, code, and documentation remain project data rather than translated UI.

## Evidence tools

- lifecycle metadata adds optional owner, status, accessibility, theme, viewport, tag, and replacement evidence;
- the component graph shows static dependencies, dependants, cycles, scenario coverage, cross-library edges, and qualified usage evidence without claiming exhaustive runtime use;
- profile matrices describe viewport, theme, state, motion, direction, locale, content, network, and media expectations and surface missing capabilities;
- the token explorer resolves DTCG aliases/themes and CSS custom properties with cycle and raw-value diagnostics;
- audit adapters normalize local/imported accessibility and visual evidence; suppressions require a reason and expiry;
- watch mode refreshes only affected work and consumes external build readiness without executing a build command;
- the review builder creates a self-contained read-only catalogue with exact scenario/theme/viewport tuples, sandboxed previews, and deterministic reports;
- the diagnostics command previews a redacted local support bundle and never uploads it.

## Accessibility and recovery

Core flows are keyboard operable, return focus after modal close, expose labelled landmarks/live regions, reflow at 390px and 200% zoom, support light/dark/forced-color/reduced-motion policies where applicable, and retain visible focus. Failed writes preserve previous files and clean stages. Static preview, English labels, read-only scenarios, and no adapters remain the conservative recovery state.
