# Static export consumer guide

TYPO3 Fractal static exports are portable early-preview directories for tools that need to inspect Fluid components without running TYPO3 Fractal. The legacy manifest-v1 exporter remains available during migration. Explicit `rendered`, `review`, and `source` profiles produce manifest-v2 bundles through a staged, validated, atomically promoted path.

Export capability claims are deliberately separate: `canRenderForExport`
answers whether content can be produced, `exportIsSelfContained` describes the
backend's support for independent snapshots, and `supportsExportEndpoint` controls the HTTP
boundary. Every new manifest includes a `portability` notice. A TYPO3-native
snapshot may be produced while declaring `selfContained: false` and
`runtimeRequired: typo3`; consumers must display that notice and must not call
such a snapshot independently runnable.

The concrete artifact refines that backend capability. The exporter checks the
selected HTML, declared asset dependency edges, recognizable CSS URLs/imports
and literal module imports/re-exports/`new URL(..., import.meta.url)` references
against the files it actually bundles. External or missing references produce
`selfContained: false`, `runtimeRequired: external-resources`, and a notice in
both manifest versions, the result JSON and the workbench export UI. Unused
remote declarations are not treated as executed resources. Nothing is fetched
or copied from an undeclared source directory to make the check pass.
The audit also inspects static `iframe srcdoc` documents recursively, using
their inherited or local base URL. Embedded documents that exceed the audit's
depth or size limits, or whose base cannot be resolved locally, are reported
as unresolved. Active data-document URLs are handled conservatively.

This is a static resource check, not a complete JavaScript/CSS interpreter or
an application-service emulator. Computed URLs, import maps, API calls, form
services and navigation still need application-specific verification. Ambiguous
recognized references may conservatively be reported as unresolved. A positive
resource check does not prove every application interaction. Serve and verify
the selected scenarios, including media and dynamic interactions.

Static export is an output capability, not source authoring. It writes beneath the configured target and never modifies templates, Markdown, slot policies, or scenario files. Exported HTML is a preview artifact, not a production deployment bundle.

## Create an export

To retain the same library, namespaces, layout/partial paths and declared assets
as the configured workbench, use the project-aware command:

```bash
bin/typo3-fractal export --project-root . --library default --profile review --include-scripts
```

`--library` is optional when only one library exists. `--include-scripts` is an
explicit opt-in for declared executable assets in the artifact. Without it,
declared scripts are copied but omitted from generated head markup. This
switch does not sanitize authored HTML or provide a script sandbox for exports.

Export every discovered component with default context:

```bash
bin/typo3-fractal export \
  --components-root /absolute/path/to/Resources/Private/Components \
  --target var/fractal-export
```

Omitting `--profile` selects the compatibility manifest-v1 writer. New consumers should select a manifest-v2 profile:

```bash
bin/typo3-fractal export \
  --components-root /absolute/path/to/Resources/Private/Components \
  --target var/fractal-export \
  --profile review \
  --tool-version 1.2.3 \
  --configuration-digest sha256:44136fa355b3678a1146ad16f7e8649e94fb4fc21fe77e8310c060f61caaff8a
```

`--replace-existing` is valid only with an explicit v2 profile. It safely replaces the exact configured non-empty target by moving it aside, promoting the validated sibling staging directory, restoring the prior target if promotion fails, and removing the private backup after success. Without this flag, a non-empty target is never merged or modified.

Verify a promoted v2 bundle without rendering or writing:

```bash
bin/typo3-fractal export --verify var/fractal-export
```

Verification checks the manifest digest, exact inventory, artifact sizes and SHA-256 values, and every component/asset reference. It exits non-zero for missing, extra, changed, symlinked, or unsafe artifacts.

## Manifest-v2 profiles

| Profile | Rendered HTML/preview | Declared local assets | Documentation | Scenarios/policies | Fluid templates |
| --- | --- | --- | --- | --- | --- |
| `rendered` | yes | yes | no | no | no |
| `review` | yes | yes | yes | yes | no |
| `source` | yes | yes | yes | yes | yes |

Only discovery-declared adjacent documentation, scenario, policy, template files and canonical asset descriptors are eligible. No profile scans additional source trees, follows symlinks, runs a package manager, copies undeclared files, publishes a bundle, or claims to produce a production deployment artifact.

Manifest v2 records the producer name/version, caller-supplied effective-configuration digest, backend ID and capabilities, capability/contract/asset/bundle digests, per-component contract digests, and a sorted file inventory containing SHA-256 and byte size. It contains no staging path or target path, so identical inputs and options produce identical manifest bytes across output directories.

