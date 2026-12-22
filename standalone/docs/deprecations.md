# Deprecations and removal policy

TYPO3 Fractal 1.2.0 is a preview release, but compatibility bridges are explicit
contracts. A bridge is removed only at the stated major-version boundary or
later, with migration and recovery notes. An immediate security denial may
override that schedule when continuing to accept input would be unsafe.

| Deprecated contract | First deprecated | Replacement | Warning behavior | Earliest removal | Recovery |
| --- | --- | --- | --- | --- | --- |
| `dphillips-export` and `typo3-fractal-export` binaries | 1.1.0 | `typo3-fractal export` | The unified `--help`, changelog, and release docs announce the deprecation. Direct legacy execution preserves its historical machine output and adds no unsolicited stderr line in 1.x. | 2.0.0 | Update automation to the unified command, or pin the coordinated 1.x package pair while migrating. |
| Adapter API v1 `staticExport` input | 1.2.0 | `canRenderForExport`, `exportIsSelfContained`, and `supportsExportEndpoint` | Capability and diagnostic output includes `capability.static_export_deprecated`. | Adapter API v2 / package 2.0.0 | Keep the bridge temporarily, or add the three precise booleans and verify the adapter test kit. |
| String-valued preview/export slots | 1.1.0 | Version-1 ordered text/component node lists | Preview/export responses include `deprecations: ["legacy_string_slots"]`. Persistence never accepts the legacy shape. | Scenario/request schema v2 / package 2.0.0 | Convert each string to an explicit text node; pin 1.x only while migration is in progress. |

Component lifecycle status such as `deprecated` is project metadata, not a
package-API deprecation. Its replacement and version fields remain owned by the
component library.
