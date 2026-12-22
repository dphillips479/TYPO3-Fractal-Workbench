# Standalone preview and authoring runtime

TYPO3 Fractal's standalone runtime inspects and authors Fluid component libraries outside TYPO3 CMS. It uses the same discovery, validation, composition, preview, documentation, persistence, and export primitives as the generated TYPO3 integrations.

The browser UI provides component/variant navigation, declared argument controls, legacy and structured slot preview, named scenario workflows, a keyboard-operable composition outline, sandboxed preview, rendered HTML, component-local Markdown, light/dark themes, and a keyboard-resizable viewport. Scenario writes are disabled unless two independent configuration requirements are met.

This is an early-preview local development server, not deployment guidance. Bind it to loopback and do not enable writes on a publicly reachable interface.

For the supported `f:format.*`, links, images/media, URI and translation helpers,
see [Standalone ViewHelpers](standalone-viewhelpers.md).

## Component root layout

Point the runtime at a directory containing Fluid component templates:

```text
Resources/Private/Components/
└── Organism/
    └── Layout/
        ├── Layout.fluid.html
        ├── Layout.md
        ├── Layout.scenarios.json
        └── Layout.fractal.json
```

`ComponentDiscovery` scans `.fluid.html` and `.html` templates. `Organism/Layout/Layout.fluid.html` becomes `organism.layout`; a repeated final directory/file segment is collapsed.

Variants use `Component--Variant` naming:

```text
Organism/Hero/
├── Hero.fluid.html
├── Hero--Centered.fluid.html
├── Hero--Centered.scenarios.json
└── Hero.md
```

These become `organism.hero` and `organism.hero--centered`. Variant Markdown resolves beside the variant, then falls back to default component Markdown or directory `README.md`. Scenario lookup is exact and has no default fallback. Slot-policy lookup checks a variant `.fractal.json` first and then the default component policy.

Arguments declared with `<f:argument>` become context and nested-component controls. Slots declared with `<f:slot>` become insertion points. Adjacent Markdown is rendered with the conservative safe renderer; raw HTML and unsafe URLs are not executed.

See [Scenario and slot-policy authoring](scenarios.md) for the complete colocated formats.

## Install and run read-only

Install the package in the project that owns the component library:

```bash
composer require --dev dphillips/typo3-fractal

TYPO3_FRACTAL_COMPONENTS_ROOT=/absolute/path/to/Resources/Private/Components \
php -S 127.0.0.1:8931 \
  -t vendor/dphillips/typo3-fractal/public \
  vendor/dphillips/typo3-fractal/public/index.php
```

Open `http://127.0.0.1:8931/`. Existing scenarios can be read and previewed. The authoring UI consumes the endpoint's `writable: false` state and does not expose a successful mutation path.

## Enable trusted local scenario writes

Both an existing canonical scenario root and the exact value `1` are required:

```bash
TYPO3_FRACTAL_COMPONENTS_ROOT=/absolute/path/to/Resources/Private/Components \
TYPO3_FRACTAL_SCENARIO_ROOT=/absolute/path/to/Resources/Private/Components \
TYPO3_FRACTAL_SCENARIO_WRITES=1 \
php -S 127.0.0.1:8931 \
  -t vendor/dphillips/typo3-fractal/public \
  vendor/dphillips/typo3-fractal/public/index.php
```

Setting only the root or only the flag leaves writes disabled. The configured root must exist, must not be the filesystem root, and must contain the discovered component templates. The server derives `*.scenarios.json` targets from those templates; no client-supplied path is accepted.

Review scenario changes with Git. A failed validation, conflict, or filesystem replacement leaves the prior file intact and removes the temporary replacement.

## Configuration reference

| Variable | Default | Purpose |
| --- | --- | --- |
| `TYPO3_FRACTAL_COMPONENTS_ROOT` | none; required | Root scanned for Fluid component templates and read-only metadata. |
| `TYPO3_FRACTAL_UI_PATH` | `/` | Browser UI route; must start with `/`. |
| `TYPO3_FRACTAL_PREVIEW_PATH` | `/preview` | Preview JSON route; must start with `/`. |
| `TYPO3_FRACTAL_EXPORT_PATH` | `/export` | Export JSON route when an export target is enabled. |
| `TYPO3_FRACTAL_EXPORT_TARGET` | unset | Trusted base directory for isolated HTTP export artifacts; when unset the HTTP export route/action is disabled. |
| `TYPO3_FRACTAL_SCENARIO_PATH` | `/scenarios` | Scenario `GET`/`PUT` route; must start with `/`. |
| `TYPO3_FRACTAL_SCENARIO_ROOT` | unset | Existing canonical root used only to authorize and confine writes. |
| `TYPO3_FRACTAL_SCENARIO_WRITES` | unset/disabled | Only the exact string `1`, together with a valid scenario root, enables writes. |

Custom route values normalize one trailing slash. Route paths must start with `/`; invalid/missing required configuration returns `500 runtime_not_configured` rather than starting a partially configured runtime.

Enable HTTP export independently:

```bash
TYPO3_FRACTAL_COMPONENTS_ROOT=/absolute/path/to/Resources/Private/Components \
TYPO3_FRACTAL_EXPORT_TARGET=var/fractal-export \
php -S 127.0.0.1:8931 \
  -t vendor/dphillips/typo3-fractal/public \
  vendor/dphillips/typo3-fractal/public/index.php
```

