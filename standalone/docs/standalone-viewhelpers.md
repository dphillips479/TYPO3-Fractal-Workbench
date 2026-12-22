# TYPO3 ViewHelpers in Standalone

Standalone provides original MIT implementations of these helpers under the usual
`f:` namespace. No CMS bootstrap, database, frontend request, Extbase controller or
GPL package is required. Existing explicit `xmlns:f="http://typo3.org/ns/TYPO3/CMS/Fluid/ViewHelpers"`
and `{namespace f=TYPO3\CMS\Fluid\ViewHelpers}` declarations work too.
The native TYPO3 renderer continues using TYPO3's implementations.

| Helpers | Standalone behavior |
| --- | --- |
| `f:format.bytes`, `f:format.currency`, `f:format.padding` | Local numeric and string formatting. |
| `f:format.crop` | UTF-8 text/HTML cropping, word boundaries, balanced retained tags and negative limits. |
| `f:format.date` | Date objects, Unix timestamps (including zero), strings and relative bases; PHP formats and optional ICU patterns. |
| `f:format.htmlentities`, `f:format.htmlentitiesDecode` | Entity encoding/decoding, including inline syntax. |
| `f:format.html` | Allowlisted rich-text HTML preview with safe link resolution. |
| `f:image`, `f:uri.image`, `f:image.srcset` | Public image URLs and explicit file/processed-variant fixtures. |
| `f:media` | Image, native HTML audio and video fixtures. |
| `f:link.action`, `f:uri.action` | Explicit action destinations with encoded arguments. |
| `f:link.page`, `f:uri.page` | Explicit page/type/language destinations. |
| `f:link.typolink`, `f:uri.typolink` | Typolink parameters and supported `t3://` destinations. |
| `f:link.external`, `f:uri.external`, `f:link.email` | External links and mailto URLs. |
| `f:link.file`, `f:uri.resource` | Public file fixtures and extension public-resource bases. |
| `f:translate` | Explicit locale/label maps, defaults, child fallback and sprintf arguments. |

These are preview implementations, with deliberate limits described below.
The backend's broad `typo3ViewHelpers` capability remains false: supporting this
list does not imply that arbitrary CMS ViewHelpers or services are available.

## Configure once for serve and export

Prefer the shared `Configuration/Fractal/preview.json` convention when the same
fixtures should travel into TYPO3; see [shared authoring](shared-authoring.md).
You can also add `renderer.viewHelpers` to your existing `fractal.yaml`. The ordinary
configuration layers and provenance apply. Both the unified `serve` command and
configured HTTP/CLI export receive the same resolved data. Format helpers and
public external URLs work without additional settings.

```yaml
schemaVersion: 1
libraries:
  default:
    alias: fr
    paths:
      templates: [Resources/Private/Components]
renderer:
  adapter: standalone
  viewHelpers:
    baseUri: https://preview.example.test/
    pageId: 1
    pages:
      1: /welcome
      '1@de': /de/willkommen
      '1,123': /welcome.json
    actions:
      Blog.Pi1.Post.show: /blog/post
    resources:
      site_package: /assets/site/
    files:
      7:
        url: /assets/photo.jpg
        width: 640
        height: 400
        alternative: Example photograph
        variants:
          320w:
            url: /assets/photo-320.jpg
            width: 320
            height: 200
          'desktop:320w.webp':
            url: /assets/photo-desktop-320.webp
            width: 320
            height: 180
      'reference:9': /assets/reference.jpg
      clip:
        url: /assets/clip.mp4
        mimeType: video/mp4
    locale: de
    timeZone: Europe/Berlin
    translations:
      default:
        'SitePackage:button.save': Save
        'LLL:EXT:site_package/Resources/Private/Language/locallang.xlf:welcome': 'Hello %s'
      de:
        'SitePackage:button.save': Speichern
        'LLL:EXT:site_package/Resources/Private/Language/locallang.xlf:welcome': 'Hallo %s'
```

The URL maps do not serve or copy files by themselves. Register local files through
the existing [asset manifests/providers](assets.md) for preview serving and portable
exports, or use public URLs supplied by your own development server. Translation
maps contain only synthetic preview labels.

