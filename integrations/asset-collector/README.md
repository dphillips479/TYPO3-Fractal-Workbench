# TYPO3 Fractal AssetCollector preset

This preset opts into the public native renderer boundary. It does not scrape
rendered HTML or execute build tools; the renderer converts only TYPO3 Core
AssetCollector output registered during the isolated render.

## Local Composer installation

From your TYPO3 development project, adjust the absolute checkout paths in the following commands.

```bash
composer config repositories.typo3-fractal-core '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/standalone","options":{"symlink":false,"versions":{"dphillips/typo3-fractal":"1.2.0"}}}'
composer config repositories.typo3-fractal-typo3-core '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/typo3","options":{"symlink":false,"versions":{"dphillips/typo3-fractal-typo3":"1.2.0"}}}'
composer config repositories.typo3-fractal-integrations '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/integrations/asset-collector","options":{"symlink":false,"versions":{"dphillips/typo3-fractal-preset-asset-collector":"1.2.0"}}}'
composer require dphillips/typo3-fractal-preset-asset-collector:^1.2
vendor/bin/typo3 extension:setup
vendor/bin/typo3 extension:list
```

Confirm that `typo3_fractal_assets` is listed as active. Select the preset in
trusted Site settings:

```yaml
typo3Fractal.presets.enabled: 'typo3.asset-collector'
typo3Fractal.presets.options: '{"typo3.asset-collector":{}}'
```

To remove it, first remove the preset ID and its options from every Site, then:

```bash
composer remove dphillips/typo3-fractal-preset-asset-collector
vendor/bin/typo3 extension:setup
vendor/bin/typo3 cache:flush
```

When no local Fractal package uses these repositories, remove all three:

```bash
composer config --unset repositories.typo3-fractal-integrations
composer config --unset repositories.typo3-fractal-typo3-core
composer config --unset repositories.typo3-fractal-core
```
