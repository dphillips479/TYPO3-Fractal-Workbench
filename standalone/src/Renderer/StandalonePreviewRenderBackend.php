<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use InvalidArgumentException;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Component\ComponentDefinition;

final readonly class StandalonePreviewRenderBackend implements PreviewRenderBackendInterface
{
    public const ID = 'standalone';

    /**
     * @var array<string, ComponentDefinition>
     */
    private array $componentsByIdentifier;

    /**
     * @param list<ComponentDefinition> $components
     */
    public function __construct(
        array $components,
        private StandaloneFluidRenderer $renderer,
        private PreviewAssetCollection $assets = new PreviewAssetCollection([]),
    ) {
        $componentsByIdentifier = [];
        foreach ($components as $component) {
            $componentsByIdentifier[$component->identifier] = $component;
        }
        $this->componentsByIdentifier = $componentsByIdentifier;
    }

    public function id(): string
    {
        return self::ID;
    }

    public function capabilities(): RenderCapabilities
    {
        return RenderCapabilities::standalone();
    }

    public function render(PreviewRenderRequest $request): PreviewRenderResult
    {
        $component = $this->componentsByIdentifier[$request->componentIdentifier] ?? null;
        if (!$component instanceof ComponentDefinition) {
            throw new InvalidArgumentException(sprintf(
                'Unknown component "%s" for render backend "%s".',
                $request->componentIdentifier,
                self::ID,
            ));
        }

        $instances = new ComponentInstanceState($request->instanceScope, $request->instanceOverrides);
        $assets = new PortableAssetRequests($this->assets);
        $html = $this->renderer->renderComposition(
            $component,
            $request->arguments,
            $request->slots,
            $request->componentContexts,
            $request->instrumentComponentScopes,
            $instances,
            $assets,
        );

        return new PreviewRenderResult($html, instances: $instances->inventory(), requestedAssetEntries: $assets->requestedEntries());
    }
}
