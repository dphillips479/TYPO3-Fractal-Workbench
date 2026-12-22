# TYPO3 Fractal Import Maps preset

This package selects native TYPO3 rendering so later preview policy can admit
explicit public import-map registrations. It does not copy backend-module
imports, execute modules in static mode, or grant backend-origin privileges.

## Local Composer installation

From your TYPO3 development project, adjust the absolute checkout paths in the following commands.

```bash
composer config repositories.typo3-fractal-core '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/standalone","options":{"symlink":false,"versions":{"dphillips/typo3-fractal":"1.2.0"}}}'
composer config repositories.typo3-fractal-typo3-core '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/typo3","options":{"symlink":false,"versions":{"dphillips/typo3-fractal-typo3":"1.2.0"}}}'
composer config repositories.typo3-fractal-integrations '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/integrations/import-maps","options":{"symlink":false,"versions":{"dphillips/typo3-fractal-preset-import-maps":"1.2.0"}}}'
composer require dphillips/typo3-fractal-preset-import-maps:^1.2
vendor/bin/typo3 extension:setup
vendor/bin/typo3 extension:list
```

Confirm that `typo3_fractal_importmaps` is listed as active. Select the preset
in trusted Site settings:

```yaml
typo3Fractal.presets.enabled: 'typo3.import-maps'
typo3Fractal.presets.options: '{"typo3.import-maps":{}}'
```

To remove it, first remove the preset ID and its options from every Site, then:

```bash
composer remove dphillips/typo3-fractal-preset-import-maps
vendor/bin/typo3 extension:setup
vendor/bin/typo3 cache:flush
```

When no local Fractal package uses these repositories, remove all three:

```bash
composer config --unset repositories.typo3-fractal-integrations
composer config --unset repositories.typo3-fractal-typo3-core
composer config --unset repositories.typo3-fractal-core
```
