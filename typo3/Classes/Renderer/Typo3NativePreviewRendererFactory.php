<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Renderer;

use DPhillips\Typo3Fractal\Adapter\Typo3AdapterRegistry;
use DPhillips\Typo3Fractal\Security\Typo3PreviewPolicy;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Page\AssetCollector;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Adapter\Provider\AssetRequest;
use Typo3Fractal\Adapter\Provider\ComponentLibraryProviderInterface;
use Typo3Fractal\Adapter\Provider\PreviewAssetProviderInterface;
use Typo3Fractal\Adapter\Provider\ProviderKind;
use Typo3Fractal\Adapter\Runtime\CompiledAdapterRuntime;
use Typo3Fractal\Asset\AssetResolver;
use Typo3Fractal\Asset\SimpleJsonManifestAssetProvider;
use Typo3Fractal\Component\ComponentLibraryDescriptor;
use Typo3Fractal\Component\MultiLibraryComponentCollection;
use Typo3Fractal\Component\StandaloneComponentCollection;
use Typo3Fractal\Configuration\ResolvedFractalConfiguration;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use Typo3Fractal\Preview\ComponentPreviewRenderer;

final readonly class Typo3NativePreviewRendererFactory
{
    public function __construct(
        private ViewFactoryInterface $viewFactory,
        private AssetCollector $assetCollector,
        private Typo3AdapterRegistry $adapterRegistry,
        private \DPhillips\Typo3Fractal\Configuration\Typo3FractalConfigurationResolver $configurationResolver,
        private ?\TYPO3\CMS\Extbase\Service\ImageService $imageService = null,
        private ?NativePreviewArgumentResolverFactoryInterface $projectArgumentResolvers = null,
    ) {}

    /** @param list<\Typo3Fractal\Component\ComponentDefinition> $components */
    private function fixtureResolver(ServerRequestInterface $request, ResolvedFractalConfiguration $configuration, array $components): \Typo3Fractal\Renderer\PortableArgumentResolverInterface
    {
        $files = $configuration->effective->viewHelpers['files'] ?? [];
        if ($this->imageService === null && $files !== []) {
            throw new \RuntimeException('Portable media fixtures require the TYPO3 ImageService.');
        }
        $builtIn = new PortableFixtureResolver($this->imageService, $files, $components);
        if ($this->projectArgumentResolvers === null) {
            return $builtIn;
        }
        return new \Typo3Fractal\Renderer\CompositePortableArgumentResolver([
            $builtIn, $this->projectArgumentResolvers->create($request, $configuration, $components),
        ]);
    }

    public function forRequest(
        ServerRequestInterface $request,
        Typo3PreviewPolicy $previewPolicy,
        ?ResolvedFractalConfiguration $configuration = null,
    ): ComponentPreviewRenderer {
        return $this->prepare($request, $previewPolicy, $configuration ?? $this->configurationResolver->resolve($request))->renderer;
    }

    public function prepare(
        ServerRequestInterface $request,
        Typo3PreviewPolicy $previewPolicy,
        ResolvedFractalConfiguration $configuration,
    ): PreparedTypo3Preview {
        try {
            $registry = $this->adapterRegistry->compile($request, $configuration->effective->adapterSelection);
            $context = $this->adapterRegistry->context($request);
            $libraries = [];
            $assetProviders = [];
            foreach ($registry->registrations as $registration) {
                if ($registration->adapter instanceof PreviewAssetProviderInterface) {
                    if ($previewPolicy->allowsProvider($registration->descriptor->id)) {
                        $assetProviders[] = $registration->adapter;
                    }
                }
                if (!$registration->adapter instanceof ComponentLibraryProviderInterface) {
                    continue;
                }
                foreach ($registration->adapter->libraries($context) as $library) {
                    if (!$library instanceof ComponentLibraryDescriptor) {
                        throw new \InvalidArgumentException('Library adapters must return immutable descriptors.');
                    }
                    $libraries[] = $library;
                }
            }
            // The conventional default is supplied by the built-in provider.
            // Explicit preset libraries are additive and use the same descriptors
            // as discovery, native rendering and exports.
            $explicitLibraryRoots = [];
            if (!isset($configuration->effective->libraries['default'])
                && $configuration->effective->provenance->sourceFor('/libraries/default/paths/excludeTemplates') === 'runtime.library-partition'
            ) {
                // The resolver proved this conventional library empty after
                // partitioning. Do not recreate it from global Core defaults.
                $libraries = array_values(array_filter($libraries, static fn(ComponentLibraryDescriptor $library): bool => $library->id !== 'typo3.components'));
            }
            foreach ($configuration->effective->libraries as $id => $configuredLibrary) {
                $configured = ComponentLibraryDescriptor::fromConfiguration($configuredLibrary);
                if ($id !== 'default') {
                    array_push($explicitLibraryRoots, ...$configured->templateRootPaths, ...$configured->partialRootPaths, ...$configured->layoutRootPaths);
                }
                if ($id === 'default' && $libraries !== []) {
                    // A selected registered collection is already present on
                    // Core 14. Reuse it once; do not create a second alias by
                    // rebasing the conventional Fractal collection onto it.
                    $registeredIndex = null;
                    foreach ($libraries as $index => $library) {
                        if ($library->id !== 'typo3.components' && $library->source->type === \Typo3Fractal\Component\ComponentLibrarySource::TYPO3_COMPILED_CONFIGURATION && $library->alias === $configured->alias
                            && $library->templateRootPaths === $configured->templateRootPaths) {
                            if ($registeredIndex !== null) {
                                throw new \InvalidArgumentException('The selected component collection is registered more than once.');
                            }
                            $registeredIndex = $index;
                        }
                    }
                    if ($registeredIndex !== null) {
                        $registered = $libraries[$registeredIndex];
                        $libraries[$registeredIndex] = new ComponentLibraryDescriptor(
                            $registered->id,
                            $configured->alias,
                            $configured->templateRootPaths,
                            $configured->partialRootPaths ?: $registered->partialRootPaths,
                            $configured->layoutRootPaths ?: $registered->layoutRootPaths,
                            [...$registered->namespaces, ...$configured->namespaces],
                            $registered->source,
                            $configured->discoveryPolicy,
                            array_values(array_unique([...$configured->allowedRootPaths, ...($registered->allowedRootPaths ?: [...$registered->templateRootPaths, ...$registered->partialRootPaths, ...$registered->layoutRootPaths])])),
                            $configured->excludedTemplateRootPaths,
                        );
                        $libraries = array_values(array_filter($libraries, static fn(ComponentLibraryDescriptor $library): bool => $library->id !== 'typo3.components'));
                        continue;
                    }
                    foreach ($libraries as $index => $library) {
                        if ($library->id === 'typo3.components') {
                            $libraries[$index] = new ComponentLibraryDescriptor(
                                $library->id,
                                $configured->alias,
                                $configured->templateRootPaths,
                                $configured->partialRootPaths ?: $library->partialRootPaths,
                                $configured->layoutRootPaths ?: $library->layoutRootPaths,
                                [...$library->namespaces, ...$configured->namespaces],
                                $configured->source,
                                $configured->discoveryPolicy,
                                array_values(array_unique([...$configured->allowedRootPaths, ...($library->allowedRootPaths ?: [...$library->templateRootPaths, ...$library->partialRootPaths, ...$library->layoutRootPaths])])),
                                $configured->excludedTemplateRootPaths,
                            );
                        }
                    }
                    continue;
                }
                $libraries[] = $configured;
            }
            // Explicit child libraries own their subtrees. Retain every other
            // conventional component, with its original local identifier.
            foreach ($libraries as $index => $library) {
                if ($library->id !== 'typo3.components' || $explicitLibraryRoots === []) {
                    continue;
                }
                $excluded = $library->excludedTemplateRootPaths;
                foreach ($explicitLibraryRoots as $childRoot) {
                    foreach ($library->templateRootPaths as $parentRoot) {
                        if (str_starts_with($childRoot, $parentRoot . DIRECTORY_SEPARATOR)) {
                            $excluded[] = $childRoot;
                            break;
                        }
                    }
                }
                $partitioned = new ComponentLibraryDescriptor(
                    $library->id,
                    $library->alias,
                    $library->templateRootPaths,
                    $library->partialRootPaths,
                    $library->layoutRootPaths,
                    $library->namespaces,
                    $library->source,
                    $library->discoveryPolicy,
                    $library->allowedRootPaths,
                    array_values(array_unique($excluded)),
                );
                $libraries[$index] = $partitioned;
                if ($excluded !== [] && StandaloneComponentCollection::forLibrary($partitioned)->getAvailableComponents() === []) {
                    unset($libraries[$index]);
                }
            }
            $libraries = array_values($libraries);
            foreach ($configuration->effective->assetManifests as $manifest) {
                $providerId = 'manifest.' . substr(hash('sha256', $manifest->relative), 0, 12);
                if (!$previewPolicy->allowsProvider($providerId)) {
                    throw $this->failure('asset.manifest-not-allowed', 'The configured asset manifest is not allowed in this interactive preview.', 'Explicitly allow the manifest provider ID in trusted preview settings.');
                }
                $assetProviders[] = new SimpleJsonManifestAssetProvider(
                    new AdapterDescriptor(id: $providerId, kind: ProviderKind::ASSET, priority: -1000, multiple: true),
                    $manifest->projectRoot(),
                    $manifest->relative,
                    $configuration->effective->viteBase,
                    $configuration->effective->assetEntryPrefixes,
                );
            }
            $runtimeLibraries = [];
            foreach ($libraries as $library) {
                if (isset($runtimeLibraries[$library->id])) {
                    throw $this->failure('library.duplicate_id', 'Selected libraries have duplicate IDs.', 'Assign a unique ID to every configured and provider library.');
                }
                $runtimeLibraries[$library->id] = \Typo3Fractal\Configuration\LibraryConfiguration::fromDescriptor($library, $configuration->effective->exportTarget->projectRoot());
            }
            if ($runtimeLibraries !== []) {
                $effective = new \Typo3Fractal\Configuration\EffectiveProjectConfiguration(...[
                    ...get_object_vars($configuration->effective), 'libraries' => $runtimeLibraries,
                ]);
                $configuration = ResolvedFractalConfiguration::fromEffective($effective, 'typo3', $configuration->sourceSite);
            }
            $assembly = CompiledAdapterRuntime::fromCompiledRegistry($registry, $context);
            if ($libraries === []) {
                throw $this->failure(
                    'renderer.library-missing',
                    'TYPO3-native rendering requires at least one selected component library.',
                    'Select one or more library adapters with unique IDs and aliases.',
                );
            }
            $previewAssets = $previewPolicy->authorizeAssets(
                (new AssetResolver($assetProviders))->resolve(new AssetRequest($context, [], $previewPolicy->interactive)),
            );

            if (count($libraries) === 1) {
                $collection = StandaloneComponentCollection::forLibrary($libraries[0]);
                $components = array_map(
                    $collection->definitionForIdentifier(...),
                    $collection->getAvailableComponents(),
                );

                $renderer = new ComponentPreviewRenderer(
                    $components,
                    new Typo3NativePreviewRenderBackend(
                        $this->viewFactory,
                        $this->assetCollector,
                        $request,
                        $collection,
                        $previewAssets,
                        $previewPolicy,
                        $this->fixtureResolver($request, $configuration, $components),
                    ),
                    previewAssets: $previewAssets,
                    adapterRuntime: $assembly,
                );
                return new PreparedTypo3Preview($request, $configuration, $registry, $assembly, $libraries, $previewPolicy, $renderer);
            }

            $workspace = new MultiLibraryComponentCollection($libraries);
            $components = [];
            foreach ($workspace->libraries() as $libraryId => $library) {
                $collection = $workspace->collectionForLibrary($libraryId);
                foreach ($collection->getAvailableComponents() as $identifier) {
                    $components[] = $collection->definitionForIdentifier($identifier)->withIdentifier(
                        $workspace->qualifiedIdentifier($libraryId, $identifier),
                    );
                }
            }

            $renderer = new ComponentPreviewRenderer(
                $components,
                new Typo3NativePreviewRenderBackend(
                    $this->viewFactory,
                    $this->assetCollector,
                    $request,
                    $workspace,
                    $previewAssets,
                    $previewPolicy,
                    $this->fixtureResolver($request, $configuration, $components),
                ),
                previewAssets: $previewAssets,
                adapterRuntime: $assembly,
            );
            return new PreparedTypo3Preview($request, $configuration, $registry, $assembly, $libraries, $previewPolicy, $renderer);
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw $this->failure(
                'renderer.configuration-failed',
                'TYPO3-native renderer configuration failed.',
                'Correct the selected library adapter and its project-confined paths.',
                $exception,
            );
        }
    }

    private function failure(
        string $code,
        string $message,
        string $remediation,
        ?\Throwable $previous = null,
    ): DiagnosticException {
        return new DiagnosticException([new Diagnostic(
            $code,
            DiagnosticSeverity::ERROR,
            'renderer',
            $message,
            remediation: $remediation,
            backendId: Typo3NativePreviewRenderBackend::ID,
        )], $previous);
    }
}
