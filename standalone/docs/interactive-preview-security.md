# Interactive preview security

TYPO3 Fractal previews are static by default. Static mode does not execute component JavaScript and remains the compatibility and recovery mode. Interactive mode is an explicit development-only trust decision for project-authored component code; it is not a public content-authoring feature.

## Threat model

The parent workbench is trusted application UI. The preview document contains project-authored Fluid output and may contain hostile or defective markup. Declared preview assets are trusted project build artifacts, but their code can still navigate, open windows, submit forms, write storage, inspect the parent, or contact undeclared services if the browser policy permits it. Browser input, component markup, and `postMessage` values are never trusted configuration.

The boundary protects:

- the parent workbench DOM, session, routes, and storage from component scripts;
- the top-level browsing context from navigation, popups, downloads, and form submission;
- the network from connections not implied by validated asset descriptors;
- the message bridge from other frames, origins, channels, versions, oversized values, and unexpected fields;
- production/public installations from accidentally enabling executable preview code.

It does not make project-authored JavaScript harmless. Development users who enable interactive mode are choosing to execute the declared build output inside the constrained preview frame.

## Modes

`PreviewSecurityConfiguration::fromArray([])` selects `static` with component
scripts disabled. The generated frame now enforces CSP in static mode as well.
Interactive mode requires all of the following trusted configuration:

```php
$configuration = PreviewSecurityConfiguration::fromArray([
    'mode' => 'interactive',
    'development' => true,
    'parentOrigin' => 'https://workbench.example.test',
    'interactiveOrigin' => 'https://preview.example.test',
]);
```

- `development` must be the boolean `true`.
- `parentOrigin` is mandatory and contains only an exact HTTP(S) origin. Non-loopback HTTP is rejected.
- `interactiveOrigin` selects the public asset base and must use a different hostname. Another port on the same hostname does not isolate cookies.
- On loopback, an omitted origin automatically uses the other hostname (`localhost` versus `127.0.0.1`) on the same port. The local server accepts both names.
- Other hosts require an explicit cookie-free asset origin. Shared-host opaque fallback is rejected with `preview.asset-origin-required`, including when assets will be collected only during rendering.
- Unknown keys, credentials, paths, queries, fragments, invalid modes, insecure origins, and same-origin interactive configuration fail with stable `preview.*` diagnostics.

`PreviewSecurityConfiguration::disabled()` is the rollback path. It creates a new static configuration without retaining interactive origins, executable assets, messages, or strategy state.

## Sandbox and origins

Static policy uses `sandbox="allow-same-origin"` and does not grant `allow-scripts`. Interactive policy uses only `sandbox="allow-scripts"`; it never combines `allow-scripts` and `allow-same-origin`. The effective interactive frame origin is therefore opaque, and component code cannot read or mutate the parent DOM or use origin-bound storage.

The frame remains opaque even with a dedicated asset base. It receives a generated
`base` element pointing at that base, and CSP permits only that exact base origin.
Component-authored base elements are removed. Root-relative markup, stylesheets,
CSS backgrounds and module dependencies therefore load from the asset host;
parent-host resource URLs in component attributes/descriptors are mapped there.
The asset host must serve the declared public files without authentication and
must not receive workbench/backend cookies, including cookies scoped to a shared
parent domain. Fully qualified workbench URLs embedded inside external CSS must
be replaced by portable asset URLs in the build; they remain blocked.

Because the interactive frame has an opaque origin:

- fetches, styles, fonts, and module scripts use the request origin `null`;
- asset responses must not require credentials;
- cross-origin module/font/style resources must return an appropriate CORS response, normally `Access-Control-Allow-Origin: *` for non-credentialed development assets;
- cookies, Authorization headers, and `Access-Control-Allow-Credentials` are not part of the contract;
- a CORS failure is reported as an asset/runtime failure, never as permission to relax the sandbox.

## CSP and declared assets

The document policy builds a deterministic CSP source set from the resolved asset collection. The runtime may inject only the listed stable asset IDs. It must not scan component HTML for scripts or accept script URLs from requests/messages.