```html
<f:link.page pageUid="1" language="de">Welcome</f:link.page>
<f:link.action extensionName="Blog" pluginName="Pi1" controller="Post"
    action="show" arguments="{post: 42}">Read post</f:link.action>
<f:image image="7" width="320" />
<source srcset="{f:image.srcset(image: 7, srcset: '320w, 640w')}" />
<f:media file="clip" />
<f:translate key="button.save" extensionName="SitePackage" />
```

Fixture URLs do not create routes, expose filesystem paths, serve assets or copy
files by themselves. Supply real public URLs through the existing preview asset
provider/manifest mechanism; declare local assets there for portable exports.
See [assets](assets.md). Existing resource portability
checks still identify unresolved/external resources in an export.

For trusted PHP integrations, inject a `StandaloneViewHelperContext` into
`ComponentPreviewFactory::forLibrary()` / `forComponentsRoot()` via the optional
`viewHelperContext` parameter. `StandaloneFluidRenderer` accepts it directly and
its `forComponentsRoot()` convenience method also accepts that named parameter.
Context is local to a render; it is not global state or client-selectable code.

## Destination and resource rules

Page keys are `pageUid`, optionally followed by `,pageType` and then `@language`.
Without `pageUid`, configure `pageId`. Missing keys fail with the exact required
fixture key. `additionalParams` and `section` are encoded explicitly.

Action keys join the nonempty `extensionName.pluginName.controller.action`
arguments. For nondefault routing selectors, append `;pageUid=...`, `;pageType=...`,
`;language=...`, `;format=...`, in that order. Without controller/extension/plugin,
the key can simply be `show`. Arguments use an Extbase-style query namespace when
both extension and plugin are supplied. No route enhancer or cHash is generated.

Typolinks accept page IDs, public URLs, email addresses and `t3://page`,
`t3://file`, `t3://email`, `t3://url`. Parameter target, class, quoted title and
query fields are supported. Unknown handlers fail. Request-query inheritance,
`noCache` and access-restricted-page checks require TYPO3 and fail explicitly.
No destination is checked against the live TYPO3 database or permissions.

`f:uri.resource(path: 'icons/logo.svg', extensionName: 'SitePackage')` and
`EXT:site_package/Resources/Public/icons/logo.svg` resolve through `resources`.
Only public extension paths are allowed; traversal is rejected. With exactly one
configured extension, `extensionName` may be omitted. Mapped resource URLs own
any desired cache version; Standalone does not calculate CMS cache-busting data.
Only safe public URL schemes are accepted. Images/media require relative or
HTTP(S) URLs, and no URL is fetched by the renderer.

## Image and media fixtures

`image`, `file`, and numeric `src` values can name an entry in `files`.
Scenario values may instead be data-only mappings with `url`, `width`, `height`,
`alternative`, `title`, `mimeType` and `variants`. Specifically typed native references/models need a trusted project binding;
the built-in EXT marker binds Core `File`. Real FAL objects require native
TYPO3 rendering. `treatIdAsReference` selects a `reference:ID` fixture.

Standalone does not resize, crop or transcode images. Supply prepared files:
variant keys are `320w`, `200h`, `320x200`, or `original`, optionally prefixed by
`cropVariant:` and suffixed by `.fileExtension`. Missing processing variants fail
with the required key. Variant metadata replaces original dimensions. Numeric
`width`/`height` select those variants; TYPO3's `c`/`m` size modifiers, arbitrary
crop arrays and min/max processing arguments require TYPO3.

