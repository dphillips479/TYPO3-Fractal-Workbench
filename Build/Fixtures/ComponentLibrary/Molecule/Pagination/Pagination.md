# Pagination

A numbered pagination molecule for a five-page demonstration set. The current page is marked with `aria-current="page"`, and the previous/next controls become disabled placeholders at the first and last page.

## Variants

- **Pagination** – previous/next arrows around the full page list.
- **Pagination--Compact** – previous/next text controls around a "Page X of 5" summary.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `label` | string | `Results pages` | Accessible pagination label |
| `currentPage` | integer | `3` | Current page from one to five |
| `previousHref` / `nextHref` | string | demo targets | Adjacent page targets |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

All targets meet the 44-pixel minimum size, and arrow glyphs are hidden from assistive technology in favor of explicit labels.

```html
<fr:molecule.pagination currentPage="{2}" />
```
