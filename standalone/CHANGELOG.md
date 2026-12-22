# Changelog

## Unreleased

- Share component sources, scenarios, XLIFF, public assets and portable preview
  data with TYPO3 using optional `Configuration/Fractal` conventions and a
  maintained independent example. Detect literal extension metadata safely
  during setup without executing registration code.
- Preserve portable typed link/media arguments and nested inspector overrides;
  materialize real project objects only through an explicit native resolver.
  Align pure format helpers and translation-domain resolution with Core13/14.
- Bind exact Vite8 entry identities and package prefixes, select actual rendered
  dependency graphs and support declared Content Blocks asset paths without
  installing TYPO3 in Standalone.

- Provide 24 common TYPO3 ViewHelpers in Standalone through original portable
  implementations, explicit URL/media/translation fixtures in `renderer.viewHelpers`,
  safe rich-text preview and prepared responsive-image variants. Share configuration
  across nested previews and HTTP/CLI exports without bootstrapping TYPO3.

- Preserve JSON object roots and nested object values across preview and export;
  audit nested `srcdoc` resources when reporting export portability. Recover
  Scenario selection after invalid temporary Context edits and render valid
  initial Scenarios before applying only explicitly edited Context controls.

- Render Context edits to repeated and nested component invocations on the
  server, using typed scoped overrides shared by preview and HTTP/CLI export.
  Show actual invocation values, preserve active unsaved Scenarios, reject
  stale identities and unsafe values, normalize actual Fluid defaults across
  compiled/interpreted templates, and remove the former local DOM patch.

- Refine export portability using the selected static resource graph; expose
  external/missing resource notices in result JSON and the export UI, clear
  repaired notices, and retain URL queries/fragments and module URL semantics.

- Retain configured libraries, namespaces, layout/partial paths, asset plans,
  adapters and v2 contributions in CLI exports; add complete `--library` scope
  selection and explicit `--include-scripts`. HTTP exports follow the trusted
  static/interactive preview strategy.

- Preserve declared public asset paths in static exports, keeping compiled
  module/CSS imports and media URLs intact; inventory and verify these copies
  and reject conflicting paths, reserved artifact paths and target symlinks.

- Enable confined CLI scenario editing with explicit write/root options;
  pin workbench requests to the configured host and mutation origin while
  retaining public anonymous declared assets and existing revision conflicts.

- Isolate compiled component templates, layouts and partials by resolver identity,
  allowing cached native, aliased, Standalone and preview rendering in one process.
- Coordinate scenario loading and inspector switches with preview rendering;
  recover the Render button after invalid context input.
- Read structured Fluid defaults accurately, support array/list JSON controls,
  and preserve safe JSON objects through adapter normalization.
- Merge repeated Vite output references and honor explicit CSS entry selection.

- Keep the Render button on the active Scenario inspector draft, matching
  export and preserving unsaved nested slots; retain Context inspector behavior.

- Preserve empty image and poster references when rebasing interactive media;
  avoid turning intentionally empty resources into blocked asset-root requests.

- Configure `assets.viteBase` explicitly for non-root Vite builds, including
  flat `/assets/` bundles; retain the setting through configuration snapshots
  and the TYPO3 Site/extension bridge.

- Serve Vite dynamic chunks and referenced media/fonts, retain lazy execution
  and selected-entry CSS behavior, and keep global unsplit stylesheets.
- Add optional `inject: false` asset metadata for runtime-loaded resources;
  preserve it through standalone markup and the TYPO3 asset bridge.

- Export the selected Scenario inspector draft, including unsaved root and
  nested slot edits; keep Context inspector export using its current fields.

- Add declared image/video/audio resources, static-frame CSP enforcement, and
  streaming asset GET/HEAD with single-byte-range support.
- Isolate interactive resources, including CSS subresources, from the workbench
  cookie host. Loopback uses a separate hostname automatically; other hosts
  require an explicit asset origin. Honor dedicated asset bases in the frame
  and constrain the generated base element with CSP.

- Use the consuming project's Composer autoloader in all CLI entry points and
  the `serve` HTTP process, including custom vendor paths and path symlinks.
- Render JSON object maps as PHP arrays only for declared Fluid `array`
  arguments, recursively at root and nested component boundaries; preserve
  object arguments and stored scenario values.
