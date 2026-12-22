# Layout

Composable content regions with slots for nesting other components. Regions are visualized with dashed outlines in the styleguide so the structure is obvious.

## Variants

- **Layout** – one full-width region (default slot).
- **Layout--Sidebar** – sidebar region beside the primary region (slots `sidebar` and default).
- **Layout--Split** – two equal regions (slots `first` and `second`).

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `label` | string | `Content region` | Accessible layout label |
| `primaryHeading` / `primaryText` | string | demo copy | Placeholder for the primary region |
| `secondaryHeading` / `secondaryText` | string | demo copy | Placeholder for the supporting region |
| `showPlaceholder` | boolean | `true` | Show example content before supplied slots |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

Columns come from a container query at 50rem; on narrow containers regions stack in source order.

```html
<fr:organism.layout showPlaceholder="{false}"><fr:organism.cardList /></fr:organism.layout>
```
