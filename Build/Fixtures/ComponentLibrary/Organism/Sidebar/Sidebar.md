# Sidebar

A supporting navigation panel for related resources, rendered as a labelled `aside` with a `nav` landmark.

## Variants

- **Sidebar** – title, introduction, and links with directional affordance.
- **Sidebar--Compact** – reduced padding, title and links only.
- **Sidebar--Filter** – adds a labelled search field above the links.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `id` | string | `t3f-sidebar` | Unique sidebar identifier for labelled relationships |
| `title` | string | `Explore this section` | Sidebar heading |
| `introduction` | string | demo copy | Sidebar introduction (omitted by the compact variant) |
| `items` | array | *(three demo links)* | JSON array with `label`, `href`, and `current` values |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

The current item is marked with `aria-current="page"`, and every link meets the minimum target size. Give each sidebar on a page a unique `id`; the labelled heading and optional search field derive their identifiers from it.

```html
<fr:organism.sidebar items="{sectionLinks}" />
```
