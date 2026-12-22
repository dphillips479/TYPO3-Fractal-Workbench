# Design-token exploration

The optional token explorer reads standardized outputs that a consumer's existing build produces. It does not define project token names, run a package manager, compile source tokens, or mutate preview assets.

## Supported inputs

`DtcgTokenParser` reads bounded UTF-8 JSON compatible with the Design Tokens Community Group 2025.10 format. It supports:

- arbitrary case-sensitive JSON token and group names allowed by the format;
- `$value`, `$type`, `$description`, `$deprecated`, and `$extensions` metadata;
- group type inheritance;
- explicit `$root` tokens;
- complete-token curly aliases such as `{Color palette.Brand Primary}`; and
- the current DTCG type vocabulary used by the explorer.

The parser recognizes `$schema` at the document root. Group `$extends` is rejected with `token.unsupported_extension` in v1 rather than being partially interpreted. Extensions and deprecation metadata are accepted for compatibility but are not presented or rewritten because the explorer is read-only. Tokens without a determinable type reject unless their complete value is an alias whose target supplies the type.

`CssCustomPropertyParser` reads bounded generated CSS and extracts declarations such as `--brand-accent: #087f79;`. The consumer supplies a stable logical source ID and theme ID; private file paths are never serialized. Exact `var(--name)` aliases inherit their target type. Other properties get a conservative display type without claiming DTCG authorship.

The official format is documented at <https://www.designtokens.org/TR/2025.10/format/>.

## Resolution and themes

Combine parsed definitions in `TokenCatalog`. An ID may appear once per theme. Catalogs are immutable, bounded, case-sensitive, and deterministically sorted.

`TokenResolver` resolves complete DTCG and CSS aliases within the requested theme, then uses a `default` theme definition when present. Missing targets, cycles, and explicit type conflicts remain visible as unresolved tokens with stable shared diagnostics:

- `token.missing_alias`;
- `token.alias_cycle`; and
- `token.alias_type_mismatch`.

Source and resolved values remain separate. `TokenPreview` emits a CSS preview only for validated colors, dimensions, or durations; composite and unknown values remain text. `TokenThemeComparator` classifies equal, changed, and missing values between two explicit themes.

## Evidence-qualified component references

`TokenUsageAnalyzer` accepts bounded static or rendered component text keyed by alias-qualified component ID. It records only exact `{token.path}` and `var(--custom-property)` matches. Every evidence item says `confidence: static` and `exhaustive: false`; absence of evidence never means absence of dynamic use.

Core does not scan arbitrary project roots. The caller chooses which already-available text to analyze, and neither sources nor filenames are retained in the result.

## Raw-value policy

Raw-value warnings are off by default. A consumer must construct `TokenAnalysisPolicy(true, [...])` with the exact CSS property names it wants checked. Only then can `token.raw_value` warnings appear. The explorer does not impose a universal design-system rule or infer a project's approved token set.

## Public-data and recovery boundary

Token values are presented as public design-system data. Credential-like strings, authenticated URLs, bearer values, and absolute private paths reject before entering the catalog. Descriptions and diagnostics use the shared public redaction boundary. Input size, nesting, token count, per-value size, source count, and metadata are bounded; malformed or ambiguous sources fail atomically.

`TokenExplorerView` is a self-contained accessible read-only page with theme/group/type/search filters, safe previews, theme comparison, qualified usage, and diagnostics. It loads no remote assets and sends no preview remotely.

To recover, disable the optional explorer or omit every token source. Existing canonical preview assets and zero-configuration one-root rendering remain unchanged.
