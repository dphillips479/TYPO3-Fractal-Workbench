# Portfolio

A project collection of linked cards with reserved media areas, summaries, and metadata.

## Variants

- **Portfolio** – even two-column grid in wide containers.
- **Portfolio--CaseStudy** – the first project spans the full width as a featured case study.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `items` | array | *(two demo projects)* | JSON array with `title`, `summary`, `meta`, `href`, `imageSrc`, `imageAlt` |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

Each project is one link containing the whole card, so the click target is generous while the DOM stays simple.

```html
<fr:organism.portfolio heading="Selected work" items="{projects}" />
```
