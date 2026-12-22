<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Renderer;

use Psr\Http\Message\ServerRequestInterface;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Configuration\ResolvedFractalConfiguration;
use Typo3Fractal\Renderer\PortableArgumentResolverInterface;

/** Optional trusted project integration for real CMS-owned preview values. */
interface NativePreviewArgumentResolverFactoryInterface
{
    /** @param list<ComponentDefinition> $components Includes qualified workspace identities. */
    public function create(
        ServerRequestInterface $request,
        ResolvedFractalConfiguration $configuration,
        array $components,
    ): PortableArgumentResolverInterface;
}
