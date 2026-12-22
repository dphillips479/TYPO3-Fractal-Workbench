# Card carousel

A touch-friendly horizontal card collection with scroll snapping and no autoplay. The viewport is a labelled, keyboard-focusable region, so every item stays reachable by scroll, swipe, or arrow keys.

## Variants

- **CardCarousel** – evenly sized cards.
- **CardCarousel--Featured** – the first card spans two columns in wide containers.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `items` | array | *(three demo cards)* | JSON array of card fields |
| `label` | string | `Related stories` | Accessible carousel label |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

Card sizes come from container queries, and the scrollbar is styled with brand tokens rather than hidden. The section and scroll viewport use text labels instead of fixed element identifiers, so repeated carousel instances do not create duplicate IDs.

```html
<fr:organism.cardCarousel heading="Continue exploring" items="{stories}" />
```
