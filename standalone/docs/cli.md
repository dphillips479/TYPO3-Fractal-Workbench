# TYPO3 Fractal command line

The Composer package exposes one primary `typo3-fractal` executable. All commands accept `--format human|json`; human is the default except for `capabilities`, which defaults to JSON. `doctor` and `validate` additionally accept `--format sarif` for CI annotations. JSON results use `contracts/cli-output-v1.schema.json` and always contain schema version, command, status, exit code, data, and shared diagnostic-v1 entries.

Exit codes are stable:

- `0`: success, including a result with non-fatal warnings;
- `1`: validation or runtime failure;
- `2`: invalid command usage.

Absolute private paths, credentials, tokens, backend users, request state, and trusted exception causes are removed from public output. Configuration and adapter activation come only from local project files and Composer metadata; HTTP fields cannot select adapters, classes, services, roots, commands, credentials, or capabilities.

## Initialize

    typo3-fractal init --project-root .

`init` detects `components`, `Resources/Private/Components`, or `Resources/Private/Templates/Components`, then falls back to the project root. It prints the exact proposed `fractal.yaml`, relative path, and SHA-256 digest without writing. `--components-root` and `--output` accept confined project-relative paths. `--write` stages, verifies, and atomically promotes one new file; it never overwrites an existing file. `--dry-run` is explicit but redundant because it is the default.

## Serve

    typo3-fractal serve --project-root . --bind 127.0.0.1:8080 --mode static

`serve` loads effective schema-v1 configuration and the trusted standalone adapter plan before launching PHP's built-in server through a fixed argument array. Only `127.0.0.1` or `localhost` may be bound; the command never executes a project-supplied command. `--dry-run` returns the exact normalized launch plan without starting a process.

The launcher publishes each configured library at
`/libraries/<stable-library-id>/` and includes the complete visitable URLs in
its dry-run output. A single-library static project keeps the legacy `/` route
and may omit `--mode`. Multi-library, manifest-backed, and interactive sessions
must pass `--mode=static` or `--mode=interactive`; finding a script never enables
it. Interactive mode must also be authorized by `preview.mode: interactive` and
uses an opaque-origin `allow-scripts` sandbox without credentials or same-origin
access.

Trusted active asset providers and every configured simple JSON manifest are
resolved before the server starts. Their declared local sources remain confined
to the project and are served only at their declared public URI. Undeclared or
missing assets, traversal, incompatible mode/configuration pairs, and unsafe
origins fail with shared machine-readable diagnostics. `--dry-run` exposes the
resolved asset allowlist and effective preview security policy. The request
router reloads trusted configuration and Composer adapter metadata; request
input cannot alter adapters, libraries, assets, or preview mode.

To edit scenarios through this same server, opt in and name the existing
project-relative write directory:

    typo3-fractal serve --project-root . --mode static --allow-scenario-writes --scenario-root components

Use `--mode interactive` with an authorized interactive project to combine
scenario editing with its declared scripts, media and Vite build. Both authoring
options are required together. `--dry-run` reports `authoring.enabled` and the
relative root; it does not write. The default server remains read-only even if
scenario-write variables were inherited from the shell. Only sidecars derived
from discovered templates inside this root are writable; the same revision
conflicts, validation, locking and atomic replacement rules apply.

Workbench requests must use the configured UI host and port. Mutations also
reject foreign/opaque `Origin` headers and cross-site Fetch Metadata. Local CLI
HTTP clients may omit those browser headers. A trusted reverse proxy configured
with `TYPO3_FRACTAL_PUBLIC_ORIGIN` must preserve the public `Host` header.
Declared asset routes retain public anonymous CORS for the isolated frame.

## Doctor

    typo3-fractal doctor --project-root . --bind 127.0.0.1:8080 --adapters

`doctor` checks PHP/Fluid identity, effective configuration/provenance, readable confined roots and assets, tolerant component discovery, a loopback port, adapter compilation, capabilities, and unavailable-adapter remediation. `--adapters` includes the complete redacted active plan: ordered descriptors, requirements/provisions, registration package/method/version where available, replacements, cache/lifecycle/access metadata, enabled bundles, digests, selection, diagnostics, and configuration provenance.

`doctor --adapter-resolution` adds the canonical per-kind resolution report used
by the UIs. Each provider record shows its registration source and package,
applicable profile/setting, public implementation/service identity, Adapter API
version, override source, required/provided/missing capabilities, and readiness.
Human and JSON output serialize this same report; no DI-container inspection is
required.

