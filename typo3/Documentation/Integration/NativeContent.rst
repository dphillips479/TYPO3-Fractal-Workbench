.. _native-content:

Existing TYPO3 content
======================

Install the extension and its Composer dependencies, flush TYPO3 caches, sign in
to the backend, and select a page belonging to a Site in **TYPO3 Fractal**.
Choose **TYPO3 content** to inspect the installation's existing content. No
component templates or Fractal-specific Site settings are required for this
native view. The package retains its readable, empty default Fluid component
directory in Git/Composer distributions. An empty Fluid library is valid;
it does not mean that native content is missing. The two catalogues complement
each other.

Inventory and examples
----------------------

The inventory combines compiled web-request TCA content-type registrations,
classic ``list_type`` plugin registrations, and accessible, non-deleted live
``tt_content`` records. Stored but unregistered type/plugin values remain
visible. Fresh TYPO3 14 schemas without ``list_type`` are supported. Select a
content type, its plugin variant, and an existing record. Plugin variants are
separate choices, including registered variants without an example.

The view shows hidden, scheduled and expired flags, and keeps types/variants
without accessible examples visible with rendering disabled. Counts describe
the authorized inventory for the selected Site, not frontend render coverage.
Core visibility, page columns, containers, language overlays and project
rendering logic can still prevent a record from appearing. Registration alone
does not prove that a renderer or a usable example exists.

Create missing examples using TYPO3's normal editing workflow in a suitable
test environment. Fractal never writes example records, changes existing
records, enables hidden content globally or installs a replacement renderer.
Missing templates, plugins and other project dependencies remain real errors.
An unobserved record, empty output and a missing renderer are distinct states.
Core's standard ``tt_content.default`` error placeholder is explicitly diagnosed
as a missing renderer, even though the placeholder itself contains HTML.
Custom default renderers are not automatically classified as broken.

Two explicit compositions
-------------------------

**Original page composition** observes the genuine frontend page without
replacing its content selection, processors or layout. A record in a column
the page does not output remains **not observed**. This mode is the reference
for how the existing page actually composes its content.

**Isolated record with native renderer** uses a separately signed, dedicated
Core ``PAGE``/``RECORDS`` composition in a real frontend HTTP request. It selects
only the authorized record UID and delegates to the installation's original
``tt_content`` renderer. Column placement does not control this selection.
It still uses genuine TypoScript, record processors, Mask, FAL, plugins,
language handling, PageRenderer and final USER_INT/COA_INT processing. It does
not bypass parent-page access with ``dontCheckPid``.

The isolated page body is deliberately different from the original page.
Standard ``page.includeCSS``/``includeCSSLibs``/``includeJS``/``includeJSFooter``
are reused, but arbitrary page-template processors, layout wrappers, register
values and assets contributed only by the original body are not reproduced.
Components depending on those may need to be inspected in their original
placement. A rendering error is reported, not replaced by an empty template.

Explicit visibility for one request
-----------------------------------

The default is **Normal visibility**. Editors can explicitly select hidden
content, scheduled/expired content, or both. These are independent options:
a hidden future record requires both. The option is bound to the signed ticket
and changes Core's ``VisibilityAspect`` and ``PreviewAspect`` only while the
authorized real frontend request is rendered. The original aspect instances
are restored in ``finally``, including when rendering throws an exception.
Deleted records are excluded, frontend user groups are not simulated, and
Fractal does not widen Core's existing hidden-page visibility.

Visibility applies to content throughout this page request, not just to the
selected record. Page permissions, table/module access, web mounts, permitted
languages, the genuine backend session/MFA and the live-workspace restriction
continue to apply. Query parameters cannot add Core date/group/admin-panel
simulation to a Fractal ticket. Preview requests disable frontend caching and
return ``private, no-store`` responses.

Final static visual reference
-----------------------------

After rendering, the backend displays a **Final page reference** made from the
actual final page response. USER_INT/COA_INT placeholders have been resolved
by Core before this document is prepared. The static reference preserves the
page's content and class context, rather than treating a pre-processing
fragment as a finished component.

This is an opaque sandbox with no script or same-origin permissions.
Authored scripts, embedded documents, navigation and form actions are removed;
controls are disabled. A dedicated additional HTTP ``frame-src 'none'`` policy
on this parent document prevents a frame navigation from escaping its document
policy. It does not constrain the TYPO3 backend shell or unrelated frontend
pages. The reference itself makes no live network requests.

Public same-origin styles, images, responsive image candidates, fonts, media
and posters are loaded beforehand with ``credentials: omit``, no referrer and
``redirect: error``. MIME types, origin and resource limits are enforced before
embedding data URLs. Bounded data resources are decoded locally without a
network fetch or a wider connect policy. Self-contained SVG paint styles,
classes and simple local references are preserved, then rendered to a static
PNG. SVG elements and attributes are renamed to inert XML before parsing; only
allowlisted geometry and paint reach the image renderer. Active content and
external SVG resources remain excluded. Original
metadata, URL-bearing attributes and inline styles travel through an inert
server-side transport; authored markup is never attached to the backend DOM.
CSS URLs are rewritten, inline styles become nonced rules, and CSS imports and
unsupported resource functions are omitted with visible diagnostics.

Limits are 8 MiB/30,000 elements for a page, 512 resource/style descriptors,
128 unique resource requests, 2 MiB per resource, 16 MiB total resources and
eight seconds per resource. SVG has a 10,000-element/128-level limit, at most
4 megapixels per image, 16 megapixels across SVGs, and a 4,096-pixel side limit.
Embedding resources and styles has a separate 32 MiB budget. Resources requiring credentials, foreign origins,
redirects, unsupported MIME types or limits are omitted and listed as reference
differences. These gaps explicitly prevent a visual-equality claim. Scripted
widgets, active SVG, external embeds, original inline-style cascade details and
other dynamic behavior require checking the genuine frontend page.

Content hidden by a page's initial animation or reveal styles can remain
invisible when its enabling script is omitted. Nonempty source, decoded images
and successful record observation do not establish visible output. Use the
original frontend link to check that dynamic state; the static reference does
not override the site's visibility styles.

Source and complete frontend
----------------------------

The expandable **Content object output** panel remains the original observed
bytes **before final page processing**. It can contain uncached placeholders
and is not presented as final component HTML. Renderer details include the
selected modes and diagnostics. A frontend HTTP failure remains an error with
its status and content type; it is not counted as successful coverage. Core
early responses, redirects, denied access, non-HTML output and render exceptions
are distinct outcomes. Response bodies, redirect targets, cookies and exception
messages are not forwarded as diagnostics. The native protocol marker prevents
an unrelated application JSON response from being mistaken for a capture.
The authorized same-origin original-page link becomes available immediately
after ticket issuance and remains available if inspection fails. Redirects
outside the observation boundary are reported without following them.

**Open complete frontend page** opens the unchanged original page at its
conventional record anchor, using normal visibility. It remains useful for
checking complete page layout, original asset loading and dynamic behavior.
It does not silently reuse the isolated composition or hidden-content mode.
Sites on another origin require opening their own authenticated backend;
Fractal does not forward backend cookies or tickets to another origin.

Native output always declares a TYPO3 runtime requirement and
``selfContained: false``. Neither the preliminary source nor the static visual
reference is a portable native export. Existing Fluid component preview,
context editing and supported export contracts remain separate workflows.
