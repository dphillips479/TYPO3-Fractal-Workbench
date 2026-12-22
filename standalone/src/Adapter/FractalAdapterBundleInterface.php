<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter;

interface FractalAdapterBundleInterface
{
    public function metadata(): AdapterBundleMetadata;

    public function configure(ProjectAdapterBuilder $project): void;
}
