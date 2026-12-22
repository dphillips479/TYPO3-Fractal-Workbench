# Table of contents

An in-page navigation organism listing the sections of the current document as an ordered list inside a labelled `nav` landmark.

## Variants

- **Toc** – bordered panel with a brand accent edge.
- **Toc--Compact** – single horizontal row between rules.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `id` | string | `t3f-toc` | Unique table-of-contents identifier |
| `title` | string | `On this page` | Table of contents heading |
| `items` | array | *(three demo entries)* | JSON array with `label` and `href` values |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

Give each table of contents on a page a unique `id`; its labelled navigation relationship derives the heading identifier from it.

```html
<fr:organism.toc items="{sections}" />
```
