<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Renderer;

use DPhillips\Typo3Fractal\Security\Typo3PreviewPolicy;
use Psr\Http\Message\ServerRequestInterface;
use Typo3Fractal\Adapter\Runtime\CompiledAdapterRuntime;
use Typo3Fractal\Component\ComponentLibraryDescriptor;
use Typo3Fractal\Configuration\ResolvedFractalConfiguration;
use Typo3Fractal\Preview\ComponentPreviewRenderer;
use Typo3Fractal\Registry\CompiledAdapterRegistry;

/** One request, one selected registry, shared by document, preview and export. */
final readonly class PreparedTypo3Preview
{
    /** @param list<ComponentLibraryDescriptor> $libraries */
    public function __construct(
        public ServerRequestInterface $request,
        public ResolvedFractalConfiguration $configuration,
        public CompiledAdapterRegistry $registry,
        public CompiledAdapterRuntime $adapters,
        public array $libraries,
        public Typo3PreviewPolicy $policy,
        public ComponentPreviewRenderer $renderer,
    ) {}
}
