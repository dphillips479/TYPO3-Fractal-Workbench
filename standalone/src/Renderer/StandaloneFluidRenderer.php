<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use RuntimeException;
use Typo3Fractal\Composition\StructuredCompositionRenderer;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Component\ComponentDiscovery;
use Typo3Fractal\Component\StandaloneComponentCollection;
use Typo3Fractal\Scenario\ScenarioNode;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContext;
use TYPO3Fluid\Fluid\View\TemplateView;
use TYPO3Fluid\Fluid\ViewHelpers\SlotViewHelper as CoreSlotViewHelper;

final class StandaloneFluidRenderer
{
    public function __construct(
        private readonly ?StandaloneComponentCollection $componentCollection = null,
        private readonly StandaloneViewHelperContext $viewHelperContext = new StandaloneViewHelperContext(),
    ) {}

    public static function forComponentsRoot(
        string $componentsRoot,
        ?ComponentDiscovery $componentDiscovery = null,
        ?StandaloneViewHelperContext $viewHelperContext = null,
    ): self
    {
        $componentDiscovery ??= new ComponentDiscovery();

        return new self(StandaloneComponentCollection::fromDefinitions(
            $componentsRoot,
            $componentDiscovery->discover($componentsRoot),
        ), $viewHelperContext ?? new StandaloneViewHelperContext());
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, string> $slots
     * @param array<string, array{arguments: array<string, mixed>, slots: array<string, string>}> $componentContexts
     */
    public function render(
        ComponentDefinition $component,
        array $context = [],
        array $slots = [],
        array $componentContexts = [],
        bool $instrumentComponentScopes = false,
        ?ComponentInstanceState $instances = null,
        ?PortableAssetRequests $assetRequests = null,
    ): string {
        if (!class_exists(TemplateView::class)) {
            throw new RuntimeException('Install typo3fluid/fluid before rendering Fluid templates.');
        }

        $componentCollection = $this->componentCollection ?? $this->collectionForSingleComponent($component);
        $componentResolver = new PreviewComponentCollection($componentCollection, $componentContexts, $instrumentComponentScopes, $instances);
        $renderingContext = $this->renderingContext($componentResolver, $assetRequests);

        return (string)$componentResolver->getComponentRenderer()->renderComponent(
            $component->identifier,
            $context,
            $this->slotClosures($slots),
            $renderingContext,
        );
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, string> $slots
     */
    public function renderByIdentifier(string $identifier, array $context = [], array $slots = []): string
    {
        if (!$this->componentCollection instanceof StandaloneComponentCollection) {
            throw new RuntimeException('renderByIdentifier() requires a renderer created with a component collection.');
        }

        return $this->render($this->componentCollection->definitionForIdentifier($identifier), $context, $slots);
    }

    /**
     * @param array<string, mixed> $context
     * @param array<string, string|list<ScenarioNode>> $slots
     * @param array<string, array{arguments: array<string, mixed>, slots: array<string, string>}> $componentContexts
     */
    public function renderComposition(
        ComponentDefinition $component,
        array $context,
        array $slots,
        array $componentContexts = [],
        bool $instrumentComponentScopes = false,
        ?ComponentInstanceState $instances = null,
        ?PortableAssetRequests $assetRequests = null,
    ): string {
        if (!class_exists(TemplateView::class)) {
            throw new RuntimeException('Install typo3fluid/fluid before rendering Fluid templates.');
        }

        $componentCollection = $this->componentCollection ?? $this->collectionForComponentsRoot($component);
        $componentResolver = new PreviewComponentCollection($componentCollection, $componentContexts, $instrumentComponentScopes, $instances);
        $renderingContext = $this->renderingContext($componentResolver, $assetRequests);

        return (new StructuredCompositionRenderer(
            $componentCollection,
            $componentResolver->getComponentRenderer(),
            $renderingContext,
        ))->render($component, $context, $slots);
    }

    private function collectionForSingleComponent(ComponentDefinition $component): StandaloneComponentCollection
    {
        $componentsRoot = substr($component->templatePath, 0, -strlen($component->relativeTemplatePath));

        return new StandaloneComponentCollection($componentsRoot, $component);
    }

    private function collectionForComponentsRoot(ComponentDefinition $component): StandaloneComponentCollection
    {
        $componentsRoot = substr($component->templatePath, 0, -strlen($component->relativeTemplatePath));

        return StandaloneComponentCollection::fromDefinitions(
            $componentsRoot,
            (new ComponentDiscovery())->discover($componentsRoot),
        );
    }

    private function renderingContext(
        StandaloneComponentCollection|PreviewComponentCollection $componentCollection,
        ?PortableAssetRequests $assetRequests = null,
    ): RenderingContext
    {
        $renderingContext = new RenderingContext();
        $renderingContext->setTemplateParser(new PortableTemplateParser());
        $renderingContext->setViewHelperResolver(new StandaloneViewHelperResolver());
        $renderingContext->setAttribute(StandaloneViewHelperContext::class, $this->viewHelperContext);
        if ($assetRequests !== null) {
            $renderingContext->setAttribute(PortableAssetRequests::class, $assetRequests);
        }
        if (!isset((new CoreSlotViewHelper())->prepareArguments()['name'])) {
            $renderingContext->getViewHelperResolver()->addNamespace('f', 'Typo3Fractal\\Renderer\\Fluid43');
        }
        foreach ($this->componentCollection?->fluidNamespaces() ?? [] as $alias => $namespace) {
            if ($namespace === 'Praetorius\\ViteAssetCollector\\ViewHelpers') {
                $namespace = 'Typo3Fractal\\ViewHelpers\\Vite';
            }
            $renderingContext->getViewHelperResolver()->addNamespace($alias, $namespace);
        }
        $renderingContext->getViewHelperResolver()->addNamespace($this->componentCollection?->alias() ?? 'fr', $componentCollection);

        return $renderingContext;
    }

    /**
     * @param array<string, string> $slots
     * @return array<string, \Closure>
     */
    private function slotClosures(array $slots): array
    {
        $slotClosures = [];
        foreach ($slots as $name => $content) {
            $slotClosures[$name] = static fn (): string => $content;
        }

        return $slotClosures;
    }
}
