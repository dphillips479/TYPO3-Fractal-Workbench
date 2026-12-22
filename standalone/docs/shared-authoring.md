# Shared Fluid authoring and the TYPO3 Living Style Guide

Fractal does not require a particular site package or component extension. Keep
component templates, partials, layouts, scenarios, XLIFF and public assets in the
extension that owns them. Develop those files in a separate Composer workspace
that requires only `dphillips/typo3-fractal`. Installing the owning extension's
CMS dependencies is not required for portable presentation rendering.

The [runnable shared example](../examples/shared-authoring/README.md) is the
maintained transfer example for TYPO3 13 and 14. Its component source is used
unchanged in both runtimes, including nested calls, slots, layouts, translations
and media. It has no dependency on a master template.

## Initial setup

Point `init` at the extension's component directory, review the generated plan,
then write it:

```sh
vendor/bin/typo3-fractal init --project-root site \
  --components-root Resources/Private/Components --dry-run
vendor/bin/typo3-fractal init --project-root site \
  --components-root Resources/Private/Components --write
vendor/bin/typo3-fractal serve --project-root site --mode static --watch
```

For literal declarative TYPO3 collections, `init` reuses the selected collection's
alias, template priorities, same-extension roots and helper namespaces. It reads
bounded metadata as data; it does not execute extension PHP. Dynamic PHP,
class-based registration or ambiguous collections require explicit `fractal.yaml`
configuration. Existing configuration is never overwritten. A configured helper
namespace makes its contract discoverable; its PHP implementation or a documented
portable bridge must still exist when that helper executes. Custom helpers that
use TYPO3 services need a native integration or a portable implementation.

## Shared preview data

Declare synthetic preview fixtures once in the owning extension's
`Configuration/Fractal/preview.json`:

```json
{
  "schemaVersion": 1,
  "viewHelpers": {
    "locale": "de",
    "resources": {"site_package": "/assets/site/"},
    "files": {
      "hero": {
        "url": "/assets/site/hero.svg",
        "resourceIdentifier": "EXT:site_package/Resources/Public/hero.svg",
        "width": 640,
        "height": 400
      }
    },
    "translationFiles": [{
      "path": "Resources/Private/Language/locallang.xlf",
      "reference": "LLL:EXT:site_package/Resources/Private/Language/locallang.xlf",
      "language": "default"
    }]
  }
}
```

A scenario uses `{"__fractalFile":"hero"}` for a file argument, including nested
objects. Standalone uses the declared preview URL and metadata. Native Fractal
resolves the trusted public `resourceIdentifier` through TYPO3's real image service
immediately before rendering. JSON, the inspector and instance inventories retain
the portable marker. Unknown fixtures, extra marker fields and paths are rejected.
In production the application supplies its ordinary real FAL objects.

Only known FAL argument types and `TypolinkParameter` have portable argument
projections. A typed link remains a safe typolink string in scenarios and becomes
the real Core value in native rendering. Other application types remain strict.
Do not put PHP objects, service identifiers or private files into scenario JSON.

The built-in public-resource marker produces a real Core `File`, suitable for
`File`, `FileInterface` and general object arguments. It does not manufacture a
`FileReference` database record or an Extbase model. Standalone can author those
strictly typed declarations as portable fixture data; native rendering requires
a project binding to the genuine approved reference or wrapper. The optional
native argument factory supports that binding without changing the component's
declared type. Its input can be ordinary approved public file metadata that both
runtimes understand. Unknown reference IDs or arbitrary requested classes must
not become native objects. For new presentation components intended to accept
both files and references, the common `FileInterface` contract is appropriate.


`Configuration/Fractal/assets.json` is an optional conventional asset manifest.
It serves/copies the declared files; resource URL mappings alone do not serve
bytes. Both convention files are lower priority than explicit trusted
configuration. `--watch` includes shared data, selected manifests and XLIFF files.
XLIFF labels are resolved from the same source catalogues, not maintained twice.
See [helper contracts and limits](standalone-viewhelpers.md).

## TYPO3 setup

Install Fractal and the unchanged owning extension. Select its component root
once through Extension configuration or Site settings:

