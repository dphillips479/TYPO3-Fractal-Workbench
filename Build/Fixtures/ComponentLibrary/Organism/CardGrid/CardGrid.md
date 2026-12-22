# Card grid

A balanced grid for related items with equal visual weight: one column on narrow containers, two from 44rem, three from 66rem — all measured on the component itself.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `items` | array | *(three demo cards)* | JSON array of card fields |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

```html
<fr:organism.cardGrid heading="Browse the library" items="{cards}" />
```