`f:image.srcset` accepts width descriptors (`320w, 640w`) or density descriptors
(`1x, 2x` with `referenceWidth="320"`), and selects the corresponding prepared
width variants. It emits the srcset string, not an image tag. Descriptor types
cannot be mixed. URLs in srcset must encode commas and whitespace. This helper
is also provided with Fluid 4.3 although the CMS helper was introduced in TYPO3
14.2. See the official [srcset argument reference](https://docs.typo3.org/other/typo3/view-helper-reference/main/en-us/Global/Image/Srcset.html).

Native audio/video supports `controls`, `autoplay`, `loop`, `muted`, `playsinline`,
`preload` and `poster` in `additionalConfig`. Online-media providers and custom
TYPO3 media renderers require TYPO3. Standard tag/additional/data/aria attributes
retain Fluid's usual escaping; template authors remain responsible for attributes
they deliberately add, as with other Fluid tag helpers.

## Formatting, rich text and translation boundaries

Date defaults are `Y-m-d` and UTC for parsed input; DateTime object zones survive
unless overridden. Configure `timeZone` or pass `timezone`. ICU `pattern`/`locale`
needs PHP `ext-intl`. Legacy `%` strftime formats use portable ICU formatting when `ext-intl` is available.
Padding uses Unicode character lengths, matching TYPO3. Numeric precision is bounded to 0–100 places;
cropping/padding/rich text are bounded to one MiB.

`format.html` sanitizes common rich-text tags and resolves mapped `t3://` links.
It does not execute `parseFunc_RTE`, add TypoScript paragraph/classes, transform
content records or run custom `parseFuncTSPath`/data/current/table processing.
Those custom options fail explicitly. `format.crop` escapes variable children like the native TYPO3 helper; literal
trusted markup is retained when HTML-aware cropping is selected.
`format.htmlentitiesDecode` deliberately decodes markup and is not a sanitizer. Use `format.html` when rich text needs the preview sanitizer.
See the CMS [format.html contract](https://docs.typo3.org/other/typo3/view-helper-reference/13.4/en-us/Global/Format/Html.html).

Translations use `locale`, overridden by `languageKey`, and fall back to `default`.
`id` takes precedence over `key`. Short keys with `extensionName` use
`ExtensionName:key`; full `LLL:` references are exact map keys. Missing entries
use the supplied `default` or children. Labels are escaped by default and support
`arguments` placeholders. Explicit `translationFiles` reuse the same project-confined XLIFF sources;
manual `translations` maps remain available as overrides. Native XLIFF discovery/overrides and request
language selection require TYPO3. See the official [translation arguments](https://docs.typo3.org/other/typo3/view-helper-reference/13.4/en-us/Global/Translate.html).

## PHP integration

Custom integrations may inject the same immutable context explicitly:

```php
use Typo3Fractal\Renderer\StandaloneFluidRenderer;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;

$renderer = StandaloneFluidRenderer::forComponentsRoot(
    $componentsRoot,
    viewHelperContext: new StandaloneViewHelperContext($configuration->viewHelpers),
);
$html = $renderer->renderByIdentifier('atom.button');
```

`ComponentPreviewFactory::forLibrary()` and `forComponentsRoot()` accept the same
optional `viewHelperContext`. Rendering contexts are request-local; maps never
modify TYPO3 globals. The broad `typo3ViewHelpers` capability remains false in
Standalone because the complete CMS contract is unavailable. The precise supported
names are published in `StandaloneViewHelperResolver::SUPPORTED`.

## Shared XLIFF catalogues

Declare catalogues relative to the authoring project root, rather than copying
labels into YAML:

```yaml
renderer:
  adapter: standalone
  viewHelpers:
    locale: de
    dateFormat: d.m.Y
    translationFiles:
      - path: Resources/Private/Language/locallang.xlf
        reference: LLL:EXT:my_site/Resources/Private/Language/locallang.xlf
        extensionName: MySite
        language: default
      - path: Resources/Private/Language/de.locallang.xlf
        reference: LLL:EXT:my_site/Resources/Private/Language/locallang.xlf
        extensionName: MySite
        language: de
```

The loader never executes PHP or discovers unrelated files. Catalogues are bounded,
confined and watched. DTDs/entities and symlinks fail closed. Source and translated
files require matching language headers and approved translations; preserve
significant whitespace with `xml:space="preserve"`. Inline placeholders and plural
multi-segment units need native translation and fail explicitly. Plain positional
`sprintf` labels in XLIFF 1.2 transfer to Core13/14. Domain and named ICU arguments
are Core14 features and require that target. Locale regional fallbacks and manual
map overrides are deterministic. Snapshots include resolved public labels, not
local catalogue paths. `referenceTime` can explicitly freeze empty/relative date
inputs in synthetic scenarios; it does not change TYPO3's current Context.
