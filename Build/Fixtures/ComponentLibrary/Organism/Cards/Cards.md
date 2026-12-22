# Cards

The primary card-collection section. Five variants arrange the same card fields as an editorial grid, bento composition, quiet list, minimal text grid, or scroll-snapping row.

## Variants

- **Cards** – responsive grid (one, two, then three columns).
- **Cards--Bento** – the first card gains emphasis and width in wide containers.
- **Cards--List** – quiet divided rows with inset media.
- **Cards--Minimal** – text-only cards opened by strong rules.
- **Cards--Scroll** – horizontal scroll-snap row in a labelled, focusable region.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `items` | array | *(three demo cards)* | JSON array of card fields |
| `includeImages` | boolean | `true` | Render card media |
| `id` | string | `components` | Unique section identifier for fragment links |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

Column counts respond to the section's own container width, and `includeImages="{false}"` removes media without changing the content model. Give each cards section on a page a unique `id`; the default keeps the demo hero's `#components` action useful.

```html
<fr:organism.cards heading="Built from clear layers" includeImages="{false}" />
```
