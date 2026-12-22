..  _upgrade:

=======
Upgrade
=======

Before upgrading, commit or back up project-owned scenario files. Then update the
extension and its standalone dependency together:

..  code-block:: bash

    composer update dphillips/typo3-fractal-typo3 dphillips/typo3-fractal --with-dependencies
    vendor/bin/typo3 extension:setup
    vendor/bin/typo3 cache:flush

Review both package changelogs for changed contracts, deprecations, environment
variables, and migration notes. Coordinated package version 1.2 uses
configuration, scenario, slot-policy, diagnostic, adapter, and related schema or
API v1 contracts, profile-driven export manifest v2, and creates no custom
database table.

Preserve stable scenario technical IDs and inspect generated and exported
manifest versions before replacing automation. TYPO3 Site/Extension settings
remain the complete extension configuration path; do not add ``fractal.yaml``
for extension-only use. The optional Standalone CLI consumes its own trusted
configuration or an explicitly exported Site snapshot and fingerprint. Invalid
optional configuration must be corrected or removed; it never falls back silently.

Version 1.2 adds named adapter profiles/presets, native multi-library discovery,
localized documentation, and editor/accessibility review surfaces additively.
Static preview and disabled writes remain the defaults. Existing adapters that
provide only ``staticExport`` continue through the version-1 bridge and emit
``capability.static_export_deprecated``; migrate to ``canRenderForExport``,
``exportIsSelfContained``, and ``supportsExportEndpoint`` before API v2.

An optional portable snapshot can be created without changing the Site:

..  code-block:: bash

    vendor/bin/typo3 typo3-fractal:configuration:snapshot main --output=var/fractal-main.json

The Standalone consumer must also receive the recorded fingerprint. TYPO3-only
request/native-renderer capabilities remain unavailable outside TYPO3 and are
reported rather than emulated.

For a TYPO3 13.4 to 14 upgrade, keep the same extension version installed while
running TYPO3's upgrade wizards. TYPO3 Fractal selects the appropriate backend
module parent at configuration load time and uses Fluid templates compatible
with both supported majors.

Classic and TER installations must use the prepared release archive because it
contains the standalone dependency closure. A Git source archive is not an
equivalent Classic artifact.

Rollback by returning interactive preview to static mode, removing the selected
profile/preset, disabling scenario writes, and restoring the previous verified
coordinated package pair. Restore reviewed scenario files separately if they
were intentionally edited; this extension adds no custom database table.
