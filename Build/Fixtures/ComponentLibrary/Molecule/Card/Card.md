# Card

One card content model with five presentations: default (image-led), horizontal, editorial, product, and minimal. Every variant declares the same arguments, so a CMS record can switch presentation without touching content.

## Variants

- **Card** – raised surface with landscape media on top.
- **Card--Horizontal** – media beside content once the card itself is wide enough (container query).
- **Card--Editorial** – quiet, borderless presentation with inset rounded media.
- **Card--Product** – tinted surface with framed square media.
- **Card--Minimal** – text only, opened by a strong rule above the content.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `eyebrow` | string | `Foundation` | Short contextual label |
| `title` | string | demo title | Card heading |
| `text` | string | demo copy | Card copy |
| `meta` | string | `Layout system` | Supporting metadata |
| `linkLabel` / `linkHref` | string | demo link | Card action |
| `imageSrc` / `imageAlt` | string | *(empty)* / description | Optional media |

## Behavior

Standalone cards cap their readable width at 32rem; collections remove the cap. Cards respond to their own container width, raise softly on hover, and keep heading, copy, metadata, and action in one consistent hierarchy across variants.

```html
<fr:molecule.card title="Container-aware composition" linkLabel="Inspect layout" linkHref="#layout" />
```
