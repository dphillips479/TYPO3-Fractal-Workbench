# Scenario and slot-policy authoring

TYPO3 Fractal scenarios are version-controlled preview states colocated with Fluid component templates. They store declared root arguments and ordered structured slot content. Slot policies are separate colocated metadata that determine which text/component nodes may be inserted.

Version 1 is intentionally narrow: nodes are escaped plain text or references to discovered components. Arbitrary HTML, Fluid fragments, template source, Markdown, wildcards, and client-supplied filesystem paths are not accepted.

Canonical machine-readable contracts are:

- [`scenario-document-v1.schema.json`](contracts/scenario-document-v1.schema.json)
- [`slot-policy-v1.schema.json`](contracts/slot-policy-v1.schema.json)
- [`error-codes.json`](contracts/error-codes.json)
- accepted/rejected examples in [`docs/contracts/`](contracts/)

Runtime validation is stricter than JSON Schema because it resolves discovered templates, declared arguments/slots, exact policies, nested component references, cycles, and aggregate limits.

## Colocated filenames and lookup

For a default template:

```text
Card.fluid.html
Card.md
Card.scenarios.json
Card.fractal.json
```

For a variant:

```text
Card--Featured.fluid.html
Card--Featured.scenarios.json
Card--Featured.fractal.json
```

- Scenario lookup is exact. A variant does not inherit the default component's scenarios.
- Policy lookup checks the exact variant first and then falls back to the default component policy.
- A declared slot with no policy accepts text and denies inserted components.
- The scenario document's `component` must match the exact discovered identifier associated with its filename.
- Discovery reads metadata but never accepts a browser-provided metadata path.

## Scenario document

```json
{
  "schemaVersion": 1,
  "component": "organism.layout",
  "scenarios": [
    {
      "id": "nested-source-order",
      "label": "Nested source order",
      "arguments": {
        "includeStyles": false,
        "label": "Scenario composition"
      },
      "slots": {
        "default": [
          {
            "type": "text",
            "text": "Safe text before the action."
          },
          {
            "type": "component",
            "component": "atom.button",
            "arguments": {
              "href": "#continue",
              "includeStyles": false,
              "label": "Continue"
            },
            "slots": {}
          }
        ]
      }
    }
  ]
}
```

Every scenario requires all four fields:

- `id`: unique lower-kebab-case technical identity, 1–64 characters;
- `label`: non-blank mutable display text, at most 120 Unicode characters;
- `arguments`: a JSON object containing only arguments declared by the root component, with compatible values;
- `slots`: a JSON object containing only declared slot names, each mapped to an ordered node list.

An empty object must remain `{}`, not `[]`, for `arguments` and `slots` maps.

### Stable identity and rename

`id` is stable technical identity after creation. Ordinary rename replaces only `label`; it never slugifies the replacement label or regenerates the ID. Invalid rename input fails without changing the document. The browser, normalized save, reload, and conflict recovery all preserve the same ID.

Creating a new scenario requires a new valid, document-unique ID. Version 1 has no rename-ID or delete operation.

## Node types

Text node:

```json
{"type": "text", "text": "Plain text is escaped by the renderer."}
```

Component node:

```json
{
  "type": "component",
  "component": "molecule.card",
  "arguments": {"title": "Nested card"},
  "slots": {
    "default": [
      {"type": "text", "text": "Nested body"}
    ]
  }
}
```

Component nodes must resolve to discovered identifiers, use only the target component's declared arguments/slots, match declared argument types, and be allowed by the parent slot policy. The tree may not repeat a component identifier along one recursive branch; such a cycle is rejected before rendering.

Unknown fields are rejected in schema version 1. A node such as `{"type":"fluid","source":"..."}` or `{"type":"html","html":"..."}` is invalid, not sanitized into acceptance.

## Slot policies

```json
{
  "schemaVersion": 1,
  "slots": {
    "content": {
      "text": true,
      "components": ["atom.button"],
      "categories": ["molecule"]
    }
  }
}
```

