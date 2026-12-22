# Targeted file watching

TYPO3 Fractal exposes an optional, read-only watch contract for development tooling. `serve` behaves exactly as before unless `--watch` is selected:

```shell
typo3-fractal serve --project-root . --watch --dry-run --format json
```

The command reports the normalized rules and initial snapshot. It does not start a filesystem utility, project build command, or network client. Without `--watch`, manual refresh and the existing fixed loopback PHP server remain the zero-configuration fallback.

## Refresh behavior

`WatchSession::poll()` is scheduled by the embedding local workbench. Each poll takes a bounded snapshot and returns a schema-versioned `RefreshPlan`:

- template or metadata changes target the qualified component and its known transitive dependants;
- template/metadata add, remove, or unambiguous rename requests component rediscovery;
- configuration changes request configuration reload and rediscovery;
- asset changes return only the changed project-relative asset paths;
- duplicate-content moves remain separate add/remove events because the rename would be ambiguous;
- symlinks are never followed, paths are project-relative, and file count/size limits fail visibly.

Dirty scenario drafts are never replaced. Every dirty component is listed under `preservedDrafts`; an affected dirty component also appears in `conflictedDrafts` so the UI can offer an explicit reload/keep decision. After TYPO3 Fractal saves a file, the embedding code may record one path-and-digest receipt. Only the next matching change before expiry is suppressed. A different digest, replay, rename, removal, or expired receipt remains visible.

## External build readiness protocol

An external asset builder may atomically write a project-local JSON status file. TYPO3 Fractal only reads it when explicitly selected:

```shell
typo3-fractal serve --watch --build-status var/fractal-build.json --dry-run --format json
```

Protocol version 1 is a strict JSON object:

```json
{
  "schemaVersion": 1,
  "state": "ready",
  "revision": "vite:42",
  "changedAssets": ["public/assets/app.css"],
  "message": "Build ready"
}
```

`state` is one of `starting`, `ready`, `degraded`, or `failed`. `revision` is a bounded opaque identifier. `changedAssets` contains normalized project-relative paths, and `message` is optional bounded display text. Unknown fields, versions, states, absolute/traversing paths, symlinks, oversized documents, and malformed JSON are rejected with stable `watch.*` diagnostics. No field accepts a command, URL, credentials, HTML, or environment data.

The producer owns its build lifecycle. TYPO3 Fractal never starts, stops, restarts, or contacts it. If the status file is unavailable, correct the producer/status path or omit `--build-status`; there is no hidden fallback.
