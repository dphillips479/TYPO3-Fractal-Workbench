# Adapter compatibility

| Surface | Supported contract |
| --- | --- |
| Adapter API | v1 |
| PHP | 8.2 and newer within package constraints |
| PHPUnit test kit | PHPUnit 11.5 through the package require-dev constraint |
| Fluid | 4.3 and 5.x through the shared standalone contracts |
| TYPO3 Composer | 13.4 LTS and 14.x, validated independently |
| TYPO3 Classic | Shared contracts and prepared dependencies; no Composer metadata discovery |
| Standalone registration | Composer installed.json, explicit project adapter, or direct typed factory |
| TYPO3 registration | Private tagged/autoconfigured specialist services |

Generated code declares Adapter API v1 in typo3-fractal.adapter.json. New optional descriptor fields/capabilities may be added compatibly. Signature or semantic breaks require a new adapter API major and migration guidance.

Adapter packages should test the lowest and highest supported environments separately. A passing standalone test does not claim TYPO3 request/Site/AssetCollector support; a passing TYPO3 test does not imply Classic package discovery. Declare requirements in descriptors and let unavailable adapters produce remediation instead of switching fidelity.

Adapter API v1 renderers that supply only `staticExport` remain loadable for one
compatibility window. The value is conservatively mapped to
`canRenderForExport`, `exportIsSelfContained`, and `supportsExportEndpoint`, and
`capability.static_export_deprecated` is emitted in diagnostics. Integration
authors should declare all three precise values; no future contract should infer
portability from the ability to render.
