# Design system

The design-system atom emits the shared cascade layers, semantic design tokens, responsive component styles, dark theme mappings, print adjustments, and reduced-motion safeguards used by the entire library.

Every standalone component includes it by default. Page compositions include it once and pass `includeStyles="{false}"` to their nested components to avoid duplicate CSS.

## Visual direction

Calm, modern product minimalism: a warm near-neutral canvas, evergreen brand color with a copper accent, a single sans-serif type system with tight display tracking, soft layered elevation, and restrained motion.

## Semantic token contract

| Concern | Contract |
| --- | --- |
| Surfaces | `--t3f-color-canvas`, `--t3f-color-surface`, `--t3f-color-surface-raised`, `--t3f-color-surface-inverse`, `--t3f-color-surface-accent` |
| Text | `--t3f-color-text`, `--t3f-color-text-muted`, `--t3f-color-text-inverse` |
| Interaction | `--t3f-color-brand`, `--t3f-color-brand-hover`, `--t3f-color-brand-soft`, `--t3f-color-accent` |
| Feedback | `--t3f-color-success`, `--t3f-color-warning`, `--t3f-color-danger` |
| Lines and depth | `--t3f-color-border`, `--t3f-color-border-strong`, `--t3f-color-overlay`, `--t3f-color-depth`, `--t3f-color-highlight`, `--t3f-shadow-soft`, `--t3f-shadow-raised` |
| Typography | `--t3f-font-body`, `--t3f-font-display`, `--t3f-font-mono`, `--t3f-text-xs` through `--t3f-text-2xl`, `--t3f-leading-*`, `--t3f-tracking-tight` |
| Spacing | `--t3f-space-1` through `--t3f-space-9` |
| Geometry | `--t3f-radius-sm` through `--t3f-radius-xl`, `--t3f-size-hairline` |
| Focus | `--t3f-color-focus`, `--t3f-focus-width`, `--t3f-focus-offset`, `--t3f-focus-inset-offset` |
| Sizing and containers | `--t3f-size-container`, `--t3f-size-measure`, `--t3f-size-target`, component-local `--t3f-layout-width` and `--t3f-icon-size` |
| Motion | `--t3f-duration-fast`, `--t3f-duration-state`, `--t3f-duration-reduced`, `--t3f-ease-standard`, `--t3f-ease-out` |
| Stacking | `--t3f-z-sticky`, `--t3f-z-overlay` |
| Forced colors | `--t3f-color-forced-control`, `--t3f-color-forced-link` map to system colors and are used only in the active forced-colors query |
| Print | `--t3f-color-print-text`, `--t3f-color-print-surface` replace theme colors in print media |

Change a semantic token once and every component follows. Component templates contain no color, spacing, radius, shadow, or motion primitives. The only component-local inline declaration is the Icon atom's validated `--t3f-icon-size` input; it supplies a runtime value to a documented sizing token rather than bypassing the system.

Raw primitives inside this definition have one of four roles: token values, structural one-pixel geometry, intrinsic ratios/percentages, or container-query thresholds. CSS does not permit custom properties in media/container conditions, so the documented thresholds remain literal. System color keywords in forced-colors mode and `transparent`, `currentColor`, `inherit`, and `none` preserve platform semantics. New literal values require the same kind of documented reason and must never move into a component template.

## Theming

Light is the default. Dark applies through `:root[data-theme="dark"]` or a `theme-dark` class, and automatically via `prefers-color-scheme` when no explicit theme is set. Both themes keep WCAG 2.2 AA contrast for text and interactive states.

Forced-colors mode retains platform-selected control and link colors, reduced-motion mode collapses transitions and animations to `--t3f-duration-reduced`, and print mode removes navigation-only controls while using the explicit print text/surface tokens. Focus-visible styling is global, tokenized, and never removed without an equivalent visible replacement.

## Layout conventions

- `.t3f-section-shell` centers content and owns the responsive gutter; nested shells drop their padding automatically.
- `.t3f-section-header` is the single shared header pattern (eyebrow, heading, introduction) for section-level components.
- `data-layout="normal | narrow | fullwidth"` maps the TYPO3 content-element layout field to a container width.
- Components are sized by container queries on their own root, never by viewport-only breakpoints.

## Delivery and dependency boundary

`data-t3f-design-system` identifies the single shared style payload. Standalone renders contain it once; page compositions include it once and disable style emission in every nested component. The definition uses system font stacks, inline fixture artwork, native HTML/CSS behavior, and no remote font, stylesheet, image, script, or runtime dependency.
