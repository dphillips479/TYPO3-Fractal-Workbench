# Media

A responsive media atom that reserves layout space with an aspect ratio and renders either a real image or a token-driven abstract illustration when no source is provided.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `src` | string | *(empty)* | Image URL; the inline illustration is used when empty |
| `alt` | string | `Abstract layered landscape illustration` | Alternative text; leave empty for decorative media |
| `aspect` | string | `landscape` | `landscape`, `portrait`, `square`, or `wide` |
| `loading` | string | `lazy` | `lazy` or `eager` |

## Accessibility

An informative fallback illustration uses `role="img"` with the given label. When `alt` is empty the fallback becomes `aria-hidden`, and an empty `alt` on a real image marks it decorative. Aspect ratios prevent layout shift while images load.

```html
<fr:atom.media src="/assets/team.jpg" alt="The team reviewing components" aspect="wide" />
```
