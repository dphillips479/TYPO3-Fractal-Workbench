# Interface versioning and deprecation policy

Adapter API, bundle/preset/diagnostic/configuration/snapshot schemas, and export
manifests carry independent explicit versions. Additive optional fields may be
introduced within a version; consumers must ignore unknown additive fields.
A renamed required field, changed meaning, or incompatible serialization needs
a new schema/API version plus a migration bridge.

A deprecation must include the replacement, a machine-readable warning, the
first deprecated release, and removal policy. Removal occurs only in a future
major release after at least one minor line has emitted the warning. The 1.2.0
`staticExport` bridge remains readable and reports
`capability.static_export_deprecated`; new code uses `canRenderForExport`,
`exportIsSelfContained`, and `supportsExportEndpoint`.

Adapters declare `apiVersion`, `packageVersion`, PHP/TYPO3 compatibility, and
capability requirements. Unsupported API versions fail before service use;
missing capabilities produce qualified unavailable diagnostics and cannot be
silently selected.