The policy starts with `default-src 'none'` and denies objects, forms, navigation, connections, workers and manifests. Static mode denies base URLs; interactive mode permits only its trusted asset base. Images and media remain denied unless file URLs are
explicitly declared through `image`/`media` descriptors. `script-src`, `style-src`, and `font-src` contain only sources derived from declared descriptors. Inline component scripts, `unsafe-inline`, and `unsafe-eval` are never enabled. Inline/theme styles require a per-response CSP nonce. `frame-ancestors` names the configured parent origin, and the CSP `sandbox` directive repeats the iframe restriction.

CSP is defense in depth. Injection still uses descriptor IDs and metadata; allowing an origin in CSP does not authorize arbitrary assets from that origin.

The dedicated workbench HTTP response also sends `frame-src 'none'`. This
allows its initial `srcdoc` preview while preventing the preview from replacing
itself with an unrestricted network document. Render again to recover the
preview after a blocked navigation. The CLI checks the workbench and asset
hosts before serving files; only resolved local asset paths are available on
the configured asset host. Asset document responses carry a separate sandboxed
CSP which blocks scripts even when an SVG is opened directly or a MIME type is
overridden. Inline SVG styling remains available, and external SVG styles,
images, and fonts are limited to declared resource paths.

Interactive image/video/audio elements and injected asset tags use anonymous
CORS. This does not control the credentials mode of CSS background requests or
resources created by project scripts. Serve those resources from a separate
asset host without workbench/backend cookies. The HTTPS consumer regression
requires an actual CSS-background request and a positive Secure/SameSite=None
parent-cookie control, then checks cookie absence at the resource server.

## Message contract

Static mode has no message bridge. Interactive preview-to-parent messages use:

```json
{
  "channel": "typo3-fractal.preview",
  "version": 1,
  "type": "resize",
  "payload": {"width": 640, "height": 480}
}
```

The parent accepts a message only when `event.source` is exactly the active preview frame window and `event.origin` is exactly `null`. The encoded message is limited to 4,096 bytes, root/payload keys are exact, IDs are bounded stable identifiers, and numeric sizes are bounded. Allowed preview-to-parent types are:

- `ready` with an empty payload;
- `resize` with integer `width` and `height` from 0 through 16,384;
- `status` with `ready`, `busy`, or `error` and an optional stable code;
- `selection` with a stable component ID and optional stable element ID.

Navigation, URLs, HTML, selectors, commands, storage values, arbitrary status text, popups, downloads, and parent-to-preview commands are not message types. Unexpected versions, channels, origins, sources, keys, types, values, or sizes are ignored.

## Explicit denials

The v1 policy has no opt-ins for top navigation, popups, downloads, forms, storage, parent DOM access, or undeclared network. The iframe sandbox omits every capability token that would grant them, CSP denies their resource/action channels, and the message contract contains no equivalent command. Adding any such feature requires a separate versioned security decision and tests; it is not a consumer configuration flag.

## Standalone and TYPO3 operations

For standalone development, serve the workbench over loopback or HTTPS and prefer a separate HTTPS preview/asset virtual host. Configure CORS for opaque-origin non-credentialed assets and send the generated CSP as an HTTP response header; a meta tag alone cannot enforce every directive.

For TYPO3, interactive mode must be selected only from trusted Site/extension configuration and only in a development application context. Never derive it from query/body values. The asset host must not share backend session cookies. A request-scoped CSP
listener permits the configured host only in the Fractal backend response;
unrelated requests and scopes receive no grant. Keep TYPO3's backend CSP active, issue fresh style nonces per response, and add only the exact parent/asset sources generated by the policy. Static mode remains valid if the separate host, CORS headers, or interactive runtime is unavailable.

An embedded frontend content element loads its workbench as a dedicated
same-site page response. A signed, short-lived ticket binds its configured
preview/export paths to the current Site, page, and language. The restrictive
frame policy applies to the workbench response, not to the containing TYPO3
page or its unrelated frames. The containing Site still needs to allow the
same-site workbench frame in its own policy.

INTERACTIVE-101 defines and tests this contract. INTERACTIVE-102 owns runtime frame creation, declared-script injection, message listener wiring, visible mode labeling, diagnostics, and browser/TYPO3 enforcement tests.
