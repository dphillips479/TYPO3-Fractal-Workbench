# Homepage

A complete landing composition: skip link, navigation, split hero, feature section, card collection, editor teaser, question accordion, and footer.

It demonstrates the page conventions: the design system is included exactly once, nested components receive `includeStyles="{false}"`, the page keeps a single `h1` (from the hero), and self-contained sections are composed directly while molecules are wrapped in `t3f-page-section` bands for rhythm and surface alternation.

## Arguments

`brand`, `heading`, `body`, `primaryLabel`, `primaryHref`, and `copyright` feed the shared components; everything else uses the section defaults.
