# Pricing

A plan-comparison section with explicit demonstration content. The defaults are labelled as examples and must be replaced with verified product information before publication.

## Variants

- **Pricing** – plan cards in a responsive grid; a featured plan gains a brand border and elevation.
- **Pricing--Comparison** – quiet divided rows for scanning many plans.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `plans` | array | *(three demo plans)* | JSON array with `name`, `price`, `period`, `description`, `features`, `actionLabel`, `actionHref`, `featured` |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

```html
<fr:organism.pricing plans="{plans}" />
```
