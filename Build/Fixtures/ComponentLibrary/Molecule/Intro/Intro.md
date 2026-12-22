# Intro

A page-opening molecule for content pages that do not need a full hero: eyebrow, one `h1`, and a display-sized lead paragraph inside the shared section shell.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `eyebrow` | string | `Introduction` | Short contextual label |
| `heading` | string | demo heading | Intro heading (`h1`) |
| `lead` | string | demo lead | Leading copy |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

Use at most one intro or hero per page so the document keeps a single `h1`.

```html
<fr:molecule.intro heading="Design tokens" lead="Every visual decision starts here." />
```
