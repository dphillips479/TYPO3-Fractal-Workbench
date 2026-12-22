# Security model and operational guidance

TYPO3 Fractal is an early-preview development tool that reads project-authored Fluid components and can optionally write colocated scenario JSON. Treat browser input, project metadata, static exports, and generated TYPO3 requests as separate trust boundaries.

This guide describes implemented controls, not a production-readiness claim. Do not expose the PHP built-in server with writes enabled, publish the fixture scaffold as a starter project, or deploy the fixture as a production-ready installation.

## Capability boundaries

| Surface | Preview | Static export | Scenario read | Scenario write | Template/Markdown/policy write |
| --- | --- | --- | --- | --- | --- |
| Standalone | yes | only with configured export target | yes | only with canonical root + exact write flag | never |
| Authenticated TYPO3 backend | yes | yes | yes | generated capability defaults off; fixture explicitly opts in; TYPO3 auth/token gates apply | never |
| TYPO3 frontend plugin | yes | yes | no route | no route/writer | never |

Static export writes generated artifacts below a separate target directory. It does not broaden scenario capability and never writes source templates, documentation, policies, or scenarios.

## Safe scenario data

Persisted nodes are limited to:

- `text`, escaped as text by the structured renderer;
- `component`, resolved from the discovered catalog and rendered through Fluid component/slot mechanisms.

Arbitrary HTML and Fluid fragment node types are rejected. Unknown fields, undeclared arguments/slots, invalid argument types, unknown/disallowed children, unresolved policy references, cycles, depth/node/text/file overages, and component/filename mismatches fail before render or save.

Legacy string slots are accepted only by preview/export compatibility. They are not accepted as scenario nodes and produce `legacy_string_slots` deprecation metadata.

## Standalone write gate

Scenario reads use the discovered component root. Mutation requires both:

```text
TYPO3_FRACTAL_SCENARIO_ROOT=<existing canonical root containing the templates>
TYPO3_FRACTAL_SCENARIO_WRITES=1
```

Any other flag value or a missing root leaves the writer disabled. An existing root that does not contain the selected discovered template can create a nominal write capability, but the per-component confinement check returns `scenario_forbidden` instead of writing. Set the capability only for a trusted loopback development process and a version-controlled working tree.

The request selects a discovered component identifier, never a filename. The writer:

1. resolves the component from the complete discovered catalog;
2. derives the colocated `*.scenarios.json` path server-side;
3. canonicalizes the configured root and existing parent;
4. rejects NULs, filesystem root, traversal/root escapes, unsafe extensions, symlink targets/locks, non-regular targets, and changed lock inodes;
5. acquires an exclusive same-directory lock;
6. rereads current exact bytes and compares the SHA-256 revision;
7. validates and normalizes the complete document while locked;
8. writes a restrictive same-directory temporary file, flushes it, preserves stricter existing mode, and atomically renames it;
9. cleans temporary state and keeps the previous file on failure.

Version 1 has no delete operation.

## HTTP defenses

The standalone scenario endpoint accepts only one exact `component` query parameter and only `GET` or `PUT`:

- `PUT` requires `Content-Type: application/json` (parameters such as `charset` are accepted);
- the 1 MiB body limit is checked before JSON decoding;
- the envelope requires exactly `expectedRevision` and `document`;
- revisions are `null` for create or lowercase `sha256:<64 hex>` for update;
- contract failures return `422 scenario_validation_failed` with stable violation codes and JSON Pointer paths;
- stale writes return `409 scenario_conflict` and current state;
- disabled/forbidden writes return `403` without modifying the source;
- unexpected failures return generic client messages rather than leaking implementation detail.

The browser UI is not an authorization layer. Direct endpoint denials are tested independently of hidden/disabled controls.

## TYPO3 backend boundary

Generated backend modules use `access = user`, signed module route URIs, authenticated backend sessions, route method constraints, and TYPO3 request-token validation for side-effect requests. The generated adapter's `scenarioWritesEnabled` option defaults to `false`. Only an explicit generator opt-in constructs an enabled writer against the known extension component root.

The project fixture opts in solely to exercise authorized save/reload/conflict behavior. Do not treat its generated controller as a production default.

The extension README browser is separately restricted to backend administrators. Backend inline scripts/styles consume TYPO3 CSP nonces. Authentication failures, missing/invalid request tokens, read-only generator output, and non-admin documentation access are retained as negative evidence.

## TYPO3 frontend boundary

Frontend read-only behavior is structural, not just visual. Generated frontend source and live routes contain no `ComponentScenarioHttpEndpoint`, `ScenarioRepository`, `ScenarioWriter`, scenario URI/type number/configuration, or authoring controls. Direct scenario-shaped requests are non-routable; mutation-shaped requests to preview/export are rejected by method handling and leave canonical scenario bytes unchanged.

## Documentation and preview isolation

- Component and extension Markdown passes through the conservative renderer; raw HTML and unsafe links are not executed.
- Preview output is displayed in the workbench's isolated preview surface.
- Context instrumentation identifies one property on one rendered component instance; repeated identifiers/values do not authorize broader mutation.
- Fixture assets have no remote runtime dependency, and browser evidence records unexpected external requests/runtime failures.

Consumers of exported Markdown must apply their own safe renderer. Static export packages from untrusted sources require normalized root-confined path resolution as described in `docs/static-export-consumer.md`.

## Secrets and evidence

Do not commit or retain:

- backend credentials, cookies, request tokens, signed URLs, or browser profiles;
- raw server logs or mutable fixture databases;
- ignored DDEV state;
- private absolute filesystem paths;
- scenario payloads containing secrets.

Repository evidence keeps only sanitized result JSON, summaries, and inspected screenshots. Scenario text is project content and should never be used for credentials or sensitive configuration.

## Recovery and rollback

- Validation failure: fix the stable violation path; no file was replaced.
- Conflict: reload the supplied current document/revision, reconcile deliberately, and retry; never force silent overwrite.
- Filesystem/write failure: verify directory ownership/free space and that targets/locks are regular non-symlink files; the prior scenario remains authoritative.
- Unwanted successful scenario edit: use normal version-control restore/revert for the exact `*.scenarios.json` file and rerun discovery/tests.
- Capability exposure: stop the server, remove the write flag/root from process configuration, and restart read-only.
- Product rollback: revert code and generated fixture output together; never retain documentation that claims rolled-back behavior.

## Early-preview deployment warning

Passing repository gates does not make this a hardened multi-user production service. Before any production use, perform deployment-specific authentication/authorization, reverse-proxy, TLS, CSP, filesystem ownership, isolation, logging/redaction, backup, dependency, abuse/rate-limit, and threat-model review.
