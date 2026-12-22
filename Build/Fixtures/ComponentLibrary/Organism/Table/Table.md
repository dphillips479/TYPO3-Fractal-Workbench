# Table

A semantic data-table section. The table lives in a labelled, keyboard-focusable scroll region, so wide data stays reachable without breaking the page layout.

## Variants

- **Table** – row dividers with a hover highlight.
- **Table--Striped** – zebra rows for long tables.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `caption` | string | demo caption | Visible table caption (below the table) |
| `columns` | array | *(three demo columns)* | JSON array of column labels |
| `rows` | array | *(three demo rows)* | JSON array with `heading` and `cells` values |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

Column and row headers declare their `scope`, and the caption stays programmatically associated with the table.

```html
<fr:organism.table caption="Capability availability" rows="{matrix}" />
```
