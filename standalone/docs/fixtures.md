# Synthetic fixture package

`fixtures/v1/catalog.json` is the offline, versioned base catalogue for links,
local images, short/long text, empty states, English/German content,
keyboard/focus order, reduced motion, and accessibility boundaries. Entries are
qualified as `positive`, `boundary`, `empty`, or `invalid`.

Projects compose explicit data-only overrides with `FixtureCatalogue::withOverrides()`.
The returned catalogue is new; package input is never mutated and overrides
cannot create unknown fixture IDs. Fixtures declare required capabilities.
For example, `typo3.link` is excluded from a Standalone capability set and is
available only with `runtime.typo3` plus `typo3.request`.

All bundled data and assets are synthetic/local. The loader rejects remote URL
syntax and common credential fields. It performs no network access and never
loads production records.
