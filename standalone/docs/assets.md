# Asset manifests

Asset manifests are trusted project configuration, but their contents still
pass a strict parser before preview or export. Configure each manifest as a
project-relative file in `assets.manifests`. The file and every declared local
source must exist below the real project root and may not cross a symlink.

The reader accepts two JSON shapes. A Fractal manifest is recognized only when
the top-level object contains exactly `schemaVersion: 1` and an `assets` list.
It supports typed descriptors, dependency IDs, entrypoint IDs, ordering,
integrity and other bounded preview metadata. Any other top-level object is
parsed as a raw Vite manifest and must satisfy the Vite rules below.

## Declared images and media

Use `image` for images and `media` for video/audio in a Fractal manifest. These
entries authorize existing component markup; they do not insert duplicate tags:

```json
{
  "schemaVersion": 1,
  "assets": [
    {"id": "fixture.image", "type": "image", "uri": "/assets/example.png", "localSource": "fixtures/example.png"},
    {"id": "fixture.video", "type": "media", "uri": "/assets/example.mp4", "localSource": "fixtures/example.mp4"}
  ]
}
```

Declare each source used by `src`, `srcset`, `poster` or CSS backgrounds. Media
URLs must be normalized root-relative or HTTPS file URLs without credentials,
wildcards, directory grants, query/fragment syntax, whitespace or CSP list
separators. The descriptor schema also accepts the existing empty-array
serialization of an empty `attributes` map; nonempty maps remain objects.

Both preview modes apply CSP in the generated frame. Media start denied and
receive file-path source expressions only from validated descriptors. CSP path
matching does not constrain query parameters, and browsers ignore source paths
after redirects; use trusted, non-redirecting fixture endpoints. See the
[CSP matching specification](https://www.w3.org/TR/CSP3/#match-url-to-source-expression).

The local `serve` router streams declared files, supports GET/HEAD and one byte
range for media playback/seek, returns 416 for invalid/multiple ranges, and
rejects writes. It infers common image, font, audio and video MIME types;
`mimeType` can declare a supported type explicitly. An `If-Range` request gets
the complete file because the development server does not issue validators.

Interactive media and injected resources use anonymous CORS requests. Their
servers must permit those requests without credentials. CSS subresources
use a separate asset base that must not receive workbench/backend cookies. Local
loopback previews choose a separate hostname automatically. Otherwise configure
`preview.interactive.assetOrigin` (or `interactiveOrigin` with the PHP strategy)
and a public, credential-free host for the declared asset paths. Another port on
the workbench hostname is rejected. See [preview security](interactive-preview-security.md).

## Raw Vite manifests

A raw Vite manifest maps chunk keys to objects. Each chunk requires `file` and
may contain only `name`, `src`, `isEntry`, `isDynamicEntry`, `imports`,
`dynamicImports`, `css`, and `assets`. At least one chunk must set
`isEntry: true`. Entry aliases come from a safe unique `name`, or from the chunk
key's filename when no name is present. Static and dynamic dependency keys must
refer to declared chunks.

Every reachable static/dynamic chunk and its CSS, images, audio/video and fonts
become descriptors, so the router can serve them and CSP can authorize them.
Only entry modules and statically reachable styles are injected eagerly. Imports
run through the browser module graph; lazy chunks and their styles are left for
the bundle's runtime loader. A chunk that is static for one entry and dynamic for
another follows the selected entry's loading behavior. The global `style.css`
record emitted with `cssCodeSplit: false` is retained. An explicit CSS entry
called `style.css` follows entry selection. Shared output files are published
once, merging entrypoint and dependency metadata across chunk/CSS/resource
references. CSS follows manifest
traversal order, with a maximum of 1000 stylesheets.

A Fractal manifest may set `inject: false` on a resource that should remain
available without adding a script/link tag. The default is true. This flag also
survives the TYPO3 declared-asset bridge and anonymous-CORS hardening. It does not
widen CSP permissions or make undeclared files available.

Vite output paths are relative to the output base inferred from the manifest
location:

- `public/build/.vite/manifest.json` uses `public/build` as its local output
  directory and `/` as the browser URI base;
- `public/build/manifest.json` uses `public/build` in the same way.

For example, `file: assets/main.js` in either location resolves locally to
`public/build/assets/main.js` and is exposed as `/assets/main.js` by default.
Set `assets.viteBase` to the exact root-relative Vite build base when it differs
from `/`. For a flat build (`assetsDir: ''`, `base: '/assets/'`), configure:

```yaml
assets:
  manifests: [tools/fractal/.build/.vite/manifest.json]
  viteBase: /assets/
```

A manifest file `entry-abc.js` then remains local to the output directory and is
served as `/assets/entry-abc.js`. Relative module/CSS dependencies keep their
normal browser resolution. The prefix must start and end with `/` and contain
normalized ASCII path segments; origins, traversal, escapes, queries and
fragments are rejected. This option affects raw Vite manifests only; explicit
Fractal manifest URIs remain authoritative. TYPO3 can set
`typo3Fractal.assets.viteBase` in Site settings or `assets.viteBase` in extension
settings. A blank TYPO3 setting preserves project configuration/defaults.

Fractal does not execute Vite or guess configuration. Build first and match the
configured base to the generated bundle; an additional manifest `base` property
is unsupported.

## Limits and failures

Every manifest is limited to 1,048,576 bytes, JSON depth 32, and 5,000 decoded
values. Duplicate object keys, unknown fields, empty manifests, absolute or
Windows paths, traversal segments, query/fragment syntax, missing output files,
unknown chunk references, duplicate entry aliases, and unsupported reachable resource
extensions fail the complete asset operation with `asset.manifest-invalid`.
No partial collection is promoted. A requested entrypoint absent from an
otherwise valid manifest fails with `asset.entrypoint-missing`.
