# Architecture, package, and trust boundaries

The framework-neutral Standalone package owns versioned contracts, discovery,
diagnostics, presets, adapter compilation, scenarios, preview/export models,
and contract test traits. The TYPO3 extension owns request/Site context,
TYPO3-native Fluid rendering, AssetCollector integration, backend permissions,
CSP, and private DI registration. Optional `integrations/*` packages remain
independently removable and must not become core dependencies.

Configuration precedence is deterministic: safe defaults < TYPO3 Extension
settings < TYPO3 Site settings < explicitly validated route/CLI runtime choices.
The last layer can select only declared profiles, never paths, service IDs,
classes, capabilities, commands, secrets, or credentials. An explicit,
secret-free TYPO3 snapshot may be imported by Standalone; Standalone files
never override TYPO3 implicitly.

Trusted code boundaries are Composer metadata, local package files, and private
TYPO3 DI services. Browser/HTTP input carries stable public component, Site,
library, language, theme, scenario, and declared-profile identifiers only.
Filesystem roots are canonicalized, origins are exact allowlists, output is
escaped, and dynamic preview remains disabled unless Site/Extension policy
authorizes it.
