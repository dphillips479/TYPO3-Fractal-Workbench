# Project configuration

TYPO3 Fractal keeps the existing one-root workflow as its zero-configuration default. If no configured layer exists, pass the existing component root to `ProjectConfigurationLoader::load()` as the legacy root; the effective configuration contains one `default` library under alias `fr`, standalone rendering, static preview, and no adapters or asset manifests.

For configured projects, place a versioned `fractal.yaml` below the project root:

```yaml
schemaVersion: 1
libraries:
  site:
    alias: site
    paths:
      templates: [components]
      partials: [fluid/Partials]
      layouts: [fluid/Layouts]
    namespaces:
      ui: Vendor\Site\ViewHelpers
renderer:
  adapter: renderer.typo3
assets:
  manifests: [public/assets/manifest.json]
preview:
  mode: static
  profile: editorial
export:
  profile: source
  target: build/fractal
adapters:
  selection:
    renderer: renderer.typo3
  enabled: [site.controls]
```

For `adapter: standalone`, optional `renderer.viewHelpers` supplies explicit
URL, image/media and translation fixtures. See [Standalone ViewHelpers](standalone-viewhelpers.md)
for the complete schema, defaults and native TYPO3 boundaries.

Load layers from lowest to highest priority using stable source IDs:

```php
$configuration = (new ProjectConfigurationLoader())->load(
    $projectRoot,
    [
        'package' => 'config/fractal.base.yaml',
        'project' => 'fractal.yaml',
        'local' => 'config/fractal.local.yaml',
    ],
);
```

Mappings merge recursively; lists and scalar values replace lower-priority values. Every layer declares `schemaVersion: 1`. Missing optional files are skipped, but an existing invalid higher-priority file aborts the whole load—lower configuration is never silently used. `provenance` in the effective public array maps each JSON pointer to its winning stable source ID without exposing local file paths.

All configured roots and files are project-relative, traversal-free, confined to the real project root, and may not be symlinks. Library and manifest inputs must exist; the export target may be created later but its existing ancestor must stay inside the project. YAML is limited to one MiB, 20 levels, and 5,000 nodes. Duplicate keys, custom tags/objects, unknown fields, secret-bearing keys, absolute paths, traversal, and invalid aliases/IDs fail closed with shared diagnostics.

Adapter selection is converted to the typed trusted-bootstrap
`AdapterSelection`. A selected named profile overlays the direct
`adapters.selection` mapping by provider kind: the profile wins only for kinds
it names, while other direct selections remain. Its `enabled` adapter IDs are
added to the directly enabled IDs. HTTP or preview request data is not a
configuration layer and cannot select adapter IDs, classes, services, roots,
commands, credentials, or capabilities.

The compiled registry is also the execution source. Its typed context, value,
and control providers feed preview normalization and inspector controls. Audit
and export providers execute only through the corresponding explicit runtime
operation; compilation, page rendering, and inspector discovery do not run
them. Provider identity and declared kind must agree with the public interface
before the runtime accepts the registry.

Asset manifests may use the strict Fractal schema or a bounded raw Vite
manifest. See [Asset manifests](assets.md) for accepted fields, limits, and the
manifest-directory base rule.

Schema compatibility is additive within version 1. A future breaking shape requires a new `schemaVersion` and migration notes; unsupported versions are rejected.

A library may carry `paths.excludeTemplates` in a resolved snapshot to preserve
explicit ownership of nested library directories. These are existing, confined
subdirectories of its template roots; discovery and root inspection skip them.
Equal-root exclusions and undeclared overlaps remain invalid. TYPO3 derives this
partition for the conventional library when presets add nested libraries. It does
not change scenario write permissions.
