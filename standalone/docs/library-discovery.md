# Safe component-library discovery

The legacy Standalone one-root path remains available without a configuration
file. Beyond that default, TYPO3 Fractal discovers named libraries only from an
explicit `fractal.yaml` layer, data-only Composer JSON metadata, or an adapter
bundle selected by trusted configuration. Discovery never includes a project PHP file, evaluates a
`composer.json` bootstrap value, runs Composer scripts, or guesses adapter
classes from the filesystem.

Composer packages may publish the same library mapping used by `fractal.yaml`
under `extra.typo3-fractal.libraries`. Paths are relative to the package and
must remain within the current project. Every resulting immutable descriptor
reports one of `explicit.configuration`, `composer.metadata`, or
`selected.adapter` as its source. Conflicting IDs, Fluid aliases, namespaces,
or overlapping roots fail before rendering.

Before parsing component templates, Fractal performs a bounded root inspection.
It recognizes repository roots, projects containing several TYPO3 packages,
unusually high template counts, low conventional-component density, and
narrower `Components` directories. A suspicious root stops full analysis and
reports a bounded project-relative sample plus likely component roots. The
interactive initializer displays those roots as unselected suggestions.

Legitimate large libraries can tune inspection per library:

```yaml
schemaVersion: 1
libraries:
  design-system:
    alias: ds
    paths:
      templates: [packages/design-system/Resources/Private/Components]
    discovery:
      maximumTemplateFiles: 2500
      sampleSize: 20
      minimumComponentDensity: 0.1
      broadRootConfirmed: true
```

`broadRootConfirmed` acknowledges only the reported scope. Canonical path and
project/package confinement remain enforced and cannot be disabled.
