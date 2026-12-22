# Tabs

A CSS-only tab section driven by a native radio group: the checked radio decides the visible panel, arrow keys move between tabs, and no JavaScript is involved.

## Variants

- **Tabs** – underline tab bar.
- **Tabs--Boxed** – segmented control on a bordered track.
- **Tabs--Vertical** – tab list beside the panels in wide containers.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `id` | string | `t3f-tabs` | Unique tab-set identifier |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `items` | array | *(three demo items)* | JSON array of up to six `label` and `body` items |
| `selected` | integer | `1` | Initially selected item position |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

Give each tab set on a page its own `id` so radio groups stay independent. Panel switching supports up to six items; unselected panels are removed from the accessibility tree by `display: none`. The tab bar scrolls horizontally when labels overflow.

```html
<fr:organism.tabs id="product-tabs" items="{layers}" selected="{2}" />
```
