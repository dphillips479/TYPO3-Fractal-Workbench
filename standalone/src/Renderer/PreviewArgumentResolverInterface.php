<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

/** Trusted render-local materialization; native values never enter scenario/public payloads. */
interface PreviewArgumentResolverInterface
{
    /**
     * @param array<string,mixed> $arguments
     * @return array<string,mixed>
     */
    public function resolve(string $componentIdentifier, array $arguments): array;
}
