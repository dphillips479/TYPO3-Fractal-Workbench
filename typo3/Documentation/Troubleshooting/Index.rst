..  _troubleshooting:

===============
Troubleshooting
===============

The module reports that the component root is unavailable
==========================================================

Verify that the current site depends on ``dphillips/typo3-fractal`` and that
``typo3Fractal.componentRoot`` in :guilabel:`Site Management > Settings`
resolves to an existing directory readable by the web user. Open the backend
module with a page from that site selected, then flush TYPO3 caches.

If ``TYPO3_FRACTAL_COMPONENTS_ROOT`` is set, it intentionally overrides the Site
setting. Correct or remove the variable and restart PHP or DDEV.

The component list is empty
===========================

The configured root must contain ``*.fluid.html`` or ``*.html`` templates in the
documented component directory structure. Invalid adjacent scenario or policy
files produce an actionable diagnostic while unrelated valid components remain
available. Run strict validation before export; strict mode still fails until the
invalid file is corrected.

Save controls are hidden or writes return 403
==============================================

This is the safe default. Set ``TYPO3_FRACTAL_SCENARIO_WRITES=1`` only for a
trusted development installation and restart the PHP runtime. Confirm that the
component directory is writable by the web user.

The frontend content element renders no workbench
==================================================

Confirm that the current site depends on the ``dphillips/typo3-fractal`` Set and
flush caches. The Set loads the frontend TypoScript automatically. Confirm that
the content element uses the ``typo3_fractal_preview`` CType.

The backend module is missing
=============================

Run ``vendor/bin/typo3 extension:setup``, flush caches, and verify that the
backend user has access to the Web module group on TYPO3 13.4 or the Content
module group on TYPO3 14.

TYPO3-native capabilities are unavailable
==========================================

Open the module inside a valid backend request with a current Site and page
context. Check :guilabel:`Status` for the active renderer and remediation.
Missing request context, namespaces, paths, ViewHelpers, or AssetCollector
capability is reported explicitly; the workbench does not silently switch to
standalone fidelity.

Diagnostics cannot be written
=============================

Run the standalone ``typo3-fractal diagnostics`` preview first, inspect its
complete contents, and pass the current lowercase SHA-256 through
``--write --confirm``. The output parent must already exist inside the project
and the target must be new. There is intentionally no overwrite or upload mode.