The trusted HTTP constructor can receive server-selected `ExportOptions`;
request bodies cannot select profile or replacement policy. Without trusted
options, the HTTP boundary selects the manifest-v2 `source` profile. This does
not change the CLI compatibility path: omitting `--profile` on the CLI still
selects manifest v1.

The trusted HTTP constructor also accepts `includeScripts` (default `false`).
The Standalone workbench and TYPO3 backend derive this choice from their
server-selected preview strategy: interactive exports include declared scripts;
static exports omit them. Request JSON cannot select this option. Exported
documents run outside the workbench iframe and its CSP/sandbox, so review
exported code and serve artifacts on a dedicated local preview origin.

Export selected defaults with repeatable options:

```bash
bin/typo3-fractal export \
  --components-root /absolute/path/to/Resources/Private/Components \
  --target var/fractal-export \
  --component atom.button \
  --component organism.layout
```

Use repeatable `--request <json-file>` for preview request objects or an object with a `requests` array. Request files accept structured slot-node lists and the version-1 legacy string-slot compatibility shape. A preview JSON artifact that used any legacy string slot contains `deprecations: ["legacy_string_slots"]`.

Example structured request file:

```json
{
  "component": {"identifier": "organism.layout"},
  "context": {
    "arguments": {"label": "Exported composition"},
    "slots": {
      "default": [
        {"type": "text", "text": "Exported safely."},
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

The HTTP `POST /export` boundary accepts one request in the same shape only when
`TYPO3_FRACTAL_EXPORT_TARGET` is configured. Every request publishes atomically
to a new `<configured-base>/http-artifacts/<artifactId>/` directory. Its JSON
response contains `artifactId`, `manifest`, `schema`, component records, and v2
profile/digest metadata. It does not contain `targetDirectory` or another
absolute server path. The default retention is 32 artifacts and 24 hours;
cleanup runs under the export lock after a successful publication and preserves
the current artifact. A failed publication removes its partial artifact.

`artifactId` is a storage-relative identifier, not a public URL. A host that
wants downloads must map it through a confined, authorized route and must not
accept arbitrary filesystem paths. The generated TYPO3 frontend may expose
this preview-artifact export while remaining structurally unable to read or
write scenarios.

Selected export-contribution providers run only from this explicit export
operation, once for the requested component set. Their typed contributions are
included in the v2 inventory and checksum. The exporter rejects untyped or
conflicting contributions, generated-namespace replacement, more than 32
contributions, more than 128 files, files over 1 MiB, or more than 8 MiB in
aggregate; rejection rolls back the artifact.

## Export shape

```text
manifest.json
manifest.schema.json                         # manifest v1
export-manifest-v2.schema.json               # manifest v2
components/<component-identifier>/index.html
components/<component-identifier>/preview.json
templates/<original-component-path>.fluid.html                # source or v1
documentation/<original-documentation-path>.md                # review/source or v1
metadata/scenarios/<declared-component-path>.scenarios.json    # review/source
metadata/policies/<declared-component-path>.fractal.json       # review/source
assets/<declared-asset-id>/<declared-filename>                 # when local source exists
<declared-public-path>                                       # local public asset copy
```

Asset entries retain their compatibility `outputPath` and add nullable
`publicPath`. A declared local asset with a local public URI is also copied to
that public path, preserving the original bytes, relative module/CSS imports,
root-relative media references and integrity metadata. Identical overlapping
copies collapse; differing content at one path, file/directory conflicts,
encoded separators, traversal and reserved bundle paths are rejected. Both
paths are included in the v2 file inventory and verified. No undeclared source
directory is copied.

Query parameters and fragments are preserved in generated resource URLs;
filesystem copies use only the decoded pathname. This also preserves module
behavior that reads `import.meta.url`.

Serve the export directory as the HTTP document root, then open
`/components/<component-identifier>/index.html`. For example:

```bash
python3 -m http.server 8081 --bind 127.0.0.1 --directory var/fractal-export
```

Built assets may contain root-relative URLs, so arbitrary URL subpath mounts
and `file://` previews are not supported for these bundles. The exporter does
not rewrite compiled JavaScript/CSS or rebuild the consumer project. External
services and undeclared resources still require their original environment.

The `documentation/` file exists only when the component resolves adjacent Markdown. Manifest `documentation` and `sourceDocumentation` fields are always present and nullable.

Manifest-v1 component entries contain:

