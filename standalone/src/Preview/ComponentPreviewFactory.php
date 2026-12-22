<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview;

use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Component\ComponentDiscovery;
use Typo3Fractal\Component\ComponentLibraryDescriptor;
use Typo3Fractal\Component\StandaloneComponentCollection;
use Typo3Fractal\Renderer\StandaloneFluidRenderer;
use Typo3Fractal\Renderer\StandalonePreviewRenderBackend;
use Typo3Fractal\Renderer\StandaloneViewHelperContext;
use Typo3Fractal\Schema\ComponentContextSchemaFactory;

final readonly class ComponentPreviewFactory
{
    public function __construct(
        private ComponentDiscovery $componentDiscovery = new ComponentDiscovery(),
        private ComponentContextSchemaFactory $schemaFactory = new ComponentContextSchemaFactory(),
    ) {}

    public function forComponentsRoot(
        string $componentsRoot,
        ?PreviewAssetCollection $previewAssets = null,
        ?StandaloneViewHelperContext $viewHelperContext = null,
    ): ComponentPreviewRenderer
    {
        $components = $this->componentDiscovery->discover($componentsRoot);
        $collection = StandaloneComponentCollection::fromDefinitions($componentsRoot, $components);

        $fluidRenderer = new StandaloneFluidRenderer($collection, $viewHelperContext ?? new StandaloneViewHelperContext());

        return new ComponentPreviewRenderer(
            components: $components,
            renderer: new StandalonePreviewRenderBackend($components, $fluidRenderer, $previewAssets ?? new PreviewAssetCollection([])),
            schemaFactory: $this->schemaFactory,
            previewAssets: $previewAssets,
        );
    }

    public function forLibrary(
        ComponentLibraryDescriptor $library,
        ?PreviewAssetCollection $previewAssets = null,
        ?StandaloneViewHelperContext $viewHelperContext = null,
    ): ComponentPreviewRenderer {
        $collection = StandaloneComponentCollection::forLibrary(
            $library,
            new ComponentDiscovery(componentAliases: [$library->alias => null], helperNamespaces: $library->namespaces),
        );
        $components = array_map(
            $collection->definitionForIdentifier(...),
            $collection->getAvailableComponents(),
        );

        return new ComponentPreviewRenderer(
            components: $components,
            renderer: new StandalonePreviewRenderBackend(
                $components,
                new StandaloneFluidRenderer($collection, $viewHelperContext ?? new StandaloneViewHelperContext()),
                $previewAssets ?? new PreviewAssetCollection([]),
            ),
            schemaFactory: $this->schemaFactory,
            previewAssets: $previewAssets,
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, string> $slots
     * @param array<string, array{arguments?: array<string, mixed>, slots?: array<string, string>}> $componentContexts
     */
    public function request(
        string $componentIdentifier,
        array $arguments = [],
        array $slots = [],
        array $componentContexts = [],
    ): ComponentPreviewRequest {
        return new ComponentPreviewRequest($componentIdentifier, $arguments, $slots, $componentContexts);
    }
}
