# Documentation rendering

TYPO3 Fractal renders component-local Markdown for the standalone workbench and TYPO3 backend documentation surfaces through `league/commonmark` 2.x. The renderer is framework-neutral and uses the same service in both distributions; no browser-side Markdown parser or remote script is loaded.

## Localized documentation

Existing `<Template>.md` files remain valid and are treated as the default
English document. Localized components add a strict version-1
`<Template>.documentation.json` mapping normalized locales to Markdown
basenames, with `defaultLocale` and optional explicit `fallbacks`. For example,
`Button.en.md` and `Button.de.md` can declare `de-CH -> de -> en`.

Locale comes from the explicit review-link `language` selection, never browser
language alone. Review state and export manifests record requested/effective
locale, availability, fallback use, and qualified diagnostics. Missing
translations fall back without making component rendering fail; missing
declared files and unsafe filenames are configuration errors.

## Safety policy

The fixed baseline is:

```php
[
    'html_input' => 'strip',
    'allow_unsafe_links' => false,
    'max_nesting_level' => 100,
    'max_delimiters_per_line' => 1000,
]
```

Input must be valid UTF-8 and at most 1 MiB. Raw HTML is stripped while its ordinary text content remains readable. The core CommonMark extension, table extension, and external-link attribute extension are the only enabled extensions. Output contains structural HTML only; the renderer adds no script, inline event handler, inline style, remote runtime, or CSP exception.

Links allow relative/anchor targets and explicit `http`, `https`, or `mailto` schemes. Images allow relative targets, `http`, `https`, and CommonMark's bounded `data:image/png`, `gif`, `jpeg`, or `webp` forms. Scheme checks decode entities and percent-encoded ASCII controls before applying the allowlist. `javascript`, `vbscript`, `file`, non-image `data`, SVG data images, unknown schemes, and whitespace/control-obfuscated variants render without an executable `href`/`src`.

External HTTP(S) links receive `rel="noopener noreferrer"` without opening a new window. URL policy does not fetch or validate a remote resource; normal browser CSP/network policy still applies.

## Supported structures

The renderer supports CommonMark headings, paragraphs, emphasis, strong emphasis, links, images, blockquotes, nested ordered/unordered lists, inline code, fenced/indented code blocks, thematic breaks, escapes, and tables. Table alignment uses semantic `align` attributes and does not inject inline style.

## Intentional migration normalization

The maintained parser intentionally normalizes output differently from the former bespoke renderer:

- block elements and list items use CommonMark line breaks instead of being concatenated;
- fenced code renders as standard `<pre><code class="language-*">` without the former decorative wrapper/language label;
- images use HTML5 self-closing normalization and no renderer-owned `loading` attribute;
- external link attributes are normalized to `rel="noopener noreferrer"` and may appear before `href`;
- raw HTML tags are stripped instead of emitted as escaped tag text;
- malformed Markdown follows the CommonMark parsing rules rather than local regular-expression heuristics;
- nested lists, blockquotes, escapes, and tables now follow the maintained CommonMark specification.

Consumers should select elements semantically rather than depend on attribute ordering or byte-identical HTML. Unsafe behavior is not preserved for compatibility.

## Distribution contract

Composer installations obtain `league/commonmark:^2.10` and its locked production dependency closure from the standalone package. Prepared TYPO3 Classic artifacts install that same closure into `Resources/Private/Php/ComposerVendor`, retain package license files and Composer installed metadata, and execute a raw-HTML/unsafe-link/table autoload probe after archive extraction. TYPO3 Core itself is never bundled.

If the dependency cannot be installed or autoloaded, construction fails visibly; there is no silent fallback to the legacy parser. Rollback requires deliberately restoring the prior renderer and removing the dependency in one versioned change.
