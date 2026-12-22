<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter;

/**
 * Optional project-level facade. Implementations must only describe immutable
 * contributions; rendering, database access and filesystem writes belong to
 * the provider execution phase.
 */
interface FractalProjectAdapterInterface
{
    public function configure(ProjectAdapterBuilder $project): void;
}
