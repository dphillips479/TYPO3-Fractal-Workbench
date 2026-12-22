..  _shared-authoring:

=====================
Shared Fluid authoring
=====================

The Living Style Guide works with project-owned component libraries. A
particular master template, site package or component vendor is not required.
Authors can use the neutral Standalone package without installing TYPO3, then
transfer the same Fluid templates, partials, layouts, scenarios, XLIFF and public
assets into the owning extension.

Select the extension once
=========================

Install Fractal and the owning extension, then select its component root through
Extension configuration or the current Site's settings:

..  code-block:: yaml

    typo3Fractal.componentRoot: EXT:site_package/Resources/Private/Components

For the selected registered collection, Fractal reuses its Fluid alias and
same-extension template, partial and layout roots. Native configuration does not
read Standalone ``fractal.yaml``. A class collection with custom variable injection
or nonstandard template-name resolution may need a library adapter; root metadata
alone cannot reproduce arbitrary application behavior. Cross-extension roots
remain an explicit trusted adapter/preset configuration.

Shared preview catalogues
=========================

The owning extension can provide two conventional files:

*   ``Configuration/Fractal/preview.json``: schema-version-1 object with a
    ``viewHelpers`` map containing approved synthetic URLs, file fixtures,
    formatting options and explicit XLIFF sources.
*   ``Configuration/Fractal/assets.json``: public asset manifest consumed by
    preview serving and export.

These files are optional and lower priority than explicit Extension/Site
configuration. They resolve relative to the installed owning extension; paths do
not change to the component subdirectory. The portable snapshot retains these
relative paths and resolved labels. Transfer the source files alongside it.

File scenarios use ``{"__fractalFile":"hero"}`` to select a trusted file fixture.
The catalogue declares both the public preview URL/metadata and a public
``EXT:site_package/Resources/Public/...`` resource identifier. Immediately before
native rendering, Fractal resolves that identifier through the real TYPO3 image
service. Request JSON and inspector inventories retain the marker. Arbitrary paths,
unknown identifiers and additional marker fields fail validation. Production
applications continue supplying real FAL objects directly.

The built-in public-resource binding returns Core ``File``. A strict
``FileReference`` or Extbase file-model declaration retains its native contract
and needs a genuine approved reference/wrapper from a project argument factory
(see :ref:`adapters`). Its portable Standalone projection does not create a
reference record in TYPO3. No synthetic Core classes or weakened native argument
types are supplied.


Typed ``TypolinkParameter`` arguments similarly use safe typolink strings while
authoring and real Core values during native rendering. Other application types
remain strict. TYPO3's normal Fluid views continue using the native ViewHelpers
and actual XLIFF files.

Optional build integrations
===========================

Standalone supports the manifest-backed subset of the official Praetorius
``vite:asset`` and ``vite:asset.vite`` helpers. Exact source identities select
assets; static imports and lazy resources are recomputed for each selection.
Script execution, provider/origin permissions and CSP still belong to the preview
policy. Native-only overrides fail explicitly. A renderer never starts a build.

When built manifests retain Composer's lexical source prefixes, a trusted
``assets.entryPrefixes`` map can bind ``EXT:site_package/`` to a relative manifest
prefix such as ``vendor/example/site-package/``. This is source identity metadata;
it does not grant filesystem access. Different inputs with equal friendly names
remain independently selectable by exact source.

The portable Content Blocks ``cb:assetPath`` helper accepts explicitly declared
``viewHelpers.contentBlockAssets`` mappings. It resolves a block's explicit
``name``, ``data._name`` or ``settings._content_block_name``; it does not fabricate
a Content Blocks registry or record context.

Native service boundary
=======================

Real routing, records, TypoScript/RTE processing, ContentArea rendering, Content
Blocks record contexts and third-party image processing require their actual
native services. JSON record arrays cannot replace a TYPO3 ContentArea. Supporting
portable presentation inputs does not make every CMS ViewHelper available in
Standalone. Verify application behavior separately inside TYPO3.

The repository includes an independent
`runnable shared-authoring example <https://github.com/dphillips479/TYPO3-Fractal-Workbench/tree/main/standalone/examples/shared-authoring>`__
and a detailed
`Standalone authoring guide <https://github.com/dphillips479/TYPO3-Fractal-Workbench/blob/main/standalone/docs/shared-authoring.md>`__.
Their maintained native proof measures unchanged source, real translations and
FAL bytes/dimensions, ordinary Site/Extension configuration and portable snapshot
replay on both supported TYPO3 majors. CMS-generated media URLs are measured
separately from presentation equality.
