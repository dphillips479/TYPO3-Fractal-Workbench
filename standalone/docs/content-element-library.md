# Atomic content element library

The fixture styleguide contains 92 Fluid templates organized as four atoms, fifteen molecules, seventy organisms, and three page compositions. It replaces the earlier badge, alert, profile-card, and feature-grid demo set.

## Product boundary

This library is repository-only fixture, demonstration, accessibility, and regression content. It is not a bundled installation default and is not a separately published starter package. Product code must work with arbitrary consumer component roots and must not depend on fixture identifiers, categories, styles, or scenario data.

Selected fixture families may receive colocated slot-policy and scenario files to exercise the authoring milestone. Those files remain test fixtures under the same boundary.

## Naming convention

Each family uses one PascalCase directory and default template. Variants sit beside it with a descriptive PascalCase suffix:

```text
Category/ComponentName/
├── ComponentName.fluid.html
├── ComponentName--VariantName.fluid.html
└── ComponentName.md
```

Discovery exposes these files as camelCase identifiers such as `organism.hero` and `organism.hero--fullBleed`. CSS uses the `t3f-` prefix and BEM-style element names.

Every variant in a family declares the same Fluid arguments in the same order, with matching types, defaults, and descriptions. `ContentElementLibraryTest` enforces this contract.

## Families

| Layer | Family | Templates |
| --- | --- | ---: |
| Atom | Button, DesignSystem, Icon, Media | 4 |
| Molecule | AccordionItem, Card, FormField, Intro, Pagination, Teaser | 15 |
| Organism | Accordion, CardCarousel, CardGrid, CardList, Cards, Contact, Faq, FeatureSection, Footer, Form, Hero, Layout, List, Modal, Navigation, Newsletter, Portfolio, Pricing, Sidebar, Table, Tabs, Testimonials, Toc | 70 |
| Page | Homepage, ProductPage, ContactPage | 3 |

The Hero family has eight templates, ranging from full-bleed and spotlight compositions to compact and image-free layouts. Teasers, features, cards, navigation, footers, accordions, dialogs, tabs, tables, and lists provide multiple layout treatments while retaining their family data contracts.

### Complete family and variant inventory

| Layer | Family | Default and variants |
| --- | --- | --- |
| Atom | Button | Default |
| Atom | DesignSystem | Default |
| Atom | Icon | Default |
| Atom | Media | Default |
| Molecule | AccordionItem | Default |
| Molecule | Card | Default, Editorial, Horizontal, Minimal, Product |
| Molecule | FormField | Default |
| Molecule | Intro | Default |
| Molecule | Pagination | Default, Compact |
| Molecule | Teaser | Default, Centered, Minimal, Offset, Overlay |
| Organism | Accordion | Default, Boxed, Numbered, Split |
| Organism | CardCarousel | Default, Featured |
| Organism | CardGrid | Default |
| Organism | CardList | Default |
| Organism | Cards | Default, Bento, List, Minimal, Scroll |
| Organism | Contact | Default, Split |
| Organism | Faq | Default, Split |
| Organism | FeatureSection | Default, Centered, ImageLeft, NoImage, Panel |
| Organism | Footer | Default, Centered, Compact, Editorial |
| Organism | Form | Default, Compact, Split |
| Organism | Hero | Default, Centered, Compact, Editorial, FullBleed, ImageRight, NoImage, Spotlight |
| Organism | Layout | Default, Sidebar, Split |
| Organism | List | Default, Divided, Inline, Timeline |
| Organism | Modal | Default, Alert, Drawer |
| Organism | Navigation | Default, Centered, Compact, Floating, Large |
| Organism | Newsletter | Default, Inline |
| Organism | Portfolio | Default, CaseStudy |
| Organism | Pricing | Default, Comparison |
| Organism | Sidebar | Default, Compact, Filter |
| Organism | Table | Default, Striped |
| Organism | Tabs | Default, Boxed, Vertical |
| Organism | Testimonials | Default, Spotlight |
| Organism | Toc | Default, Compact |
| Page | ContactPage | Default |
| Page | Homepage | Default |
| Page | ProductPage | Default |

### Foundation audit

The 2026-08-11 foundation inventory found 92 templates and 92 adjacent Markdown documents: four atoms, fifteen molecule templates, seventy organism templates, and three pages. Every listed variant participates in the signature-drift test. The only inline style outside the design-system definition is Icon's exact `--t3f-icon-size: {size}` assignment, which is a documented runtime value for a semantic sizing token. No template owns a color, spacing, radius, shadow, or motion primitive and no remote stylesheet, font, image, script, or runtime is present.

This freezes the shared contract. The subsequent atom/molecule, organism, page, and final reviewer-then-writer audits inspected every family for differentiation, interactive semantics, responsive behavior, caller-controlled identifiers, and documentation accuracy. The final current-tree catalog passes all 276 checks across the three matrices below; all 36 default-family representatives pass 108 scoped keyboard checks and have directly inspected screenshots in each matrix.

## Styling and theming

`Atom/DesignSystem` owns the shared CSS:

- semantic custom properties for color, typography, spacing, radii, elevation, motion, and sizing;
- light and dark token mappings, applied through an explicit `data-theme`/`theme-*` selector or automatically via `prefers-color-scheme`;
- one shared `t3f-section-shell` container/gutter system and one `t3f-section-header` pattern for section-level components;
- mobile-first base layouts enhanced with named container queries;
- Grid and Flexbox compositions;
- consistent focus-visible, forced-color, print, and reduced-motion behavior;
- no remote font, image, or JavaScript dependency.

The token contract also owns focus width/offset, control target size, container/measure sizing, forced-colors system mappings, reduced-motion duration, and print text/surface colors. Literal primitives are confined to the design-system definition and documented there as token values, structural geometry, intrinsic ratios, or query thresholds.

Standalone component previews include this atom by default through the `includeStyles` argument. Page templates load it once and pass `includeStyles="{false}"` to nested components, avoiding duplicate CSS in composed output.

## Accessibility and performance

Components use native HTML before custom behavior:

- navigation uses `details` and `summary` for its narrow-screen menu;
- accordions compose native disclosure elements;
- dialogs use `dialog` and declarative button commands;
- tab switchers use a radio group with native arrow-key behavior;
- forms keep visible labels, helper text, validation recovery, consent, and live status;
- tables retain captions and scoped headers inside a named overflow region;
- pages contain a skip link, clear landmarks, and one primary heading.

The media atom reserves aspect ratio, uses lazy loading and asynchronous decoding, and provides an offline-safe inline illustration when no image URL is supplied. Composed pages contain one shared style payload and no client-side component library.

The implemented structured composer preserves keyboard operation, visible focus, meaningful labels, validation recovery, and preview isolation. Its explicit move up/down/indent/outdent controls provide non-pointer reordering; it is an outline rather than a drag-and-drop canvas.

## Scenario fixture coverage

`Organism/Layout/` contains the canonical repository examples for exact default/variant scenario lookup, default-policy inheritance, variant policy override, stable technical IDs, ordered escaped text, and allowed nested components. These JSON files exercise product behavior but remain fixture data. See [scenario and slot-policy authoring](scenarios.md).

See the [public demo build](../../README.md).
