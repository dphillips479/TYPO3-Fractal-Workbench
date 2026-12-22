# TYPO3 Fractal Component Collections preset

Select `typo3.component-collections` and provide `templatePaths`. The preset
uses only the public preset contract and TYPO3 DI tag. It never discovers
packages or paths implicitly and is removable after its selection is removed.

## Local Composer installation

From your TYPO3 development project, adjust the absolute checkout paths in the following commands.

```bash
composer config repositories.typo3-fractal-core '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/standalone","options":{"symlink":false,"versions":{"dphillips/typo3-fractal":"1.2.0"}}}'
composer config repositories.typo3-fractal-typo3-core '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/typo3","options":{"symlink":false,"versions":{"dphillips/typo3-fractal-typo3":"1.2.0"}}}'
composer config repositories.typo3-fractal-integrations '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/integrations/component-collections","options":{"symlink":false,"versions":{"dphillips/typo3-fractal-preset-component-collections":"1.2.0"}}}'
composer require dphillips/typo3-fractal-preset-component-collections:^1.2
vendor/bin/typo3 extension:setup
vendor/bin/typo3 extension:list
```

Confirm that `typo3_fractal_components` is listed as active. Select the preset
with an existing path relative to the configured component root:

```yaml
typo3Fractal.presets.enabled: 'typo3.component-collections'
typo3Fractal.presets.options: '{"typo3.component-collections":{"templatePaths":["components"]}}'
```

To remove it, first remove the preset ID and its options from every Site, then:

```bash
composer remove dphillips/typo3-fractal-preset-component-collections
vendor/bin/typo3 extension:setup
vendor/bin/typo3 cache:flush
```

When no local Fractal package uses these repositories, remove all three:

```bash
composer config --unset repositories.typo3-fractal-integrations
composer config --unset repositories.typo3-fractal-typo3-core
composer config --unset repositories.typo3-fractal-core
```
