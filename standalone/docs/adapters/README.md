# Adapter SDK

Adapter API v1 has three ergonomic entry points:

1. ordinary projects use one FractalProjectAdapterInterface facade and ProjectAdapterBuilder;
2. reusable standalone packages expose a zero-argument StandaloneAdapterFactoryInterface through trusted Composer extra.typo3-fractal.adapters metadata;
3. TYPO3 packages register narrow specialist providers as private services with AsTypo3FractalAdapter or the typo3_fractal.adapter tag.

The underlying descriptors, capabilities, diagnostics, providers, ordering, replacement, selection, and redacted inspection are identical. Configuration and factories register immutable objects only; they do not render, query a database, start commands, or inspect HTTP input.

## Scaffold

Construct MakeAdapterCommand from a unified CLI dispatcher or invoke its run() method with:

    typo3-fractal make-adapter \
      --kind asset \
      --namespace 'Vendor\Site\Fractal' \
      --adapter-id vendor.site-assets \
      --package vendor/site \
      --output build/site-assets-adapter

The default is a deterministic dry-run containing every relative path, exact content, and SHA-256 digest. Add --write to atomically promote one new directory. Existing targets are never overwritten. --typo3 adds a private service-tag snippet for asset/value providers; a project facade is a standalone composition helper and cannot be tagged as a specialist provider.

Generated output includes:

- the project facade or specialist provider;
- a zero-argument standalone factory;
- focused PHPUnit API-v1 contract tests;
- a Composer autoload/adapter-metadata merge fragment;
- optional TYPO3 service registration;
- a versioned typo3-fractal.adapter.json doctor manifest;
- a local README with recovery and next steps.

The executable wiring belongs to the unified CLI command surface; the SDK command class is independently testable and does not alter existing binaries.

To add a bounded integration to an existing Composer-mode TYPO3 extension,
point the command at that extension explicitly. The command reads only its
root `composer.json`, requires one confined PSR-4 mapping, derives the package
and namespace, and generates exactly the selected providers:

    typo3-fractal make-adapter \
      --target-extension packages/site_package \
      --adapter-id vendor.site \
      --providers library,asset,context,value,control,audit,export \
      --bundle

The JSON dry-run is the full diff: each entry has `create` or `replace`, the
prior digest when applicable, its exact proposed content, and the new digest.
Add `--write` only after review. If any path already exists, writing fails
unless `--confirm-overwrite` accompanies `--write`; a failed staged write
restores replaced bytes and removes only its private owned staging directory.
The optional bundle uses `AsTypo3FractalAdapterBundle`; unbundled providers use
`AsTypo3FractalAdapter`. Both assume the target extension already autoconfigures
its `Classes/` PSR-4 services and requires the TYPO3 Fractal package.

## Test kit

PHPUnit projects may use:

- AdapterDescriptorTestTrait;
- ProjectAdapterTestTrait;
- StandaloneAdapterFactoryTestTrait.
- AdapterBundleTestTrait;
- FilesystemBoundaryTestTrait;
- PresetTestTrait.

The traits verify API/schema compatibility, deterministic plans and
serialization, shared-registry compilation, stable ordering, declared TYPO3
13.4/14 compatibility, missing-dependency diagnostics, path disclosure
boundaries, and optional no-write filesystem snapshots. Keep PHPUnit in
`require-dev`.

See the neutral checked-in example under standalone/examples/adapters/.

For package architecture, trust boundaries, executable preset/provider/bundle
references, versioning, negative tests, and 1.2 migrations, continue with the
[integration-author guide](../integration-authors/README.md).
