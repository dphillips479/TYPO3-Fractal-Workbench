# Teaser

One teaser content model with five presentations, from a quiet divided text block to an immersive image overlay. Every variant declares the same arguments.

## Variants

- **Teaser** – horizontal: square media beside content once the teaser is wide enough.
- **Teaser--Centered** – wide media above centered content; becomes a split layout in wide containers.
- **Teaser--Minimal** – text-only with a closing rule.
- **Teaser--Offset** – content overlapping softly faded media.
- **Teaser--Overlay** – content over darkened media with a legibility gradient.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `eyebrow` | string | `Design principle` | Short contextual label |
| `title` | string | demo title | Teaser heading |
| `text` | string | demo copy | Supporting copy |
| `linkLabel` / `linkHref` | string | demo link | Teaser action |
| `imageSrc` / `imageAlt` | string | *(empty)* / description | Optional media |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

All layout changes come from container queries on the teaser itself, and the overlay variant keeps text contrast with a gradient scrim.

```html
<fr:molecule.teaser title="Let content shape the composition." linkLabel="Read the principle" linkHref="#principle" />
```
