# Footer

The page-closing organism with brand, description, action, link columns, and a legal row. Four variants reuse identical arguments.

## Variants

- **Footer** – brand block beside three link columns.
- **Footer--Centered** – centered brand and columns.
- **Footer--Compact** – single flexible row for small sites.
- **Footer--Editorial** – oversized brand name above the columns.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `brand` / `brandHref` | string | `Fieldnote` / `/` | Brand label and target |
| `description` | string | demo copy | Brand description |
| `columns` | array | *(three demo columns)* | JSON array of link columns (`title`, `links[]`) |
| `actionLabel` / `actionHref` | string | demo action | Footer call to action |
| `legalText` | string | `Privacy · Accessibility` | Legal navigation text |
| `copyright` | string | `© 2026 Fieldnote` | Copyright text |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

Each column is a labelled `nav` landmark. In dark mode the footer keeps the page canvas with a separating border instead of inverting.

```html
<fr:organism.footer brand="Fieldnote" columns="{footerColumns}" />
```
