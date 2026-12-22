# TYPO3 Fractal synthetic FAL fixtures

The fixture provider returns immutable metadata pointing at a package-local
`EXT:` resource. It deliberately does not implement or fake a TYPO3 FAL
interface, does not query `sys_file` or `sys_file_reference`, and never creates,
changes, processes, or deletes a managed file.

The provider offers its metadata array only to untyped, `mixed`, or array-shaped
arguments whose names identify image, media, or file data. Native class arguments
such as TYPO3 `FileReference` require a project provider that supplies an actual,
explicitly approved object; this synthetic package does not fabricate one.
The only accepted values are the declared synthetic metadata and an empty array
for a component's legitimate no-media state.

## Local Composer installation

From your TYPO3 development project, adjust the absolute checkout paths in the following commands.

```bash
composer config repositories.typo3-fractal-core '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/standalone","options":{"symlink":false,"versions":{"dphillips/typo3-fractal":"1.2.0"}}}'
composer config repositories.typo3-fractal-typo3-core '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/typo3","options":{"symlink":false,"versions":{"dphillips/typo3-fractal-typo3":"1.2.0"}}}'
composer config repositories.typo3-fractal-integrations '{"type":"path","url":"/absolute/path/to/TYPO3-Fractal-Workbench/integrations/fal-fixtures","options":{"symlink":false,"versions":{"dphillips/typo3-fractal-preset-fal-fixtures":"1.2.0"}}}'
composer require dphillips/typo3-fractal-preset-fal-fixtures:^1.2
vendor/bin/typo3 extension:setup
vendor/bin/typo3 extension:list
```

Confirm that `typo3_fractal_fal` is listed as active. Select the preset in
trusted Site settings:

```yaml
typo3Fractal.presets.enabled: 'typo3.fal-fixtures'
typo3Fractal.presets.options: '{"typo3.fal-fixtures":{}}'
```

To remove it, first remove the preset ID and its options from every Site, then:

```bash
composer remove dphillips/typo3-fractal-preset-fal-fixtures
vendor/bin/typo3 extension:setup
vendor/bin/typo3 cache:flush
```

When no local Fractal package uses these repositories, remove all three:

```bash
composer config --unset repositories.typo3-fractal-integrations
composer config --unset repositories.typo3-fractal-typo3-core
composer config --unset repositories.typo3-fractal-core
```
