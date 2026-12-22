# Privacy-preserving diagnostics bundles

`typo3-fractal diagnostics` creates a bounded support summary without collecting source files, rendered output, authored values, environment values, credentials, private paths, user/request/browser state, or command logs. It has no upload option, remote destination, HTTP client, or automatic transmission behavior.

## Preview before writing

The command is read-only by default:

```bash
typo3-fractal diagnostics --project-root /path/to/project --format json
```

The result contains the complete proposed `contents`, its byte count and `contentSha256`, the project-relative output name, privacy flags, and every omitted category. Inspect that exact content before sharing or writing it. The schema-v1 bundle includes only normalized runtime versions, non-secret configuration identifiers/counts, component counts, static graph counts, and diagnostic code/severity/scope counts.

## Explicit confirmed write

Echo the digest from the inspected preview back to a second command:

```bash
typo3-fractal diagnostics \
  --project-root /path/to/project \
  --output typo3-fractal-diagnostics.json \
  --write \
  --confirm <contentSha256> \
  --format json
```

The write succeeds only if the current exact content still has that digest. It creates one owner-readable file atomically inside an existing project directory and never overwrites an existing path. A mismatch, unsafe or external path, missing confirmation, partial stage, or promotion failure leaves no output or temporary file and preserves existing user files.

The generated file remains local. Review it again and choose your own authorized support channel if you decide to share it; TYPO3 Fractal never uploads it.

## Recovery

Delete the explicitly generated JSON file to remove the bundle. No cache, source copy, upload record, browser state, or hidden fallback is created. If a write fails, rerun the read-only preview; do not reuse an old digest because project summaries may have changed.
