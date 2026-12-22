# Accordion

A section of native disclosures with a shared header. Items are `details`/`summary` pairs, so the interaction is keyboard operable and useful without client-side code.

## Variants

- **Accordion** – divided list with a plus/minus ring indicator.
- **Accordion--Boxed** – each item on its own rounded surface; the open item is highlighted.
- **Accordion--Numbered** – items counted with leading zeros.
- **Accordion--Split** – header beside the items once the section is wide enough.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `heading` | string | demo heading | Section heading |
| `introduction` | string | demo copy | Section introduction |
| `items` | array | *(three demo items)* | JSON array with `title` and `body` values |
| `openFirst` | boolean | `true` | Open the first item initially |
| `layout` | string | `normal` | `normal`, `narrow`, or `fullwidth` |

The section provides its own shell and vertical rhythm; when composed inside a page section or the FAQ organism it drops the extra padding automatically.

```html
<fr:organism.accordion heading="Common questions" items="{faqItems}" />
```