```yaml
typo3Fractal:
  componentRoot: 'EXT:site_package/Resources/Private/Components'
```

For a selected registered collection, native Fractal reuses its alias and declared
roots. Same-extension shared preview data and assets resolve relative to the
installed extension. TYPO3 does not load Standalone `fractal.yaml`. Extension/Site
settings retain their precedence. Interactive assets remain disabled until the
normal provider/origin/profile permissions are explicitly configured.

A portable configuration snapshot preserves those extension-relative paths and
resolved preview labels. Transfer the extension's files alongside the snapshot;
it is configuration, not a copy of the source tree or a database export.
Class collections with custom variable injection or nonstandard template-name
resolution may need a library adapter; root metadata alone cannot reproduce their
application behavior. Cross-extension roots need explicit trusted adapters or
presets rather than widening a single extension's filesystem boundary.

## Optional asset integrations

The portable Praetorius Vite bridge supports `vite:asset` and `vite:asset.vite`
when that official namespace is configured or declared locally. Configure a real
built manifest with exact source keys/`src` values matching the template's `entry`.
There is no basename guessing across packages. Helpers select declared entries;
the provider recomputes static imports, styles and lazy resources for that set.
Common assets stay available. Unknown/ambiguous entries fail with a configuration
error. No helper call preserves the existing all-entry behavior.

When Vite retains Composer's lexical source paths, declare package identities
once, for example:

```yaml
assets:
  manifests: [public/_assets/vite/.vite/manifest.json]
  entryPrefixes:
    'EXT:site_package/': 'vendor/example/site-package/'
```

This binds exact manifest sources to the same `EXT:` input spelling used by the
native helper. It never opens the `vendor/` input path or guesses by basename.
Keep the lexical prefix in the built manifest, even when Composer installed a
symlink. The same mapping is available in trusted TYPO3 `assets.entryPrefixes`
settings and portable snapshots. For a CMS-free build, configure Vite in the
owning extension or a dedicated authoring workspace; a project's Vite plugin may
otherwise depend on its Composer installation metadata.

The bridge uses the preview strategy's script policy, ordering and CSP. Native-only
manifest overrides, custom tag attributes and CSS/CSP overrides require an asset
provider; they are rejected rather than silently ignored. Vite development servers
and builds remain project tooling. The renderer neither builds nor fetches assets.
See the [official Vite helper contract](https://docs.typo3.org/p/praetorius/vite-asset-collector/main/en-us/Reference/ViewHelpers/Asset.html).

The portable Content Blocks `cb:assetPath` bridge resolves an explicit `name`,
`data._name` or `settings._content_block_name` through a server-declared mapping:

```json
{"contentBlockAssets":{"example/card":"EXT:site_package/Resources/Public/ContentBlocks/card"}}
```

Put that mapping under shared `viewHelpers`. It supplies only an exact public
resource identifier. It does not discover Content Blocks or create a record
context. The [official helper contract](https://docs.typo3.org/p/friendsoftypo3/content-blocks/main/en-us/Templating/ViewHelpers/AssetPath/Index.html)
explains the native context requirement.

## CMS-owned behavior

CMS routing, TypoScript/RTE processing, record queries, `f:render.contentArea`,
Content Blocks record contexts and third-party image processing still need their
real native services. JSON record arrays are not a TYPO3 ContentArea. Preview
fixtures do not establish parity for those services. Keep presentation inputs
portable and test application integration inside TYPO3 with real values. Media
URLs may differ while source bytes, dimensions and alternatives agree. Arbitrary
CMS helper support and byte-identical CMS-generated URLs are not implied.

TYPO3 projects can bind additional genuine native values with the optional
`NativePreviewArgumentResolverFactoryInterface` service described in the
[extension adapter manual](https://github.com/dphillips479/TYPO3-Fractal-Workbench/blob/main/typo3/Documentation/Adapters/Index.rst).
Its request-local resolver materializes approved values after inventory capture
and reverses only its own objects before nested inspection. This supplies a
project integration point while keeping scenario JSON portable. It does not
relax unknown application class types or supply a synthetic CMS record renderer.
