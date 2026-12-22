..  _configuration:

=============
Configuration
=============

Component root
==============

The normal configuration path is the ``typo3Fractal.componentRoot`` Site
setting. Add the shipped ``dphillips/typo3-fractal`` Set to the target site's
``dependencies`` first:

..  code-block:: yaml

    dependencies:
      - dphillips/typo3-fractal

Then use :guilabel:`Site Management > Settings` to set
:guilabel:`TYPO3 Fractal > Component root`, or write the flat setting to
``config/sites/<site>/settings.yaml``:

..  code-block:: yaml

    typo3Fractal.componentRoot: EXT:site_package/Resources/Private/Components

``EXT:`` resource identifiers and absolute server paths are supported. The
resolved directory must exist and be readable by both web and CLI PHP. Keep it
under version control. A typical component looks like this:

..  code-block:: text

    Resources/Private/Components/Atom/Button/
    |-- Button.fluid.html
    |-- Button.md
    `-- Button.scenarios.json

Optional environment override
=============================

``TYPO3_FRACTAL_COMPONENTS_ROOT`` is optional. A non-empty value overrides the
current Site setting, which is useful for deployment-specific paths without
rewriting site configuration:

..  code-block:: text

    TYPO3_FRACTAL_COMPONENTS_ROOT=/srv/project/components

When the variable is absent or empty, TYPO3 Fractal uses the current request's
``typo3Fractal.componentRoot`` Site setting.

Precedence and defaults
=======================

Effective configuration is resolved in this order: safe extension defaults,
installation-wide Extension settings, current Site settings, the optional
component-root environment override, and an allowlisted request-local adapter
profile. Higher invalid input fails; it never falls back silently. The normal
extension-only default is ``typo3.native``, static preview, the built-in
``typo3-core`` adapter profile, no asset manifests/presets, and disabled writes.
No Standalone YAML configuration file is read by the extension. For a selected
``EXT:`` component root, optional same-extension shared preview data and assets
are resolved as described in :ref:`shared-authoring`.

Adapter profiles and presets
============================

The common case needs no adapter setting. Installed integration packages may
document a stable preset ID and strict options. Select them only in trusted Site
settings, for example:

..  code-block:: yaml

    typo3Fractal.adapters.profile: typo3-core
    typo3Fractal.presets.enabled: 'typo3.component-collections'
    typo3Fractal.presets.options: '{"typo3.component-collections":{"templatePaths":["Collections"]}}'

``templatePaths`` is required for ``typo3.component-collections``. Each value is
relative to the resolved project component root and must already exist within
that root; adjust the example to the consuming project.

Unknown profiles, presets, providers, or options fail before rendering. Browser
fields can choose only an already-declared adapter profile for a request-local
review link; they cannot select services, classes, paths, or capabilities and
cannot update Site settings.

A named adapter profile overlays direct provider selections by kind. A kind
named by the profile uses the profile's provider; direct selections for other
kinds remain. Enabled provider IDs from the profile and direct configuration are
combined. All selected providers are compiled into one request-local typed
runtime. Context, value, and control providers feed preview/inspector behavior;
audit and export providers run only when their explicit operation is requested.

Library selection
=================

Preset libraries add components to the conventional component-root library.
When an explicit library owns a nested template, partial, or layout directory,
that subtree is excluded from conventional discovery; all other conventional
components retain their local identifiers. An empty conventional library is
omitted. Removing the preset makes its subtree available to conventional
discovery again. Equal roots and ambiguous ownership remain configuration errors.
Custom ``ComponentLibraryProviderInterface`` services remain additive. Keep every
library ID and alias unique. Shared review links use library-qualified component
identifiers whenever the workspace contains multiple libraries.

Multiple resulting libraries require ``typo3.native``. Selecting the Standalone
fallback with more than one library fails with the diagnostic
``renderer.standalone-multiple-libraries`` and tells the operator to select the
native renderer; no configured root is silently discarded.

Asset manifests
===============

``typo3Fractal.assets.manifests`` accepts project-confined Fractal schema-v1
documents and bounded raw Vite manifests. Raw manifests are limited to 1 MiB,
JSON depth 32, and 5,000 values. For the usual
``public/build/.vite/manifest.json``, output files resolve relative to
``public/build`` and browser URIs start at ``/``. A Vite ``base`` property is
not accepted; place the manifest beneath the intended output base. Traversal,
symlinks, missing files, duplicate keys, unknown chunk fields, and unresolved
chunk references fail the complete asset operation.

Interactive preview
===================

Static preview requires no extra setting. Interactive preview is development-
only and starts only when all gates agree:

..  code-block:: yaml

    typo3Fractal.preview.mode: interactive
    typo3Fractal.preview.profile: local-development
    typo3Fractal.preview.interactiveEnabled: true
    typo3Fractal.preview.allowedAssetProviders: 'typo3.asset-collector'
    typo3Fractal.preview.allowedOrigins: 'https://project.example.org,https://assets-project.example.org'
    typo3Fractal.preview.assetOrigin: 'https://assets-project.example.org'
    typo3Fractal.preview.allowedProfiles: 'local-development'

Use exact HTTPS origins; HTTP is restricted to loopback development. Removing
any one gate returns the surface to an unavailable diagnostic rather than a
lower-fidelity interactive mode.

The asset origin must serve the declared public asset paths without authentication
and return anonymous CORS headers. It must use a separate hostname and receive no
backend/workbench cookies, including cookies scoped to a common parent domain.
A different port on the same host is rejected. Relative resource URLs, CSS
backgrounds and module dependencies use that asset base; original component
markup stays shared with TYPO3. The preview frame retains its opaque sandbox.

The backend response extends CSP only for the current authorized Fractal view
through TYPO3's public ``PolicyMutatedEvent``. The grant is bound to that
request's nonce and consumed once; other requests and scopes are unchanged.
No global backend policy file or production permission change is required.
Missing or unlisted asset origins fail before interactive preview. Static mode
remains the recovery path and requires no separate asset host.

Scenario writes
===============

Writes are disabled unless this exact flag is present:

..  code-block:: text

    TYPO3_FRACTAL_SCENARIO_WRITES=1

Enable it only on trusted development installations. The backend can then create
or update the derived ``*.scenarios.json`` file below the component root. It
cannot write Fluid templates, Markdown, slot policies, or arbitrary paths.
Add ``.*.scenarios.json.lock`` to the consuming project's ``.gitignore``. Keep
these persistent coordination files in place while writers may be active;
unlinking locks after each save can allow concurrent updates to bypass a lock.

Frontend preview
================

The frontend integration is optional. The shipped Site Set loads its TypoScript
automatically; no separate static include or ``@import`` is required.

Add the :guilabel:`TYPO3 Fractal Preview` content element to a development-only
page. The frontend exposes preview and static export only; scenario authoring and
mutation routes are not registered.

The content element embeds a dedicated same-site workbench response at page
type ``1739003``. Allow that frame in the containing page's CSP. The workbench
response applies its own navigation restrictions without changing other frames
on the page. The existing configured preview and export routes are retained.

Environment example
===================

With DDEV, only the write capability needs an environment value. The component
root remains in the Site setting:

..  code-block:: yaml

    web_environment:
      - TYPO3_FRACTAL_SCENARIO_WRITES=0

Restart DDEV after changing web environment values.

Vite public base path
---------------------

For a Vite build with a non-root public base, set
``typo3Fractal.assets.viteBase`` in Site settings, or ``assets.viteBase`` in
extension settings. Use a canonical root-relative directory such as
``/assets/`` matching the generated bundle. Blank TYPO3 settings preserve the
project configuration; the default is ``/``. Explicit Fractal manifest URIs are
unchanged. A flat Vite output with ``file: entry-abc.js`` and base ``/assets/``
is served at ``/assets/entry-abc.js`` while its local source stays confined to
the manifest's output directory.

Existing content records
========================

Use :doc:`the native content view <../Integration/NativeContent>` to inspect
existing TCA content types and accessible records through the genuine frontend.
This complements the configured Fluid library and requires a selected Site page.

.. toctree::
   :hidden:

   ../Integration/NativeContent
