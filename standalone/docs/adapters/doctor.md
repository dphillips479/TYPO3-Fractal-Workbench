# Adapter doctor manifest

Every scaffold includes typo3-fractal.adapter.json, a non-secret local manifest for doctor integration. Schema version 1 records:

- adapter API version, stable bundle ID, kind, and Composer package;
- standalone factory and Composer metadata fragment;
- optional TYPO3 registration file;
- PHP/TYPO3/Classic compatibility claims;
- the checks required for autoload, API, project-plan or descriptor, factory, and private-service registration.

The scaffold command reports the manifest path in dry-run and write results. A doctor consumer should validate the manifest before loading a factory, compare Adapter API versions, verify declared relative files and autoloadability, compile the descriptor under the selected runtime capabilities, and report Classic metadata-discovery limits. It must redact absolute paths and chained errors.

The manifest never enables an adapter and is never accepted from HTTP. Activation remains in trusted project configuration or TYPO3 Site Settings. Deleting a scaffold or disabling its stable bundle leaves no cache or fallback; Composer metadata must be regenerated after package changes.