Each successful request publishes a fresh manifest-v2 `source` artifact below
`<export-target>/http-artifacts/<artifactId>/`. The JSON response returns the
relative, opaque `artifactId` and manifest-relative paths; it never returns the
absolute server target. By default, publication retains at most 32 artifacts
and removes artifacts older than 24 hours during later successful requests.
Failed exports remove their incomplete directory. Export capability does not
grant scenario or source-file mutation.

## Preview transport

`POST /preview` accepts the preview request shape and returns normalized `request`, component `model`, and rendered `html`.

Structured slot values are ordered node lists:

```json
{
  "component": {"identifier": "organism.layout"},
  "context": {
    "arguments": {"label": "Standalone composition"},
    "slots": {
      "default": [
        {"type": "text", "text": "Before <script>unsafe</script>."},
        {
          "type": "component",
          "component": "atom.button",
          "arguments": {"label": "Continue"},
          "slots": {}
        }
      ]
    }
  }
}
```

Text is escaped. Nested component identifiers, arguments, slots, policies, cycles, depth, and aggregate limits are validated before Fluid renders them.

Version 1 still accepts string slot values and included-component context overrides for existing preview/export callers:

```json
{
  "component": {"identifier": "organism.hero"},
  "context": {
    "arguments": {},
    "slots": {"default": "Legacy slot value"},
    "components": {
      "atom.button": {
        "arguments": {"label": "Inspect components"},
        "slots": {}
      }
    }
  }
}
```

Any response containing a legacy string slot includes:

```json
{"deprecations": ["legacy_string_slots"]}
```

Legacy strings are a preview/export boundary only. They cannot be stored as scenario nodes.

`POST /export` accepts the same request shape only when
`TYPO3_FRACTAL_EXPORT_TARGET` is configured. Its default response describes a
manifest-v2 `source` bundle:

```json
{
  "export": {
    "artifactId": "export-20260905T120000Z-0123456789abcdef",
    "manifest": "manifest.json",
    "schema": "export-manifest-v2.schema.json",
    "manifestVersion": 2,
    "profile": "source"
  }
}
```

The configured target remains server-side storage and is not part of the HTTP
contract. Resolve `artifactId` only through an application-owned download or
inspection route with its own authorization; TYPO3 Fractal does not publish the
directory. See [the static export consumer guide](static-export-consumer.md).

## Typed adapter execution

Trusted configuration compiles adapters once into a request-local typed
runtime. Context, value, and control providers are connected to preview request
normalization and inspector discovery. An adapter whose declared kind does not
implement that kind's public interface fails before rendering.

Audit and export providers have explicit execution boundaries. Merely loading
the workbench, opening the inspector, or rendering a preview does not run an
audit or export provider. Call the runtime's explicit audit operation for an
`AuditRequest`; HTTP export calls the explicit export-contribution operation
once for the selected component set while creating the artifact.

## Scenario transport

Read one component's colocated scenario document:

```bash
curl --fail-with-body \
  'http://127.0.0.1:8931/scenarios?component=organism.layout'
```

An absent file returns `200`, `revision: null`, and a normalized empty document. Existing files return `revision: "sha256:<64 lowercase hex>"`. Unknown components return `404 unknown_component`.

Create or update with a complete document and JSON media type:

```bash
curl --fail-with-body \
  -X PUT \
  -H 'Content-Type: application/json' \
  --data-binary @scenario-write.json \
  'http://127.0.0.1:8931/scenarios?component=organism.layout'
```

`scenario-write.json` has the transport envelope:

```json
{
  "expectedRevision": null,
  "document": {
    "schemaVersion": 1,
    "component": "organism.layout",
    "scenarios": []
  }
}
```

Use `null` only to create a missing file. Use the current revision to update an existing file. A stale or mismatched revision returns `409 scenario_conflict` with `current` state for explicit reload/retry; it never overwrites silently. Writes disabled by configuration return `403 scenario_write_disabled`. Version 1 exposes no `DELETE` method.

The endpoint also rejects extra/missing query fields, extra envelope fields, non-JSON media types, invalid JSON, requests above 1 MiB, component mismatches, invalid node/policy data, unsafe paths, and unsupported methods with stable codes. See [the scenario guide](scenarios.md) and [security guide](security.md).

## Browser authoring behavior

The first composer is a structured outline, not a free-form canvas. On writable surfaces it supports:

- scenario selection and creation;
- label-only rename while preserving the technical scenario ID;
- declared argument controls on root and nested components;
- policy-filtered text/component insertion;
- remove, move up/down, indent, and outdent actions available by keyboard;
- save, reset, dirty-state warning, validation summary, preview status, and conflict reload/retry.

Direct server validation remains authoritative. A hidden or disabled browser control is not a security boundary.

## Troubleshooting

- `runtime_not_configured`: confirm `TYPO3_FRACTAL_COMPONENTS_ROOT` is an existing directory and every custom route starts with `/`.
- `scenario_write_disabled`: set both the canonical root and exact write flag, or intentionally stay read-only.
- `scenario_forbidden`: verify the discovered template and derived scenario parent are within the configured root and that neither scenario nor lock target is a symlink.
- `scenario_conflict`: reload the returned `current` document/revision, reapply the intended edit, and retry deliberately.
- `scenario_validation_failed`: use each violation's stable `code` and JSON Pointer `path`; do not parse the human message as an API contract.
- `unsupported_media_type`/`payload_too_large`: send `application/json` and keep the complete envelope at or below 1,048,576 bytes.

See the [public demo build](../../README.md).
