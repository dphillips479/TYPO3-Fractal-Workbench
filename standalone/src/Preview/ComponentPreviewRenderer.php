<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview;

use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Typo3Fractal\Adapter\Runtime\CompiledAdapterRuntime;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Renderer\PreviewRenderBackendInterface;
use Typo3Fractal\Renderer\PreviewRenderRequest;
use Typo3Fractal\Renderer\PreviewRenderResult;
use Typo3Fractal\Renderer\RenderCapabilities;
use Typo3Fractal\Renderer\StandaloneFluidRenderer;
use Typo3Fractal\Renderer\StandalonePreviewRenderBackend;
use Typo3Fractal\Schema\ComponentContextSchema;
use Typo3Fractal\Schema\ComponentContextSchemaFactory;
use Typo3Fractal\Validation\ContractViolationException;
use Typo3Fractal\Diagnostic\ComponentSupportState;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final class ComponentPreviewRenderer
{
    /**
     * @var array<string, ComponentDefinition>
     */
    private array $componentsByIdentifier = [];

    private readonly PreviewRenderBackendInterface $backend;

    private readonly string $backendId;

    private readonly RenderCapabilities $backendCapabilities;

    private readonly PreviewAssetIntegrator $assetIntegrator;

    /**
     * @param list<ComponentDefinition> $components
     */
    public function __construct(
        array $components,
        PreviewRenderBackendInterface|StandaloneFluidRenderer $renderer,
        private readonly ComponentContextSchemaFactory $schemaFactory = new ComponentContextSchemaFactory(),
        ?PreviewAssetCollection $previewAssets = null,
        private readonly ?CompiledAdapterRuntime $adapterRuntime = null,
    ) {
        foreach ($components as $component) {
            $this->componentsByIdentifier[$component->identifier] = $component;
        }
        $this->backend = $renderer instanceof PreviewRenderBackendInterface
            ? $renderer
            : new StandalonePreviewRenderBackend($components, $renderer, $previewAssets ?? new PreviewAssetCollection([]));
        $this->backendId = $this->backend->id();
        if (
            strlen($this->backendId) > 64
            || preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $this->backendId) !== 1
        ) {
            throw new InvalidArgumentException('Preview render backend IDs must be stable lowercase identifiers.');
        }
        $this->assetIntegrator = new PreviewAssetIntegrator($previewAssets);
        $capabilities = $this->backend->capabilities();
        $this->backendCapabilities = $previewAssets !== null && $previewAssets->assets !== [] && !$capabilities->assetCollection
            ? new RenderCapabilities(
                $capabilities->coreFluidRendering,
                $capabilities->componentComposition,
                $capabilities->customNamespaces,
                $capabilities->typo3RequestContext,
                $capabilities->typo3ViewHelpers,
                $capabilities->templatePartialLayoutPaths,
                true,
                $capabilities->interactiveScripts,
                $capabilities->structuredSlots,
                $capabilities->staticExport,
                $capabilities->canRenderForExport,
                $capabilities->exportIsSelfContained,
                $capabilities->supportsExportEndpoint,
            )
            : $capabilities;
    }

    public function render(ComponentPreviewRequest $request): ComponentPreviewResponse
    {
        $model = $this->model($request);
        if (!ComponentSupportState::isRenderableWith($model->component->supportState, $this->backendId)) {
            throw new DiagnosticException([new Diagnostic(
                code: 'renderer.component_support_unavailable',
                severity: DiagnosticSeverity::ERROR,
                scope: 'renderer',
                message: sprintf('Component "%s" is catalogued but is not renderable by "%s".', $model->component->identifier, $this->backendId),
                detail: 'Support state: ' . $model->component->supportState . '.',
                remediation: $model->component->supportState === ComponentSupportState::NOT_RENDERABLE_STANDALONE
                    ? 'Select the TYPO3-native renderer or configure the missing Standalone namespace/adapter.'
                    : 'Select a renderer whose adapter-resolution report marks this component ready.',
                backendId: $this->backendId,
                supportState: $model->component->supportState,
            )]);
        }
        $assetDiagnostics = $this->assetIntegrator->availabilityDiagnostics();
        if ($assetDiagnostics !== []) {
            return new ComponentPreviewResponse(
                $request,
                $model,
                new PreviewRenderResult('', $assetDiagnostics),
                $this->backendId,
                $this->backendCapabilities,
            );
        }
        try {
            $renderRequest = new PreviewRenderRequest(
                $model->component->identifier,
                $model->arguments,
                $model->slots,
                $request->componentContexts,
                $request->instrumentComponentScopes,
                $request->instanceOverrides,
                $request->instanceScope,
            );
            if ($this->adapterRuntime !== null) {
                $renderRequest = $this->adapterRuntime->preparePreviewRequest(
                    $renderRequest,
                    $this->componentsByIdentifier,
                );
                $model = new ComponentPreviewModel(
                    $model->component,
                    $model->schema,
                    $renderRequest->arguments,
                    $renderRequest->slots,
                );
            }
            $sources = [];
            foreach ($this->componentsByIdentifier as $identifier => $definition) {
                $sources[$identifier] = [$definition->templatePath, is_file($definition->templatePath) ? hash_file('sha256', $definition->templatePath) : null];
            }
            $scope = \Typo3Fractal\Renderer\ComponentInstanceState::fingerprint([
                $this->backendId, $renderRequest->componentIdentifier, $renderRequest->arguments,
                $renderRequest->slots, $renderRequest->componentContexts, $renderRequest->instanceScope, $sources,
            ]);
            $renderRequest = new PreviewRenderRequest(
                $renderRequest->componentIdentifier, $renderRequest->arguments, $renderRequest->slots,
                $renderRequest->componentContexts, $renderRequest->instrumentComponentScopes,
                $renderRequest->instanceOverrides, $scope,
            );
            $renderResult = $this->backend->render($renderRequest);
            if ($renderRequest->instanceOverrides !== [] && $renderResult->instances === []) {
                \Typo3Fractal\Renderer\ComponentInstanceState::invalid('The selected renderer does not support component instance edits.');
            }
            $renderResult = $this->assetIntegrator->integrate($renderResult);
        } catch (ContractViolationException $exception) {
            throw $exception;
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new RuntimeException(sprintf(
                'Preview render backend "%s" failed.',
                $this->backendId,
            ), 0, $exception);
        }

        return new ComponentPreviewResponse(
            $request,
            $model,
            $renderResult,
            $this->backendId,
            $this->backendCapabilities,
        );
    }

    public function model(ComponentPreviewRequest $request): ComponentPreviewModel
    {
        $component = $this->component($request->componentIdentifier);
        foreach (array_keys($request->componentContexts) as $componentIdentifier) {
            $this->component($componentIdentifier);
        }
        $schema = $this->schemaFactory->create($component);
        $defaults = $schema->toArray()['context'];

        return new ComponentPreviewModel(
            component: $component,
            schema: $schema,
            arguments: array_merge($defaults['arguments'], $request->arguments),
            slots: array_merge($defaults['slots'], $request->slots),
        );
    }

    public function schema(string $componentIdentifier): ComponentContextSchema
    {
        return $this->schemaFactory->create($this->component($componentIdentifier));
    }

    /**
     * @return list<ComponentDefinition>
     */
    public function components(): array
    {
        return array_values($this->componentsByIdentifier);
    }

    public function backendId(): string
    {
        return $this->backendId;
    }

    public function capabilities(): RenderCapabilities
    {
        return $this->backendCapabilities;
    }

    public function previewAssets(): PreviewAssetCollection
    {
        return $this->assetIntegrator->collection();
    }

    public function withAdapterRuntime(CompiledAdapterRuntime $adapterRuntime): self
    {
        return new self(
            $this->components(),
            $this->backend,
            $this->schemaFactory,
            $this->previewAssets(),
            $adapterRuntime,
        );
    }

    private function component(string $componentIdentifier): ComponentDefinition
    {
        $component = $this->componentsByIdentifier[$componentIdentifier] ?? null;
        if (!$component instanceof ComponentDefinition) {
            throw new InvalidArgumentException(sprintf('Unknown preview component "%s".', $componentIdentifier));
        }

        return $component;
    }
}
