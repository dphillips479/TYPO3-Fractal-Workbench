..  _diagnostics:

===========
Diagnostics
===========

The capability dashboard presents redacted runtime versions, renderer and
security mode, libraries and health, namespaces, adapters, assets, collisions,
and recent local operation results. It excludes component roots, credentials,
backend users, request state, factories, services, and trusted exception causes.

The extension UI and TYPO3 commands are sufficient for extension-only use. If a
separate Standalone validation job is desired, its optional unified CLI offers
repeatable checks:

..  code-block:: bash

    vendor/bin/typo3-fractal doctor --project-root . --adapters --format json
    vendor/bin/typo3-fractal validate --project-root . --format sarif
    vendor/bin/typo3-fractal diagnostics --project-root . --format json

The diagnostics command is read-only by default and shows the exact proposed
schema-v1 local support summary plus its digest. A file write requires the same
digest through ``--write --confirm``. Source, content, values, and private state
are omitted, existing files are not overwritten, failed stages are removed, and
no upload or remote destination exists.

When asking for support, prefer diagnostic codes and the reviewed local bundle.
Do not attach TYPO3 logs, browser profiles, database dumps, environment files,
cookies, session data, or backend-user records unless a separate authorized
process explicitly requires and protects them.
