# TYPO3 Fractal standalone

TYPO3 Fractal is an early-preview, framework-independent Fluid component
workbench. It discovers components and adjacent Markdown/scenario/policy files,
renders safe structured compositions, offers a browser workbench, and exports
static component documentation.

Package identity:

- Composer: `dphillips/typo3-fractal`
- PHP: `^8.2` with `ext-dom` (ICU date patterns additionally need `ext-intl`)
- Fluid: `^4.3 || ^5.0`
- License: MIT

Standalone supports 24 common TYPO3 ViewHelpers through a portable preview layer.
See [supported helpers and fixture configuration](docs/standalone-viewhelpers.md).

## Installation

Install in the project that owns your component library. Until the split
package is published, add this path repository to that project's existing
`composer.json` (adapt the path; keep its other settings):

```json
{
  "repositories": [
    {
      "type": "path",
      "url": "../TYPO3-Fractal/standalone",
      "options": {
        "symlink": true,
        "versions": {"dphillips/typo3-fractal": "1.2.0"}
      }
    }
  ]
}
```

Then install the package:

```bash
composer require --dev dphillips/typo3-fractal
```

Run `vendor/bin/typo3-fractal --help` in the consuming project. Composer's
configured vendor directory is supported for both copied packages and local
path symlinks; no additional Composer installation inside the Fractal package
is needed. The `serve` command uses the same project autoloader in its HTTP
process. Keep your component roots narrow and declare them in `fractal.yaml`
before starting the workbench.

The repository root has no `composer.json`; use its `standalone/` directory.
The explicit path version supports feature checkouts without relaxing Composer
stability. Packagist installation uses the same require command after publication;
neither package was available there at the 2026-09-05 integration audit.

To work directly on this monorepo instead of installing into a consumer:

```bash
composer --working-dir=standalone install
```

## Browser workbench

Point the runtime at an existing component directory:

```bash
TYPO3_FRACTAL_COMPONENTS_ROOT=/absolute/path/to/Resources/Private/Components \
php -S 127.0.0.1:8931 \
  -t vendor/dphillips/typo3-fractal/public \
  vendor/dphillips/typo3-fractal/public/index.php
```

Open `http://127.0.0.1:8931/`. Component discovery, documentation, scenarios,
preview, and export are available. Scenario mutation is disabled by default.

For a source checkout, use `standalone/public` instead of the Composer vendor
path. The repository fixture catalog is at `Build/Fixtures/ComponentLibrary`.

Interactive `serve` previews use a separate loopback asset hostname automatically
(`localhost` and `127.0.0.1`, same port), so CSS/media requests do not receive
workbench cookies. Declared files must be public and support anonymous CORS.
For an explicit public asset host, set `preview.interactive.assetOrigin` in the
project configuration. A trusted local HTTPS reverse proxy can set
`TYPO3_FRACTAL_PUBLIC_ORIGIN` to its exact public origin before launching `serve`;
the PHP listener still binds only to loopback. See [preview security](docs/interactive-preview-security.md).

The Context inspector reads literal Fluid collection defaults and provides JSON
controls for `array`, `array<T>` and `T[]` arguments. These controls accept maps
and lists; an explicit `object` serialization keeps an object-only control.
Unresolved expressions remain visible for correction. Reading defaults never
runs template ViewHelpers. Valid JSON objects retain their shape through adapter
normalization, including nested empty objects.

## Scenario authoring

With `fractal.yaml` configured, enable writes for a trusted, version-controlled
project-relative directory:

```bash
vendor/bin/typo3-fractal serve --project-root . --mode static \
  --allow-scenario-writes --scenario-root Resources/Private/Components
```

Use the authorized `interactive` mode with the same flags for scripts and media.
The CLI requires both options, confines writes to this root and pins workbench
requests to its configured host/origin. See [CLI setup](docs/cli.md).

Direct runtime callers can use the existing environment-based entry point:

```bash
TYPO3_FRACTAL_COMPONENTS_ROOT=/absolute/path/to/Resources/Private/Components \
TYPO3_FRACTAL_SCENARIO_ROOT=/absolute/path/to/Resources/Private/Components \
TYPO3_FRACTAL_SCENARIO_WRITES=1 \
php -S 127.0.0.1:8931 \
  -t vendor/dphillips/typo3-fractal/public \
  vendor/dphillips/typo3-fractal/public/index.php
```

The writer derives `*.scenarios.json` paths from discovered templates, validates
the complete document, compares SHA-256 revisions under a lock, and replaces the
file atomically. It never grants browser writes to Fluid templates, Markdown,
slot policies, or arbitrary files.

Add `.*.scenarios.json.lock` to the consuming repository's `.gitignore`. These
persistent lock files coordinate concurrent saves and must not be deleted while
writers may be active; only `*.scenarios.json` is authored content.

See [runtime configuration](docs/standalone-runtime.md),
[scenario contracts](docs/scenarios.md), and [security](docs/security.md).

## Static export

After Composer installation, run:

```bash
vendor/bin/typo3-fractal export \
  --components-root /absolute/path/to/Resources/Private/Components \
  --target var/typo3-fractal-export
```

Use repeatable `--component <identifier>` options for selected components or
`--request <json-file>` for preview-shaped structured contexts. Export writes
only beneath the target directory. See the
[static export guide](docs/static-export-consumer.md).

## Component format

Templates use `.fluid.html` or `.html`. Variants use `--Variant` in the filename.
Adjacent `README.md` or component Markdown supplies documentation;
`*.scenarios.json` supplies named scenarios and `*.fractal.json` supplies slot
allowlists. The exact version-1 format is documented in
[the scenario guide](docs/scenarios.md).

The Render and export buttons use the currently selected Scenario inspector draft, including
unsaved argument and nested slot edits. Export does not save the scenario file.
The Context inspector retains that draft and applies temporary server-rendered
changes to individual repeated or nested instances. Its fields show actual
invocation values, and export includes the same scoped changes. See
[instance Context editing](docs/instance-context.md) for request contracts,
stale-token handling and browser/export verification.

## Validation

From the repository root follow the [build instructions](../README.md).
The [shared authoring guide](docs/shared-authoring.md) includes a
[runnable example](examples/shared-authoring/README.md).
