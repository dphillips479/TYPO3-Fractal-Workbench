# Editor component guide

TYPO3's Fractal module offers an **Editor guide** beside the developer
workbench. It is a shareable, read-only reference that shows component purpose,
variants, recommended/problematic examples, content-length, image and
accessibility guidance, and an optional TYPO3 content-element label.

Guidance is optional. Place a version-1 `<Template>.editor.json` beside a
component template. Unknown fields, invalid types, and unbounded text fail
validation. Missing files produce a neutral fallback and never make component
rendering fail.

The editor guide has no scenario, template, record, or configuration write
endpoint. It does not render project records. `approvedPreviewData` describes
only an adapter/package owner's explicit approval of synthetic fixture data;
it does not authorize production content.