Repeat `--adapter-manifest path/to/typo3-fractal.adapter.json` to validate generated schema-v1 doctor metadata. API version, stable ID/checks, and declared Composer/TYPO3 registration files are checked before the summary is accepted. The manifest reports compatibility; it never enables an adapter.

## Validate

    typo3-fractal validate --project-root . --format sarif

`validate` loads the same configuration and adapter plan, then performs tolerant discovery across every configured library/root. Scenario, policy, contract, duplicate, reference, and adapter errors make the command exit `1` while unrelated valid component counts remain visible in JSON. Locations are project-relative. No preview is silently produced from an incomplete registry or invalid component.

## Export

    typo3-fractal export --project-root . --dry-run
    typo3-fractal export --components-root components --target build/fractal --profile review

The unified command retains all existing static-export options. Use
`--project-root` or `--config` to export with the effective configuration,
including library aliases, all template roots, layout/partial paths, assets,
selected context/value adapters and manifest-v2 export contributions. These
options remain effective when explicit components-root and target options are
also provided. Omitting either root or target also loads project configuration.
The resolved configuration digest is recorded unless supplied explicitly.

With multiple libraries, select `--library <id>` to include all roots of one
library. Alternatively, `--components-root` can select a matching declared
single-root library. Ambiguous, unknown or conflicting selections fail before
writing. An omitted target uses the effective configured export target.

Declared executable assets are copied but not injected by default. Add
`--include-scripts` explicitly to include them in exported HTML. This export
option does not enable scripts in the workbench preview. `--dry-run` validates
discovery and resolves declared assets without rendering or invoking export
contributions; it previews component paths and script selection without writing.
A real export continues to use staged manifest-v2 verification and atomic
promotion when an explicit profile is selected. Fully explicit legacy
root/target execution without project/config/snapshot/library options retains
its configuration-free behavior.

The legacy `dphillips-export` and `typo3-fractal-export` executables and options
remain distributed throughout 1.x. Prefer `typo3-fractal export`; 2.0.0 is the
earliest removal release. Direct legacy execution preserves historical machine
output, while unified help and release documentation carry the warning.

Export results and manifest-v2 bundles include a portability notice. Rendering,
self-contained portability, and endpoint support are separate capabilities; a
successful TYPO3-native export can therefore still require TYPO3 at review
time. The UI and JSON expose the same three booleans.

## Capabilities

    typo3-fractal capabilities --project-root .

This read-only command emits PHP/Fluid/TYPO3 environment identity, renderer and preview mode, libraries, effective capabilities, active/unavailable adapter state, package registration metadata, and configuration provenance. In standalone mode TYPO3-only providers remain visibly unavailable with missing-capability remediation; no database is required and no lower-fidelity adapter is substituted.

## Diagnostics

    typo3-fractal diagnostics --project-root . --format json

`diagnostics` previews the complete schema-v1 privacy-preserving support bundle, byte count, SHA-256, output path, and every omitted category without writing. It includes aggregate runtime/configuration/component/graph/diagnostic summaries only. Source, documentation, authored values, rendered output, private paths, environment/process values, credentials, users, request/browser state, and upload behavior are excluded.

A write requires `--write --confirm <contentSha256>` from the current inspected preview. It atomically creates one owner-readable project-local JSON file and refuses overwrite. There is no upload or remote destination option. See [support.md](support.md).

## Watch refresh

Add `--watch` to `serve` to monitor trusted configured roots. `--build-status <relative-json>` consumes a bounded external build-readiness document; it never starts the build or accepts a command. See [watch.md](watch.md).

## Adapter scaffolds

    typo3-fractal make-adapter --kind asset --namespace 'Vendor\Site\Fractal' --adapter-id vendor.assets --package vendor/site --output build/adapter

`make:adapter` is an equivalent spelling. The SDK command remains dry-run by default and writes only with `--write`; see `docs/adapters/` for test-kit, packaging, TYPO3, Classic, compatibility, and doctor details.

Existing TYPO3 extension mode detects its package and single confined PSR-4
namespace without scanning parent/vendor directories:

    typo3-fractal make-adapter --target-extension packages/site_package --adapter-id vendor.site --providers asset,value --bundle

The dry-run includes the exact create/replace diff. Use `--write` to apply only
new files or `--write --confirm-overwrite` after reviewing any replacements.
Invalid automation input exits `2`; unexpected staged I/O failure exits `1`
after rollback; success/help exits `0`.