Every policy entry requires:

- `text`: whether text nodes are accepted;
- `components`: unique exact discovered identifiers;
- `categories`: unique normalized first identifier segments, such as `atom` or `molecule`.

Lists are allowlists. Wildcards are invalid. Every named slot must be declared by the component, and every identifier/category must resolve against the complete discovered catalog. UI picker filtering is convenience only; preview and persistence revalidate the complete tree.

The fixture's `Organism/Layout/` family contains default, inherited, and variant-specific examples.

## Limits

Version-1 limits are inclusive:

| Resource | Limit |
| --- | ---: |
| Request/scenario file | 1,048,576 bytes |
| Scenarios per document | 100 |
| Nodes per scenario | 2,000 |
| Nodes per document | 5,000 |
| Component nesting depth | 16, counting the root as 1 |
| Text per node | 65,536 UTF-8 bytes |
| Scenario ID | 64 characters |
| Scenario label | 120 Unicode characters |

HTTP rejects an oversized body before decoding JSON.

## Read, create, and update

The standalone route defaults to `/scenarios`; generated backend routes use signed TYPO3 module URIs with equivalent payloads.

```http
GET /scenarios?component=organism.layout
```

Success includes:

```json
{
  "component": "organism.layout",
  "writable": false,
  "revision": "sha256:...",
  "document": {
    "schemaVersion": 1,
    "component": "organism.layout",
    "scenarios": []
  }
}
```

If no file exists, the response is still `200`, with `revision: null` and an empty normalized document. `writable` reports server capability; clients must not infer write permission from UI visibility.

Create/update sends the complete document:

```http
PUT /scenarios?component=organism.layout
Content-Type: application/json
```

```json
{
  "expectedRevision": null,
  "document": {
    "schemaVersion": 1,
    "component": "organism.layout",
    "scenarios": []
  }
}
```

- Create requires `expectedRevision: null` and conflicts if a file appeared.
- Update requires the exact revision returned by the last read.
- Success returns the normalized document and its new exact-byte SHA-256 revision.
- Mismatch returns `409 scenario_conflict` with `current` document/revision/capability state.
- No version-1 route accepts delete or a target filename.

The writer locks and rereads before comparing, validates the full normalized document while locked, writes a restrictive same-directory temporary file, flushes it, and atomically replaces only the derived scenario target. A failed operation preserves the prior file.

## Validation errors and recovery

Contract failures use stable codes and RFC 6901 JSON Pointer paths:

```json
{
  "error": {
    "code": "scenario_validation_failed",
    "message": "The scenario document is invalid.",
    "violations": [
      {
        "code": "component_not_allowed",
        "path": "/scenarios/0/slots/content/1/component",
        "message": "..."
      }
    ]
  }
}
```

Treat `code` and `path` as the client contract; messages may improve. Correct the indicated field and retry. For a conflict, reload `current`, explicitly reconcile the edit, and send its revision. Do not automatically force overwrite.

## Migration from legacy preview slots

Old preview/export requests may contain string slot values. They remain accepted only at those transport boundaries and responses include `deprecations: ["legacy_string_slots"]`.

To migrate, replace each string with an ordered node list, normally one text node:

```json
{
  "default": [
    {"type": "text", "text": "Former string slot value"}
  ]
}
```

Validate structured content against declarations and policies before attempting to persist it. There is no automatic file migration or silent reinterpretation of a future schema version.

## Author checklist

1. Confirm the template's exact discovered identifier and declared argument/slot names.
2. Add an exact colocated scenario file; add a policy only where component insertion or text denial is intentional.
3. Keep IDs stable and change labels for ordinary rename.
4. Run focused discovery/scenario/composition/repository tests in your application.
5. Exercise the standalone browser lane and, for generated integration changes, the TYPO3 backend/frontend and compatibility lanes.
6. Review the final JSON diff; never enable publication or deploy from these fixture commands.
