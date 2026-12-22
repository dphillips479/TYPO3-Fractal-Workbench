# Button

A navigation action atom rendered as a link with primary, secondary, and quiet tones. The label always stays visible, the optional icon is decorative, and the target is at least 44 pixels high.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `label` | string | `Explore the system` | Visible action label |
| `href` | string | `#content` | Navigation target |
| `tone` | string | `primary` | `primary`, `secondary`, or `quiet` |
| `icon` | string | `arrow-right` | Icon name, or empty to hide |
| `iconPosition` | string | `end` | `start` or `end` |
| `fullWidth` | boolean | `false` | Stretch to the available width |

## Accessibility

The icon is `aria-hidden`; meaning is carried by the label. Focus uses the shared visible focus ring. Hover, active, and forced-colors states are provided by the design system.

```html
<fr:atom.button label="Explore components" href="#components" tone="primary" />
```
