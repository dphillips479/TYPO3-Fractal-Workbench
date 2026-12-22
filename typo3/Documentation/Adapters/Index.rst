..  _adapters:

========
Adapters
========

Adapter API v1 is shared with the standalone package. TYPO3 registers narrow
specialist providers as private services with ``AsTypo3FractalAdapter`` or the
``typo3_fractal.adapter`` tag. Supported providers contribute component
libraries, context values, inspector controls, preview assets, exports, audits,
or usage evidence through immutable typed contracts.

Descriptors declare requirements, provisions, ordering, replacement, cache, and
access metadata. Registry compilation rejects ambiguity, duplicate IDs, cycles,
invalid replacements, and last-registration-wins behavior. An unavailable
adapter remains visible with remediation and never silently changes rendering
fidelity.

Reusable Composer packages may also declare a zero-argument standalone factory
through trusted Composer metadata. Classic/TER installations receive the shared
contracts and prepared dependency autoloader in the release artifact, but do not
perform runtime Composer metadata discovery. Test standalone, TYPO3 13.4, TYPO3
14.x, and Classic claims independently.

Site and page settings and HTTP fields are not adapter registries. Never place
PHP class names, services, roots, commands, credentials, or capabilities in
untrusted request data.

Native preview argument bindings
================================

Projects that need genuine CMS-owned values can optionally implement
``DPhillips\Typo3Fractal\Renderer\NativePreviewArgumentResolverFactoryInterface``
and register the service alias ``typo3_fractal.preview_argument_resolver_factory``.
The factory receives the exact server request, resolved configuration and component
definitions, including qualified workspace identities. It creates a fresh
``Typo3Fractal\Renderer\PortableArgumentResolverInterface`` for that preparation.

..  code-block:: yaml

    services:
      typo3_fractal.preview_argument_resolver_factory:
        alias: Vendor\Site\Preview\ArgumentResolverFactory

``resolve(componentIdentifier, arguments)`` runs after the portable instance
inventory has been captured. Use it to select server-approved native values from
explicit synthetic fixture IDs through your actual application services.
``portable(arguments)`` reverses only objects produced by that resolver, using
their identities, before nested instance inspection. Both directions must retain
array/object shapes, bound recursive traversal and reject unknown fixture IDs.
Never serialize native objects or derive classes, service names or private paths
from request data.

Built-in file/link materialization runs before the project resolver; reversal
runs in the opposite order. The built-in resolver clones real FAL values per
selection, so aliases of the same physical file keep distinct portable IDs.
Without the optional service, existing built-in behavior is unchanged.

This seam does not make an unknown application FQCN into an editable portable
argument type, relax data-only ContextProvider contributions, or simulate a
ContentArea/record service. Preserve an appropriate portable argument contract
and obtain CMS-owned values through real native processing. Standalone rendering
of those services still needs a deliberately portable presentation input or a
separate supported renderer integration.

Renderer preparation starts from the configuration resolver's source settings.
The returned prepared configuration includes materialized provider-library IDs
for inspection and portable snapshots. Re-resolve the source settings for a new
preparation; do not feed that runtime inventory back as an additive source layer.
