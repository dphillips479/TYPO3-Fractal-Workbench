# TYPO3 Fractal extension

TYPO3 Fractal is an early-preview TYPO3 13.4/14 extension for discovering,
previewing, documenting, and authoring scenarios for project-owned Fluid
component libraries.

TYPO3-native rendering reports export behavior precisely. It can render a
snapshot and exposes the trusted export endpoint, but the snapshot is not
described as independently runnable. Export manifests and the backend UI show
that a compatible TYPO3 runtime is required. Adapter API v1 integrations using
only `staticExport` receive a migration diagnostic until they declare
`canRenderForExport`, `exportIsSelfContained`, and `supportsExportEndpoint`.

On TYPO3 14, library namespaces and Component Collections are imported from
TYPO3's already-compiled `fluid.namespaces` and
`fluid.component.collections` services. TYPO3 13 uses its compiled global Fluid
namespace registration plus the configured component root. Fractal never
includes another extension's configuration PHP during discovery; every imported
template root is confined to the exact registered library directory and carries
`typo3.compiled-configuration` source metadata.

```bash
composer require dphillips/typo3-fractal-typo3
```

Add the shipped Site Set to your site configuration:

```yaml
dependencies:
  - dphillips/typo3-fractal
```

Then configure the project-owned component directory in
`config/sites/<site>/settings.yaml`:

```yaml
typo3Fractal.componentRoot: EXT:site_package/Resources/Private/Components
```

This Site/Extension-settings path is the complete extension-only setup. It does
not require `fractal.yaml` or a Standalone configuration file. The optional Site
snapshot command exists only for a separate Standalone CLI workflow.

The Site Set also loads the optional read-only frontend preview TypoScript.
`TYPO3_FRACTAL_COMPONENTS_ROOT` is not required; when non-empty, it overrides the
current Site setting for deployment-specific use.

Scenario writes are disabled by default. Enable them only on a trusted
development installation by setting `TYPO3_FRACTAL_SCENARIO_WRITES=1`.

Interactive preview is independently disabled by default. A Site must opt into
the mode, the development gate, and exact profile/provider/origin allowlists:

```yaml
typo3Fractal.preview.mode: interactive
typo3Fractal.preview.profile: local-development
typo3Fractal.preview.interactiveEnabled: true
typo3Fractal.preview.allowedAssetProviders: 'vendor.site-assets,typo3.asset-collector'
typo3Fractal.preview.allowedOrigins: 'https://backend.example.test,https://assets.example.test'
typo3Fractal.preview.allowedProfiles: 'local-development'
```

`typo3.asset-collector` permits assets registered by a component while it is
rendered. External assets must use an exact allowlisted HTTPS origin; relative
assets use the exact workbench origin, which must also be listed. The preview
iframe always has an opaque origin and `allow-scripts` without
`allow-same-origin`; executable assets are normalized to anonymous CORS and
credentialed assets fail closed. Removing any required gate prevents
interactive startup. Static preview does not require these settings and keeps
scripts disabled with a visible reason.

The complete manual is in [`Documentation/Index.rst`](Documentation/Index.rst),
including Composer and TER installation, configuration, backend/frontend usage,
security, upgrades, troubleshooting, and release steps.

The TER release artifact includes a generated Classic-mode autoloader for the
standalone runtime dependency. Use the release artifact, not a GitHub source ZIP,
for a Classic-mode upload.

Package identity:

- Composer: `dphillips/typo3-fractal-typo3`
- Extension key: `typo3_fractal`
- TYPO3: `^13.4 || ^14.0`
- PHP: `^8.2`
- License: GPL-2.0-or-later

## Documentation and safety

The backend documentation browser renders local Markdown conservatively. For
example, a project-level integration may read the same Site setting in PHP:

```php
$componentsRoot = $request->getAttribute('site')
    ->getSettings()
    ->get('typo3Fractal.componentRoot');
```

Executable markup such as `<script>alert('unsafe')</script>` is displayed as
text, not executed. See the [official TYPO3 documentation](https://typo3.org)
for CMS-wide installation and administration guidance.


## Release readiness and contributions

See the [contribution guide](../CONTRIBUTING.md) and the
[verification manual](Documentation/Verification/Index.rst). No public TER/Packagist listing is implied by a local build.

Report potential vulnerabilities confidentially through the
[TYPO3 Security Team](https://typo3.community/contribute/teams-committees/security);
keep exploit details out of public issues. See the
[support policy](Documentation/Support/Index.rst).
