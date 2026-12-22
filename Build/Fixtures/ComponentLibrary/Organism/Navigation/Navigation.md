# Navigation

The primary site navigation. On narrow containers the links collapse into a native `details` menu; once the component is at least 48rem wide the links display inline — including via the modern `::details-content` display path.

## Variants

- **Navigation** – standard bar with an action button.
- **Navigation--Centered** – brand centered above centered links.
- **Navigation--Compact** – reduced height.
- **Navigation--Floating** – detached rounded bar with elevation.
- **Navigation--Large** – taller bar with a bigger brand.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `brand` / `brandHref` | string | `Fieldnote` / `/` | Brand label and target |
| `firstLabel` / `firstHref` … `thirdLabel` / `thirdHref` | string | demo links | Three navigation links |
| `actionLabel` / `actionHref` | string | demo action | Highlighted action |
| `currentPage` | string | `home` | `home`, `product`, `principles`, or `contact` |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

The bar is a labelled `nav` landmark, the menu toggle is a real disclosure, and the current page is marked with `aria-current="page"`.

```html
<fr:organism.navigation brand="Fieldnote" currentPage="product" />
```
