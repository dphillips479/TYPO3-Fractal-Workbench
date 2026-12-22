# List

A structured list section for steps, checks, timelines, and compact topic groups. Four variants share identical arguments and marker styling.

## Variants

- **List** – plain marker list; `ordered` switches to a numbered `ol`.
- **List--Divided** – rules between items.
- **List--Inline** – compact pill chips (titles only).
- **List--Timeline** – numbered items connected by a vertical line.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `items` | array | *(three demo items)* | JSON array with `title` and `text` values |
| `ordered` | boolean | `false` | Express a meaningful sequence |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

Markers are decorative (`aria-hidden`); sequence semantics come from the underlying `ol`/`ul` element, which follows the `ordered` argument in the base and divided variants and is always ordered in the timeline.

```html
<fr:organism.list heading="A dependable delivery path" ordered="{true}" items="{steps}" />
```
