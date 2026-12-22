# Contact

A contact section pairing an addressable email with the shared form organism inside one shell.

## Variants

- **Contact** – header above the form.
- **Contact--Split** – contact details beside the form once the section is wide enough.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `email` | string | `hello@example.org` | Published contact email |
| `submitLabel` | string | `Send project note` | Form submit label |
| `id` | string | `contact` | Unique section identifier and embedded form prefix |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

The embedded form derives its status-region prefix from the section `id`. Give each contact section on a page a unique value so its section anchor and form status region do not collide.

```html
<fr:organism.contact email="team@example.org" />
```