| Field | Meaning |
| --- | --- |
| `identifier` | Stable discovered component/variant identifier. |
| `displayName` | Human-readable discovered name. |
| `html` | Browser-openable rendered preview, relative to `manifest.json`. |
| `preview` | Normalized request/model/render response JSON, relative to `manifest.json`. |
| `template` | Copied Fluid template, relative to `manifest.json`. |
| `sourceTemplate` | Component-root-relative provenance; not an export-root path. |
| `documentation` | Copied Markdown path relative to `manifest.json`, or `null`. |
| `sourceDocumentation` | Component-root-relative provenance, or `null`; not an export-root path. |

Preview-only component-scope instrumentation comments are removed from exported HTML.

## Safe consumer workflow

1. Resolve the directory containing `manifest.json` as the export root.
2. Parse `manifest.json`, select behavior by its explicit v2 `schemaVersion` or the documented v1 shape, and validate it with the top-level `schema` artifact.
3. For v1, ignore unknown additive fields. For v2, reject unknown fields according to its strict schema.
4. Normalize every referenced artifact path against the export root.
5. Reject empty/absolute paths and any normalized value that escapes the export root.
6. Treat `sourceTemplate` and `sourceDocumentation` only as display/provenance metadata.
7. Use `preview` for navigation, argument/slot schemas, normalized request data, deprecation markers, and rendered HTML instead of scraping `index.html`.
8. Render copied Markdown with the consumer's own safe renderer; source Markdown is not pre-rendered/sanitized HTML.

Example root-confined resolution:

```php
function resolveExportPath(string $exportRoot, string $relativePath): string
{
    if ($relativePath === '' || str_starts_with($relativePath, '/')) {
        throw new RuntimeException('Manifest path must be relative.');
    }

    $root = realpath($exportRoot);
    $candidate = realpath($exportRoot . DIRECTORY_SEPARATOR . $relativePath);
    if (!is_string($root) || !is_string($candidate)) {
        throw new RuntimeException('Manifest path could not be resolved.');
    }

    $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($candidate, $prefix)) {
        throw new RuntimeException('Manifest path escapes the export root.');
    }

    return $candidate;
}
```

Do not trust an export merely because the producer normally rejects traversal. A package may have been altered after generation.

## Importing templates

Copied templates retain their component-root-relative layout below `templates/`. A TYPO3 extension may map them into its own collection, but it should never overwrite existing files automatically. Review source, documentation, dependencies, style ownership, and component identifiers before import.

Manifest v1 and the v2 `rendered` profile do not contain scenarios or slot policies. The v2 `review` and `source` profiles copy only discovery-declared scenario/policy files for review or explicit migration; validate them against the target component catalog before importing and never infer additional paths.

## Compatibility and migration

- `manifest.schema.json` uses JSON Schema draft 2020-12 and permits unknown fields for additive evolution.
- Manifest v2 has `schemaVersion: 2`, references `export-manifest-v2.schema.json`, rejects unknown top-level fields, and uses an explicit profile. Consumers must select behavior by `schemaVersion`, never by guessing from available files.
- The v2 `files` list is authoritative and excludes `manifest.json` to avoid a recursive self-digest. `bundleDigest` covers every other manifest field, including every inventoried file digest.
- Manifest artifact paths are relative to `manifest.json`, never the consumer process's current directory.
- Full CLI export without filters exports all discovered components. An explicit empty request set is valid at the exporter API boundary.
- Legacy string-slot preview data remains readable in version 1 but is marked deprecated. New producers should use structured node lists described in `docs/scenarios.md`.
- A breaking manifest or scenario change requires explicit migration/versioning; consumers must not silently reinterpret unknown versions.

## Failure and rollback

The CLI exits non-zero for invalid options, missing roots/targets, invalid request JSON, unknown/invalid components, render failures, or filesystem failures. The HTTP boundary returns stable JSON errors such as `invalid_json`, `invalid_request`, `unknown_component`, and `export_failed`.

Manifest v1 retains its historical direct-write behavior and should be selected for compatibility only. Manifest v2 creates a new unpredictable sibling staging directory, writes the complete bundle, validates the manifest digest, exact file inventory, sizes, SHA-256 values and referenced artifacts, then renames it to the exact target. A failed write or validation removes staging and leaves the prior target untouched. A failed replacement promotion restores the prior target.

The exporter never merges directories. It rejects target symlinks, non-directory targets, duplicate component requests, unsafe declared paths, missing declared sources/assets, and non-empty targets without explicit safe replacement. Staging/backup names and absolute paths are never serialized. Deleting or publishing the promoted bundle remains a separate external action.
