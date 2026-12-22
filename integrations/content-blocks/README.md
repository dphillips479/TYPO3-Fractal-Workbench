# TYPO3 Fractal Content Blocks preset

This optional package works with TYPO3 13.4 and 14 and only uses Fractal's
public preset/value-provider contracts. Its Content Area value is synthetic,
empty, request-cached, and non-persistable. It does not inspect or mutate TCA,
SQL, `tt_content`, or Content Blocks generated state.

The provider offers this array only to untyped, `mixed`, or array-shaped
arguments with a Content Area semantic name. Native class arguments require a
project provider carrying an actual, explicitly approved object; this package
does not fabricate TYPO3 or Content Blocks runtime objects.
The only accepted values are the declared empty synthetic Content Area and an
empty array for a component's legitimate no-content state.

## Local Composer installation

From your TYPO3 development project, adjust the absolute checkout paths in the following commands.

```bash
composer config repositories.typo3-fractal-core '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/standalone","options":{"symlink":false,"versions":{"dphillips/typo3-fractal":"1.2.0"}}}'
composer config repositories.typo3-fractal-typo3-core '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/typo3","options":{"symlink":false,"versions":{"dphillips/typo3-fractal-typo3":"1.2.0"}}}'
composer config repositories.typo3-fractal-integrations '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/integrations/content-blocks","options":{"symlink":false,"versions":{"dphillips/typo3-fractal-preset-content-blocks":"1.2.0"}}}'
composer require dphillips/typo3-fractal-preset-content-blocks:^1.2
vendor/bin/typo3 extension:setup
vendor/bin/typo3 extension:list
```

Confirm that `typo3_fractal_contentblocks` is listed as active. Select the
preset with an existing Content Blocks template path relative to the component
root:

```yaml
typo3Fractal.presets.enabled: 'typo3.content-blocks'
typo3Fractal.presets.options: '{"typo3.content-blocks":{"templatePaths":["content-blocks"]}}'
```

To remove it, first remove the preset ID and its options from every Site, then:

```bash
composer remove dphillips/typo3-fractal-preset-content-blocks
vendor/bin/typo3 extension:setup
vendor/bin/typo3 cache:flush
```

When no local Fractal package uses these repositories, remove all three:

```bash
composer config --unset repositories.typo3-fractal-integrations
composer config --unset repositories.typo3-fractal-typo3-core
composer config --unset repositories.typo3-fractal-core
```
