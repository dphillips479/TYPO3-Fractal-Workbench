# Testimonials

A quotation section with explicitly labelled demonstration content. Replace the defaults with verified, attributable quotations before publication.

## Variants

- **Testimonials** – equal quote cards in a responsive grid.
- **Testimonials--Spotlight** – the first quotation gains an inverse surface for emphasis.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `items` | array | *(two demo quotes)* | JSON array with `quote`, `author`, and `role` values |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

Quotes use `figure`/`blockquote`/`figcaption` semantics with a decorative accent quote mark.

```html
<fr:organism.testimonials items="{quotes}" />
```
