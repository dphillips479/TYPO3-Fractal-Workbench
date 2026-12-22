# Preview profiles

Preview profiles compose reusable environment intent around a scenario without changing the scenario contract. The matrix resolver produces deterministic scenario arguments, reports which environment dimensions the current adapter can actually apply, and keeps unsupported intent visible as diagnostics.

## Catalog contract

Catalogs use `schemaVersion: 1` and are validated against [`preview-profile-v1.schema.json`](../contracts/preview-profile-v1.schema.json). Unknown fields, invalid enum values, unresolved profile references, duplicate IDs, oversized input, and unsafe JSON values are rejected before resolution.

```json
{
  "schemaVersion": 1,
  "profiles": [
    {
      "id": "viewport.mobile",
      "label": "Mobile",
      "viewport": {"name": "mobile", "width": 390, "height": 844}
    },
    {"id": "theme.dark", "label": "Dark", "theme": "dark"},
    {
      "id": "locale.de",
      "label": "German expanded",
      "locale": "de-DE",
      "textExpansion": 1.3,
      "arguments": {"label": "Ausführliche Beschriftung"}
    }
  ],
  "combinations": [
    {
      "id": "mobile-dark-de",
      "label": "Mobile dark German",
      "profiles": ["viewport.mobile", "theme.dark", "locale.de"]
    }
  ]
}
```

Each fragment must define at least one dimension or argument override. A combination may contain up to 32 unique fragment IDs. Composition is deliberately order-independent: if two fragments provide different values for the same dimension or scenario argument, resolution fails atomically instead of letting the last fragment win.

## Dimensions and capabilities

| Dimension | Accepted intent | Capability required for application |
| --- | --- | --- |
| `viewport` | named width and height | `profile.viewport` |
| `theme` | `light`, `dark`, `system` | `profile.theme` |
| `state` | `normal`, `hover`, `focus`, `active`, `disabled`, `loading` | none for `normal`; `profile.pseudo-state` for hover/focus/active; `profile.state-hint` otherwise |
| `motion` | `full`, `reduced` | `profile.motion` |
| `direction` | `ltr`, `rtl` | `profile.direction` |
| `locale` | BCP 47-style locale tag | `profile.locale` |
| `textExpansion` | factor from 0.5 through 3.0 | `profile.text-expansion` |
| `content` | `minimal`, `typical`, `long`, `empty` | `profile.content` |
| `network` | `online`, `offline`, `slow` | `profile.network` |
| `media` | `available`, `unavailable`, `error` | `profile.media` |

Adapters must explicitly publish their supported `profile.*` capabilities. There are no assumed defaults. `normal` is the sole exception because it describes the absence of a forced state.

## Intent, application, and diagnostics

Resolution returns both `intent` and `applied` maps. Intent is the complete requested environment. Applied contains only dimensions backed by declared adapter capabilities. An unsupported dimension makes the entry `partial` and adds the stable public diagnostic `profile.unsupported_dimension`; it is never copied into applied state.

This distinction is especially important for pseudo-classes. A request for hover, focus, or active state is not represented as active DOM state unless the adapter declares `profile.pseudo-state`. The diagnostic identifies the required capability and tells the integrator to add an adapter or use a naturally reachable interaction state.

Profile `arguments` are merged with the scenario arguments in stable key order. They are deterministic input to rendering, not evidence that a browser, network, locale, or media condition was emulated.

## Static matrix view

`ProfileMatrixView` renders a self-contained, accessible comparison surface with:

- a reusable-combination selector;
- a capability-qualified preview;
- separate requested and applied environment values;
- public diagnostics and deterministic scenario arguments; and
- the adapter capability inventory.

The view sets document state only from the applied map. Public text passes through the shared diagnostic redaction boundary, and the page has no remote assets or runtime dependency.

## Compatibility and recovery

Preview profiles are additive. Existing scenario arguments and the zero-configuration one-root flow remain valid when no matrix is enabled. To recover, disable the reusable matrix and continue using the existing viewport and theme controls; scenario definitions do not need migration.

Test invalid and unsupported combinations as well as successful ones. A correct adapter must expose partial readiness instead of silently lowering fidelity, and failures must not emit a partially resolved matrix.
