# Editing a rendered component instance

The Context inspector lists the component invocations that the server actually
rendered, including repeated components and components inside structured slots.
An included component's fields show its invocation arguments, rather than the
component catalogue's example defaults. Actual Fluid argument defaults are
normalized consistently in interpreted and compiled templates, so warming the
Fluid cache does not invalidate an otherwise unchanged invocation. Missing values and native PHP objects
are unavailable for editing. Slots are observed when Fluid evaluates them;
opening the inspector does not evaluate a lazy slot again.

Changing an instance sends its typed values to the renderer. Fluid evaluates the
component again, so conditions, derived attributes and nested markup follow the
new values. Sibling invocations keep their own arguments. The current Scenario
draft remains the basis when switching to Context, including unsaved root
arguments and structured slots. Context overrides are temporary and do not
modify the Scenario draft or its source file.

A selected Scenario supplies the initial values, including required arguments
without template defaults. Untouched Context fields do not override that
Scenario. An invalid Context edit blocks Render and export until corrected;
selecting another Scenario clears those temporary edits. Merely switching
inspectors preserves the unsaved Scenario draft.

The HTTP export and CLI request-file export consume the same render request.
They preserve the root context, structured slots and instance overrides. Exported
HTML omits preview boundary comments; asset handling and portability rules still
apply. Native rendering continues to require the real TYPO3 backend and request.

## Request contract

Request an instrumented preview with `preview.instrumentComponentScopes: true`.
The response's `instances` list supplies opaque `token`, `component`, `parent`
and `root` identities, safe `arguments`, `unavailableArguments`, and evaluated
slot contents. Treat tokens as temporary render identities, not component IDs
or persistent Scenario node IDs.

Include edits in the next preview or export request:

```json
{
  "component": {"identifier": "molecule.actions"},
  "context": {
    "arguments": {},
    "slots": {},
    "instanceScope": "molecule.actions:active-scenario",
    "instances": {
      "i<64 lowercase hexadecimal characters from the response>": {
        "component": "atom.button",
        "arguments": {"label": "Second action", "disabled": true},
        "slots": {"default": [{"type": "text", "text": "Extra text"}]}
      }
    }
  }
}
```

The token in this example is a placeholder. Obtain a real token using exactly
the same root arguments, slots and `instanceScope` before sending an edit.
`instanceScope` is optional (at most 256 bytes); the workbench binds it to the
selected component and Scenario. At most 128 instances and 128 fields per
instance may be changed in one request. Existing per-component `components`
contexts remain compatible, but the workbench uses `instances` for included
components.

`ComponentInstanceOverride` accepts JSON-compatible values only. Argument names
and types must match the discovered component, with strict booleans and numbers,
nullable/union scalar types and typed arrays. Unsupported native class/type
expressions remain unavailable for instance editing. Native PHP class instances are never
constructed or serialized from client data. Instance slots use the existing
structured Scenario node contract and slot policy; raw HTML strings are rejected.
The Context slot textarea creates a text node, so `<` and `>` are escaped. Use
Scenario authoring or the typed request contract to compose component nodes.

An identity includes the render scope, source revision, parent invocation and
actual invocation arguments. Unknown tokens, a different component identity,
changed source/root context, or an invocation removed by a condition fail with
HTTP 422 at `/context/instances`; they are never silently applied elsewhere.
Changing an ancestor discards its descendant edits in the workbench while
retaining independent sibling edits. After a rejected stale edit, Render obtains
fresh identities. Component/Scenario changes clear the temporary overrides.

See the [public demo build](../../README.md).
