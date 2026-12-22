# Current limitations

TYPO3 Fractal is a preview development workbench, not a public production content-authoring service.

- The unified standalone `serve` launcher routes multiple libraries and declared asset providers/simple JSON manifests. Multi-library, asset-backed and interactive sessions require an explicit `--mode`; interactive mode also requires trusted configuration. It binds only to loopback and does not provide TYPO3 runtime services.
- Standalone provides a [documented subset of TYPO3 ViewHelpers](standalone-viewhelpers.md) through portable implementations and explicit preview fixtures. Full TYPO3 request attributes, Site/Context APIs, native ViewHelper services, DI and AssetCollector semantics require the TYPO3-native renderer inside a valid request.
- Interactive preview is opt-in and runs only declared scripts in a constrained sandbox/message policy. It is not an arbitrary same-origin application host.
- Watch mode observes approved project inputs and an optional external build-status JSON file. It never starts project-provided commands or shell pipelines.
- Static component graphs and optional usage adapters provide evidence, not exhaustive dynamic runtime usage. Dynamic Fluid names, database content, or application-specific resolution may remain unknown.
- Token references and quality audits are evidence-qualified. They do not claim complete CSS/runtime coverage, and no browser/audit tool is bundled or executed implicitly.
- The review app is static and read-only. It shows only explicitly exported scenario/theme/viewport combinations and does not invent fallbacks.
- Diagnostics bundles are local JSON summaries only. They omit source/content/values/private state and never upload.
- Composer TYPO3 13.4/14 lanes are independently verified. Classic/TER archives use prepared dependencies and cannot discover arbitrary Composer adapter packages at runtime.
- Browser gates exercise Chromium, Firefox, and WebKit across Standalone and
  TYPO3 13/14. They cover representative development journeys, not every browser
  version, operating system, assistive technology, or project-specific script.
- The editor view is read-only and shows guidance only when a component has a
  valid adjacent `*.editor.json` sidecar. It is not a workflow/approval system.
- The accessibility workspace separates automated, manual, and synthetic
  evidence by exact tuple. It does not run an audit implicitly, persist review
  decisions, claim complete assistive-technology coverage, or certify a component.
  The standard TYPO3 controller supplies no recorded evidence; it shows an
  explicit empty state until an integration supplies actual observations.
- Localized documentation resolves declared adjacent files and deterministic
  fallbacks. It does not translate project content or infer a locale from text.
- Performance reports use local scoped measurements and relative budgets; they
  are diagnostic evidence, not cross-machine benchmark promises.
- No command, document, or local release helper authorizes tags, pushes, registration, marketplace/TER upload, deployment, production mutation, permission changes, or license selection.

When a required capability is absent, the correct outcome is a scoped diagnostic or unavailable state. Do not bypass a failure by changing renderer fidelity, ignoring an asset, dropping an adapter, copying an unsafe source, or presenting partial data as complete.
