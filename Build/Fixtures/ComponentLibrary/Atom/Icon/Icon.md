# Icon

A small inline SVG atom for decorative interface icons. Icons inherit `currentColor`, scale through the `--t3f-icon-size` custom property, and are hidden from assistive technology.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `name` | string | `arrow-right` | `arrow-right`, `menu`, `close`, `check`, or `external` |
| `size` | string | `20px` | CSS length used for width and height |

Icons are always decorative (`aria-hidden="true"`). Pair them with visible text or an `aria-label` on the surrounding control.

```html
<fr:atom.icon name="menu" size="18px" />
```
