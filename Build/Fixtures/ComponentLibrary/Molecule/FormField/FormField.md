# Form field

A labelled form control molecule covering text-like inputs, textareas, and selects with persistent help text and an announced error slot.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `label` | string | `Email address` | Visible field label |
| `name` | string | `email` | Field name and identifier base |
| `type` | string | `email` | `text`, `email`, `tel`, `textarea`, or `select` |
| `placeholder` | string | example value | Example input value |
| `value` | string | *(empty)* | Current field value |
| `helpText` | string | privacy note | Persistent helper text |
| `error` | string | *(empty)* | Validation error and recovery guidance |
| `required` | boolean | `true` | Mark the field as required |
| `options` | array | *(demo options)* | JSON array with `label` values for selects |

## Accessibility

The label is always visible and programmatically associated. Help and error text are linked through `aria-describedby`, errors are announced through a polite live region and reflected in `aria-invalid`, and the required marker is decorative because the `required` attribute carries the semantics.

```html
<fr:molecule.formField label="Your name" name="name" type="text" required="{false}" />
```
