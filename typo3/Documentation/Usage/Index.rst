..  _usage:

=====
Usage
=====

Backend workbench
=================

#. Open the :guilabel:`TYPO3 Fractal` backend module.
#. Select a component and variant from the component navigation.
#. Use the viewport, theme, context, documentation, preview, and export tools.
#. Use :guilabel:`Status` for redacted library, renderer, capability, adapter,
   asset, collision, and result summaries. Filters operate on the selected
   library scope.
#. Use :guilabel:`First steps` to inspect every byte and digest of an optional
   sample proposal before any explicitly confirmed new-file write.
#. Use the Site, library, language, theme, and adapter-profile selectors to
   create a request-local review link. These controls never update TYPO3
   configuration or records.
#. Open :guilabel:`Editor view` for read-only adjacent guidance and
   :guilabel:`Accessibility` for source-qualified evidence and manual-review
   gaps. Neither surface provides approval, persistence, or certification.
#. If scenario writes are enabled, select or create a scenario and edit its
   structured slot outline.
#. Save the complete scenario document. A stale revision produces a conflict
   response and keeps both the local edits and current server state available for
   recovery.

Opening the module without a page selected uses installation defaults and
shows that no Site is selected. Select a Site or page to use its configuration;
the module does not silently select another Site. German product labels use the
shipped catalogue even when no German TYPO3 language pack has been installed.
An explicit light/dark review link takes priority over the viewer's saved theme.

The accessibility view shows an explicit empty state when no recorded evidence
is supplied. It does not generate passing observations on page load.

Scenario authoring
==================

Scenario slots contain ordered text and component nodes. Text is always escaped;
component nodes can reference only discovered components allowed by the slot's
colocated ``*.fractal.json`` policy. Renaming changes a scenario's visible label,
not its stable technical ID.

All authoring actions have keyboard controls. Drag and drop is not required.

Role and language entry paths
=============================

The role menu links component authors to context controls, reviewers to
documentation, integrators to status and capability evidence, and setup users to
onboarding. Product UI labels are complete in English and German. Component
names, code, authored values, and project documentation remain project data and
are not translated by the workbench.

Frontend preview
================

After adding the shipped Site Set, place the
:guilabel:`TYPO3 Fractal Preview` content element on a development page. It can
render structured preview requests and create static export output. It never
exposes scenario list, save, or authoring controls.

Static export
=============

The backend and frontend endpoints are intended for interactive development
previews and retain the same validation boundary. Each successful HTTP export
creates a fresh manifest-v2 artifact below the trusted configured base and
returns an opaque ``artifactId``. It does not return ``targetDirectory`` or an
absolute filesystem path. When no trusted profile is supplied, HTTP export uses
the ``source`` profile. The default store keeps at most 32 artifacts and removes
artifacts older than 24 hours during later successful publications; failed
writes are rolled back.

An ``artifactId`` is not a download URL. Any host download action must resolve
it below the configured artifact store and apply its own authorization. Export
does not publish files.

For a separate repeatable Standalone build, optionally export a Site
configuration snapshot and use the unified ``typo3-fractal export`` command.
The CLI compatibility behavior is unchanged: omitting ``--profile`` selects
legacy manifest v1, while an explicit ``rendered``, ``review``, or ``source``
profile selects manifest v2. This addition is not required for extension-only
preview or export.

Provider and library behavior
=============================

The workbench executes the request-local typed provider registry. Context,
value, and control providers participate in preview/inspector work. Audit and
export providers are invoked only on their explicit surfaces, never merely by
opening the workbench.

Preset-contributed libraries replace the conventional component-root default;
custom typed library providers are additive. Workspaces with multiple selected
libraries must use the native renderer. Choosing the Standalone fallback in
that state produces a visible diagnostic instead of dropping additional roots.

Multi-library scenarios
=======================

The TYPO3 scenario endpoint uses the same selected library descriptors and
component root as the preview request. In a multi-library workspace, HTTP
component IDs use the stable library ID as a prefix, for example
``design.system:atom.button``. The owning component stays local in its sidecar
file (``atom.button``); component nodes from another library remain qualified
so their identity is not lost. Unqualified nested component IDs are rejected
as ambiguous.

Scenario writes still require the existing write flag and are confined to the
already configured component root. A selected provider library outside that
root remains available for reading with ``writable: false``; selecting it does
not grant a new filesystem permission.
