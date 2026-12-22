# Static review application

The optional review application packages rendered component states for designers, developers, accessibility reviewers, and release stakeholders. It is a static, read-only artifact: it has no mutation endpoint, login claim, backend request state, source execution, remote dependency, deployment action, or publication status.

## Preparing the catalogue

Use the manifest-v2 `review` export profile as the reproducible source for rendered files, public contracts, asset provenance, backend/capability digests, and documentation. Resolve desired scenario/profile combinations with the profile matrix, then add portable lifecycle metadata and normalized audit summaries where available. Convert each rendered combination to a `ReviewPreview` and each qualified component to a `ReviewComponent`.

Every preview declares an exact scenario, profile, theme, and viewport. A component may not contain two previews with the same scenario/theme/viewport tuple. The static app never substitutes a nearby combination: an unavailable tuple is shown as unavailable so review fidelity remains honest.

Structured contract, lifecycle, quality, and provenance values are bounded public JSON. Absolute/private paths, credential-like text, invalid identifiers, unbounded documents, duplicate components/previews, ambiguous combinations, and unsupported values fail before output. Rendered preview HTML is copied to its own file and is excluded from embedded catalogue/report state.

## Building

```php
use Typo3Fractal\Review\ReviewAppBuilder;
use Typo3Fractal\Review\ReviewCatalogue;

$result = (new ReviewAppBuilder())->build(
    targetDirectory: __DIR__ . '/build/component-review',
    catalogue: $catalogue,
);
```

The target parent must already exist. Generation happens in a sibling staging directory; required files and digests are verified before an atomic rename. A non-empty target is never replaced unless `replaceExisting: true` is explicit. Failed writes remove staging data and preserve prior output.

The bundle contains:

- `index.html`: accessible navigation/search, exact scenario/theme/viewport controls, sandboxed preview, and contract/lifecycle/quality/provenance panels;
- `review-data.json`: schema-v1 public catalogue state;
- `review-report.json`: downloadable schema-v1 structured report with catalogue digest and lifecycle/quality summaries;
- `previews/**`: deterministic rendered documents displayed in iframes with an empty sandbox token set.

All navigation and selection runs locally. The app makes only relative GET requests to its own preview files and contains no form, fetch/XHR client, analytics, external font, CDN, or mutation method.

## Distribution and recovery

Building a review artifact does not deploy or publish it. Distribute it only through an independently authorized workflow. To roll back, remove the generated review directory and retain the underlying `review` profile export and evidence inputs; no project source or server state is changed by the app.
