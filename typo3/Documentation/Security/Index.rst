..  _security:

========
Security
========

TYPO3 Fractal is a development workbench, not a public content-authoring system.

* Backend routes require an authenticated, module-authorized TYPO3 backend user.
* TYPO3 route tokens protect backend side effects.
* Scenario writes are disabled by default and require the explicit environment
  flag ``TYPO3_FRACTAL_SCENARIO_WRITES=1``.
* Clients send component identifiers, never filesystem paths.
* Scenario filenames are derived from discovered templates and confined to the
  configured component root.
* Saves validate the complete document, compare revisions under a lock, and use
  an atomic same-directory replacement.
* Text nodes are escaped. Scenario strings are never evaluated as Fluid or
  trusted HTML.
* The frontend integration has no scenario endpoint, writer, or authoring UI.
* Static preview is the default. Interactive development preview requires an
  explicit profile, declared scripts, CSP, sandboxing, and constrained messages.
* Asset providers declare built files; TYPO3 Fractal never invokes a project
  build command or accepts a command from request data.
* Adapter and renderer selection comes from trusted DI and configuration, never
  HTTP fields, Site arguments, class names, services, roots, or capability
  claims.
* Public diagnostics exclude absolute paths, credentials, backend users, request
  state, browser profiles, and trusted exception causes.

Run writable mode only on a trusted development host. Do not expose the preview
content element or export endpoint as a public production feature without a
separate threat review and access-control layer.

After a scenario save, review changed ``*.scenarios.json`` files in version
control. If a save fails, the previous file remains intact; temporary files are
cleaned up.

The local diagnostics bundle is previewed before writing and has no upload or
remote destination. Review it again before sharing through a separately
authorized support channel.

Preview document isolation
--------------------------

The Fractal workbench sends a response-specific ``frame-src 'none'`` policy
to prevent an interactive preview from navigating into an unrestricted
document. The frontend content element places the workbench in its own
same-site response; it does not change the containing page's frame policy.
The Site's policy must permit that same-site frame. A signed, short-lived
ticket binds its configured endpoints to the Site, page and language.
