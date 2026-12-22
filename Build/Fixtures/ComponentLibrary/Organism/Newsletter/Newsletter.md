# Newsletter

A subscription section with a labelled email field, submit action, privacy note, and polite status region.

## Variants

- **Newsletter** – rounded panel with header beside the form in wide containers.
- **Newsletter--Inline** – quiet bordered band for placement between content sections.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `id` | string | `t3f-newsletter` | Unique identifier for the email field and status region |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `action` | string | `#t3f-newsletter-status` | Form submission target |
| `buttonLabel` | string | `Subscribe` | Submit button label |
| `privacyText` | string | demo note | Privacy helper text |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

Give each newsletter instance on a page its own `id` so field and status identifiers stay unique. The email input keeps a visible label and `autocomplete="email"`.

```html
<fr:organism.newsletter id="footer-newsletter" heading="Stay in the loop" />
```
