<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\DependencyInjection;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsTypo3FractalPreset extends AutoconfigureTag
{
    public const TAG = 'typo3_fractal.preset';

    public function __construct()
    {
        parent::__construct(self::TAG);
    }
}
