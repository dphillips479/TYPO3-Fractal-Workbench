..  _architecture:

============
Architecture
============

The extension composes the shared standalone contracts with TYPO3-owned request
context. Preview requests and results are immutable, normalized, and carry
explicit renderer, capability, asset, and diagnostic metadata. Browser input
contains stable public component and scenario identifiers; it cannot select a
renderer, adapter, PHP class, service, root, command, credential, or capability.

Native renderer
===============

``Typo3NativePreviewRenderBackend`` is a DI-managed renderer for TYPO3 13.4 and
14.x. It uses the current PSR-7 request, public ViewFactory APIs, configured
template, partial, and layout roots and namespaces, TYPO3 ViewHelpers, and a
snapshot of AssetCollector output. Missing request context or an unsupported
capability returns a scoped diagnostic; it never substitutes standalone
rendering while claiming TYPO3 fidelity.

The standalone backend remains available for request-independent components.
The active backend and unsupported capabilities are visible in the workbench and
capability dashboard.

Assets and preview policy
=========================

Declared assets resolve deterministically by stable ID and provenance. TYPO3
assets are collected through TYPO3 APIs; no build command is executed. Static
preview is the default. Interactive development preview requires an explicit
profile, declared scripts, CSP, a sandboxed opaque frame, constrained messages,
and exact origin and source validation.

Discovery and diagnostics
=========================

Parser-backed Fluid analysis does not execute templates or ViewHelpers. Tolerant
discovery retains valid components and reports invalid neighbors; strict
validation and export still fail. Shared schema-v1 diagnostics redact private
paths and sensitive runtime context while retaining a trusted chained cause in
server memory only.
