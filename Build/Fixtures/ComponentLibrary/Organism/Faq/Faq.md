# FAQ

A question-and-answer section composed from the accordion organism inside the shared shell, with the collection surface and rhythm of the other section components.

## Variants

- **Faq** – single-column accordion with the section header.
- **Faq--Split** – aside with heading and action beside the answers.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `items` | array | *(three demo items)* | JSON array with `title` and `body` values |
| `openFirst` | boolean | `true` | Open the first answer initially |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

```html
<fr:organism.faq items="{questions}" openFirst="{false}" />
```
