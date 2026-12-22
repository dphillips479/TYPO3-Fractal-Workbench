# Neutral adapter API v1 example

This example composes one project facade from an asset provider and a value provider. The same immutable providers are registered by the standalone factory and can be tagged as private TYPO3 services.

The providers deliberately return no assets or values. Replace only those neutral methods with project policy; keep stable IDs, explicit capabilities, deterministic results, and redacted failures.

- Merge composer-extra.example.json into the package Composer manifest for standalone discovery.
- Import typo3-services.example.yaml from a TYPO3 package Configuration/Services.yaml.
- Copy the shape in doctor-manifest.example.json to expose compatibility and doctor checks.
- Use ExampleAdapterTest.php as the focused PHPUnit contract test.

The executable scaffold API can generate equivalent project, asset, or value starting points:

    typo3-fractal make-adapter --kind asset --namespace 'Vendor\Package\Fractal' --adapter-id vendor.assets --package vendor/package --output build/new-adapter

Dry-run is the default. Add --write only after reviewing every proposed file.
