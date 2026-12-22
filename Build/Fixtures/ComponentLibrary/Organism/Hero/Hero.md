# Hero

The page-opening organism. Eight variants range from full-bleed image treatments to compact and text-only compositions, all declaring the same arguments so a CMS record can switch presentation freely.

## Variants

- **Hero** – split: content beside portrait media.
- **Hero--Centered** – centered content above wide media.
- **Hero--Compact** – short banner with actions beside the copy.
- **Hero--Editorial** – oversized display heading with bottom-aligned media.
- **Hero--FullBleed** – content over darkened cover media on an inverse surface.
- **Hero--ImageRight** – elevated rounded media beside content.
- **Hero--NoImage** – centered text-only opening.
- **Hero--Spotlight** – inverse surface with shaped media.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `eyebrow` | string | demo label | Short contextual label |
| `heading` | string | demo heading | Primary heading (`h1`) |
| `body` | string | demo copy | Supporting copy |
| `primaryLabel` / `primaryHref` | string | demo action | Primary action |
| `secondaryLabel` / `secondaryHref` | string | demo action | Secondary action |
| `imageSrc` / `imageAlt` | string | *(empty)* / description | Optional media |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

The mobile source order always places heading and actions before media, each variant keeps exactly one `h1`, media dimensions are reserved through aspect ratios, and column changes come from container queries on the hero itself. Inverse variants restyle the secondary button for contrast.

```html
<fr:organism.hero heading="Build pages from deliberate parts." primaryLabel="Explore" primaryHref="#components" />
```
