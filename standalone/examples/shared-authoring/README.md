# One component source, two runtimes

This runnable example separates a CMS-free authoring workspace from the installable
site package in `site/`. The entire `site/` directory is the transfer unit: Fluid
components, partials, layouts, XLIFF files, public assets, scenarios and `fractal.yaml`.
There is one translation catalogue, read by Standalone and TYPO3. No generated
translation map or alternate CMS template is maintained.

## Author without TYPO3

From this directory in the TYPO3 Fractal source checkout:

```bash
composer install
vendor/bin/typo3-fractal validate --project-root site
vendor/bin/typo3-fractal serve --project-root site --mode static --bind 127.0.0.1:8080
```

Open `http://127.0.0.1:8080/` and select **Atom / Presentation** or
**Molecule / Media Card**, then its **default** scenario. Both are ordinary shared
Fluid components. The media card nests the presentation component; that component
uses `Layouts/Card.html` and `Partials/Badge.html`. The literal `<script>` in the
scenario title intentionally verifies escaping. It is displayed as text.

Enable local scenario editing explicitly when required:

```bash
vendor/bin/typo3-fractal serve --project-root site --mode static \
  --bind 127.0.0.1:8080 --allow-scenario-writes \
  --scenario-root Resources/Private/Components
```

The workspace Composer project requires only the neutral Standalone package. It
does not require or bootstrap TYPO3. The path repository points at this checkout's
`standalone/` package; for an independently distributed workspace, replace that
repository with your normal package source. See the [installation guide](../../README.md).

`site/fractal.yaml` declares the Standalone library. Shared preview data lives in
`site/Configuration/Fractal/preview.json`; its `viewHelpers.translationFiles` entries
point at the actual source XLIFF files. CSS and the SVG are declared once in
`site/Configuration/Fractal/assets.json` so both runtimes, preview serving and
static export can resolve their real bytes. The date reference is fixed to
make authored scenarios repeatable.

## Use the same source in TYPO3 13 or 14

Copy or install **the unchanged `site/` directory** as a local site-package
extension in an existing TYPO3 project with TYPO3 Fractal installed:

```bash
# Example destination in the consuming TYPO3 project:
# packages/fractal_shared_authoring/
composer config repositories.shared-authoring '{"type":"path","url":"packages/fractal_shared_authoring","options":{"versions":{"dphillips/fractal-shared-authoring-example":"1.2.0"}}}'
composer require dphillips/fractal-shared-authoring-example:1.2.0
vendor/bin/typo3 extension:setup
vendor/bin/typo3 cache:flush
```

The package registers the same `demo` Fluid component collection on both majors:
TYPO3 13 uses guarded `ext_localconf.php`; TYPO3 14 uses
`Configuration/Fluid/Namespaces.php`. The public class-based collection preserves
its template, partial and layout roots. TYPO3 14's declarative component collection
configuration currently exposes template roots only, so this example deliberately
uses the supported class-based collection API.

Ordinary TYPO3 Fluid can now render:

```html
<demo:atom.presentation title="{title}" options="{options}" />
<demo:molecule.mediaCard title="{title}" options="{options}" image="{image}" />
```

For production, `image` and `options.previewImage` are actual TYPO3 `File` or
`FileReference` objects supplied by your data processor or application. The shared
component source is unchanged. `f:image.srcset` needs TYPO3 14.2+ or TYPO3 Fractal's
native compatibility implementation on 13; it uses the actual TYPO3 image service.

For Fractal's synthetic preview scenarios, `{"__fractalFile":"hero"}` selects
only a server-declared fixture. Standalone resolves it to public preview metadata;
the native Fractal renderer materializes an actual FAL file immediately before
rendering. Scenario files, request models and instance inventories retain the
portable marker. No PHP class name or filesystem path is accepted from the marker.

For the Living Style Guide, select the component root once in TYPO3's Extension
configuration or the current Site settings:

```yaml
typo3Fractal:
  componentRoot: 'EXT:fractal_shared_authoring/Resources/Private/Components'
```

The native renderer reuses the registered `demo` alias, partial/layout roots and
same-extension `Configuration/Fractal/preview.json` and `assets.json`. You do not
copy the file/label maps into Site settings, and TYPO3 does not read Standalone's
`fractal.yaml`. Explicit trusted Site/Extension settings can override shared
preview data. Normal TYPO3 Fluid reads the installed extension's XLIFF catalogues.
The portable configuration snapshot keeps paths relative to that extension root.

Public media URLs belong to each runtime. TYPO3 can produce `_assets` or processed
file URLs; Standalone uses `/shared-assets/`. Equal presentation means the same
image bytes, dimensions, alternatives and srcset descriptors, rather than identical
CMS-generated URL text. CMS-owned routes, live content queries and custom TypoScript
processing still require their native project integration.
