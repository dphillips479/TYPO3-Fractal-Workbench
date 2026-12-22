..  _compatibility:

=============
Compatibility
=============

TYPO3 Fractal is currently a preview-channel product. Experimental features are
explicit opt-ins; preview contracts prefer additive changes and receive a
documented deprecation plus at least one coordinated preview release before
removal unless a security fix requires immediate denial. No stable or LTS
support window is claimed until a release explicitly promotes the channel.

Verified environments
=====================

* PHP 8.2 is the package minimum; the complete 1.2 suite runs on PHP 8.3 and
  Composer permits supported PHP versions below 9.0.
* TYPO3 13.4.34 and 14.3.6 in independent clean Composer/browser lanes; the
  package constraint remains ``^13.4 || ^14.0``.
* Fluid ``^4.3`` through the shared compatibility path and Fluid 5.3.1 in the
  TYPO3 14.3 lane; TYPO3 uses its provided Fluid runtime.
* Classic/TER through the generated release artifact with prepared standalone
  dependencies; runtime Composer adapter discovery is unavailable.
* Independent no-retry Chromium, Firefox, and WebKit gates across Standalone
  and TYPO3 13/14 static and interactive previews, keyboard operation,
  responsive widths, editor guidance, and accessibility evidence.

Versioned contracts
===================

Configuration, scenarios, slot policies, diagnostics, CLI output, adapter API,
profiles, lifecycle metadata, graphs, review reports, and diagnostics bundles
currently use schema or API v1. Profile-driven exports use manifest v2; the
legacy export path retains manifest v1. Optional fields are additive. Breaking
shapes require a new version, upgrade notes, and passing lowest and highest
lanes.

The extension-only default is TYPO3 Site/Extension settings, one Site, one
library, the native renderer, static preview, and disabled writes. It does not
require ``fractal.yaml`` or any Standalone configuration file. Configuration
snapshots and the Standalone CLI are optional additions for separate tooling.

Standalone and extension package releases are coordinated. Local release checks
do not authorize a tag, push, TER upload, registration, deployment, permission
change, or license change.
