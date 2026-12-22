# Accessibility review workspace

TYPO3's Fractal module includes a dedicated **Accessibility** view grouped by
keyboard, focus, contrast, motion, zoom, semantics, and screen-reader notes.
Filters expose failed, unreviewed, automated-only, and manually confirmed
evidence using ordinary links, so the workflow remains keyboard and zoom
friendly without a mouse.

Automated and manual observations are different data sources and qualifiers.
Every record includes tool/version, browser, component, scenario, profile,
timestamp, and evidence qualifier. The workspace deliberately has no total
pass/fail score: automation identifies evidence but cannot establish complete
accessibility or certification.

The default TYPO3 module has no recorded-evidence provider. It displays **No
recorded evidence for this installation**, with no fabricated passing records
or request-time timestamps. A host integration can construct
`AccessibilityWorkspace` from validated `AccessibilityEvidence` records and
pass it to `AccessibilityReviewPage`. An empty filtered result is distinct from
an installation that has no records. The shipped view does not load arbitrary
files, import CI reports automatically, or expose a review-write endpoint.
