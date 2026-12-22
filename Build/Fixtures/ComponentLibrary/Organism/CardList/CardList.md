# Card list

A readable single-column list for stories that need more context than a compact grid allows. Each card switches to a media-beside-content composition once the section is wide enough.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `items` | array | *(two demo cards)* | JSON array of card fields |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

```html
<fr:organism.cardList heading="Latest field notes" items="{stories}" />
```
