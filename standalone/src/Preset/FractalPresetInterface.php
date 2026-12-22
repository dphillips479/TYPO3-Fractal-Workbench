<?php

declare(strict_types=1);

namespace Typo3Fractal\Preset;

/** Public, data-only contract implemented by optional integration packages. */
interface FractalPresetInterface
{
    public function definition(): AdapterPresetDefinition;
}
