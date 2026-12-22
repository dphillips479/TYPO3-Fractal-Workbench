<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

/** Optional inverse of trusted late binding for public instance inspection. */
interface PortableArgumentResolverInterface extends PreviewArgumentResolverInterface
{
    /**
     * Only values materialized by this resolver may be replaced with portable input.
     * @param array<string,mixed> $arguments
     * @return array<string,mixed>
     */
    public function portable(array $arguments): array;
}
