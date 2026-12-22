# Component lifecycle metadata

TYPO3 Fractal can attach optional, generic lifecycle metadata to every discovered component. The contract describes portable facts for browsing and review; it does not define an approval process, team hierarchy, release workflow, or remote registry.

## File and compatibility

Place `.metadata.json` beside the component template:

```text
Components/
└── Atom/
    └── Button/
        ├── Button.fluid.html
        └── .metadata.json
```

When the file is absent, discovery and rendering behave as before and the additive `lifecycle` field in public component state is `null`. A variant uses its own `.metadata.json` when present and otherwise inherits the base component metadata. Public state marks inherited metadata with `inherited: true`; the metadata file path is never exposed.

The machine-readable schema is [`contracts/component-metadata-v1.schema.json`](../contracts/component-metadata-v1.schema.json).

## Schema v1

```json
{
  "schemaVersion": 1,
  "status": "deprecated",
  "owner": "Design System",
  "contact": "design-system",
  "introducedVersion": "1.0.0",
  "deprecatedVersion": "2.0.0",
  "replacement": "atom.action",
  "accessibility": "reviewed",
  "themes": ["light"],
  "viewports": ["narrow", "wide"],
  "tags": ["legacy", "navigation"]
}
```

Only `schemaVersion` is required. Defaults are applied when optional fields are omitted.

| Field | Default | Contract |
| --- | --- | --- |
| `schemaVersion` | required | Integer `1`. |
| `status` | `ready` | `experimental`, `draft`, `ready`, `deprecated`, or `removed`. |
| `owner` | `null` | Public display label, up to 120 bytes. |
| `contact` | `null` | Public alias containing letters, numbers, `.`, `_`, `@`, `+`, or `-`, up to 120 bytes. |
| `introducedVersion` | `null` | Public version token, up to 64 bytes. |
| `deprecatedVersion` | `null` | Public version token, up to 64 bytes. |
| `replacement` | `null` | Stable local or library-alias-qualified component identifier; it cannot refer to itself. |
| `accessibility` | `not-reviewed` | `not-reviewed`, `in-review`, `reviewed`, or `issues-known`. |
| `themes` | `[]` | Up to 32 unique stable lowercase IDs. |
| `viewports` | `[]` | Up to 32 unique stable lowercase IDs. |
| `tags` | `[]` | Up to 32 unique public labels, each up to 64 bytes. |

Unknown fields, duplicate list values, invalid types, unsupported values, oversized files, and private or secret-like text are rejected with scoped discovery diagnostics. An invalid metadata file degrades only its component and does not prevent unrelated components from being discovered.

Local replacement identifiers must exist in the same discovered catalog. Alias-qualified replacements are retained for multi-library resolution and dependency-graph validation. A missing or invalid local replacement produces a diagnostic instead of silently selecting another component.

## Workbench behavior

Lifecycle status appears beside component names and the Status dashboard shows the complete portable metadata. The library browser can filter by lifecycle status and tag, and component names, identifiers, variants and tags participate in component search; lifecycle status remains a separate filter.

Scenario authoring labels deprecated and removed insertion choices. Inserting one requires an explicit confirmation; replacement guidance is included when configured. Cancelling the warning leaves the scenario unchanged. Metadata never blocks rendering by itself and does not invent organization-specific permissions or gates.

## Multi-library scenario identity in TYPO3

The TYPO3 scenario endpoint uses the same selected libraries and component root as the preview request. When more than one library is selected, HTTP component IDs carry the stable library ID, such as `design.system:atom.button`. The owning component keeps its local ID in its sidecar file, while component nodes from another library remain qualified. Unqualified nested component IDs are rejected because their library would be ambiguous.

Writing still requires the existing scenario-write flag and remains confined to the already configured component root. Selected provider directories outside that root stay readable with `writable: false`; selecting a provider does not add a filesystem permission.

## Security and recovery

Metadata is public display data. Absolute paths, credentials, tokens, secret-like values, backend users, request state, factories, and source filenames are not accepted or serialized. Keep private ownership or incident data outside this contract.

To roll back, remove or rename `.metadata.json`. The component remains discoverable with its previous zero-configuration behavior and no cached lifecycle state, temporary output, or partial promotion is retained.
