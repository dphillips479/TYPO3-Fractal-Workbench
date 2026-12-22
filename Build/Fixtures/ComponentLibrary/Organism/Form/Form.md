# Form

A complete contact form organism composed from form-field molecules with consent, a submit action, and a polite status region.

## Variants

- **Form** – two-column field grid in wide containers.
- **Form--Compact** – narrow single-column form without the select field.
- **Form--Split** – header beside the fields with a brand accent border.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `id` | string | `t3f-form` | Unique identifier used for the status region |
| `title` | string | demo title | Form heading |
| `introduction` | string | demo copy | Form introduction |
| `fields` | array | *(four demo fields)* | JSON array of form-field arguments |
| `action` / `method` | string | `#t3f-form-status` / `post` | Submission target and method |
| `submitLabel` | string | `Send project note` | Submit button label |
| `consentLabel` | string | demo consent | Consent checkbox label |
| `statusMessage` | string | *(empty)* | Status announced to assistive technology |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

Give each form on a page its own `id` so status regions stay unique. Required fields are marked in the introduction and through native `required` semantics.

```html
<fr:organism.form id="project-form" fields="{projectFields}" />
```