- Require patched CommonMark and Symfony YAML versions; refresh the lockfile
  to CommonMark 2.10.7 and YAML 7.4.23 to resolve four security advisories.

- Align scenario discovery with selected libraries, stable multi-library identities, and existing write-root permissions.

- Fix workbench search ranking, theme persistence, component-aware review links,
  role navigation, export feedback, mobile navigation and preview/output layout.
- Execute selected context, value, inspector and export providers in the runtime;
  normalize preview values and apply declared adapter profile selections.
- Read normal Vite manifests, including `.vite/manifest.json`, while retaining
  the existing Fractal manifest contract and confined file access.
- Create isolated atomic manifest-v2 HTTP export artifacts with bounded retention.
  HTTP consumers use `artifactId` instead of the removed absolute
  `targetDirectory`; legacy CLI manifest-v1 output is unchanged.
- Confine documentation discovery and relative links; localize review views;
  reject invalid editorial metadata and display honest empty evidence states.

## 1.2.0 - 2026-08-25

### Behavior

- Connect `serve` to effective multi-library configuration, stable library
  routes, declared assets, static/interactive strategies, localized component
  documentation, reusable offline fixtures, and scoped performance evidence.
- Add safe Composer-library discovery, broad-root diagnostics, precise export
  portability capabilities, and deterministic configuration snapshots.

### Configuration

- Add a neutral resolved-configuration contract with per-value provenance,
  conflict state, safe public serialization, deterministic fingerprints, named
  adapter profiles, and a TYPO3-to-Standalone snapshot bridge.
- Retain configuration schema v1 and the legacy one-root Standalone default;
  invalid higher-priority layers fail instead of falling back.

### Security

- Resolve assets before server launch, preserve opaque-origin interactive
  preview isolation, and deny undeclared origins, traversal, credentials, and
  request-selected adapters or implementation identities.
- Verify static and interactive journeys in Chromium, Firefox, and WebKit.

### Adapters

- Add versioned adapter bundles, deterministic dependency/conflict resolution,
  declarative presets, six removable TYPO3 ecosystem packages, existing-
  extension scaffolding, and reusable positive/negative contract-test traits.
- Replace ambiguous export support with separate renderability, portability,
  and endpoint capabilities.

### UI

- Add complete multi-Site/library/language/theme/profile review selection,
  human-labelled adapter status, a read-only editor guide, and a source-
  separated accessibility evidence workspace without aggregate scoring.

### Deprecations

- Adapter API v1's `staticExport` input remains readable but emits
  `capability.static_export_deprecated`; use `canRenderForExport`,
  `exportIsSelfContained`, and `supportsExportEndpoint` before API v2.
- Legacy export binaries and string-slot request input remain available under
  the documented 1.x compatibility policy; use `typo3-fractal export` and
  structured slot-node lists.

### Migrations

- Add 1.2 migration guidance for profiles/snapshots, bundle registration,
  diagnostic taxonomy, export portability, localized documentation, and the
  warning/removal policy for compatibility bridges.

## 1.1.0 - 2026-08-25

- Add versioned configuration with safe layered overrides, named component
  libraries, deterministic adapter registration, API-v1 provider contracts,
  Composer metadata discovery, a scaffold command, and a reusable test kit.
- Add normalized renderer capabilities/results, tolerant structured diagnostics,
  parser-backed Fluid contract analysis, declared preview assets, constrained
  interactive previews, accessible inspector controls, and capability reporting.
- Add the unified lifecycle CLI, confirmed onboarding, targeted file watching,
  privacy-preserving support bundles, profile-driven atomic export, and safe
  CommonMark rendering.
- Add optional lifecycle metadata, dependency/usage graphs, scenario profiles,
  DTCG/CSS token exploration, normalized accessibility/visual evidence, and the
  self-contained read-only review application.
- Complete English/German workbench localization and document the preview release
  channel, API/schema compatibility, migration/recovery, and tested matrices.
- Deprecate the `dphillips-export` and `typo3-fractal-export` entry points in
  favor of `typo3-fractal export`; both remain available for at least one
  coordinated preview release.

## 1.0.0

- Publish the framework-independent runtime as a dedicated Composer package.
- Discover Fluid components and adjacent Markdown, scenario, and slot-policy files.
- Add safe structured composition, scenario validation/persistence, preview, and
  static export.
- Support Fluid `^4.3 || ^5.0` on PHP `^8.2`.
