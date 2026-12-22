# Modal

A native `dialog` organism driven by invoker commands (`commandfor`/`command`) — no custom JavaScript. The styleguide preview shows the dialog open by default with a trigger button on a stage.

## Variants

- **Modal** – centered dialog with header, body, and footer actions.
- **Modal--Alert** – compact centered confirmation without a close icon.
- **Modal--Drawer** – full-height panel sliding in from the inline end.

## Arguments

| Name | Type | Default | Purpose |
| --- | --- | --- | --- |
| `id` | string | `t3f-modal-default` | Unique dialog identifier |
| `title` | string | demo title | Dialog heading |
| `body` | string | demo copy | Dialog content |
| `primaryLabel` / `primaryHref` | string | demo action | Primary action |
| `secondaryLabel` | string | `Not now` | Dismiss action label |
| `open` | boolean | `true` | Show the dialog in the preview |

The dialog is labelled and described through `aria-labelledby`/`aria-describedby`, the backdrop uses the overlay token, and native `dialog` behavior provides focus containment and Escape dismissal. The trigger follows the dialog in source order: closed dialogs are skipped, while the open styleguide preview begins keyboard traversal inside the dialog.

```html
<fr:organism.modal id="save-dialog" title="Save this component set?" open="{false}" />
```
