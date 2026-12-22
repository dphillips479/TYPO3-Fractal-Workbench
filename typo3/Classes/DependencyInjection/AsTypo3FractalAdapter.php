<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\DependencyInjection;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Typo3Fractal\Adapter\AdapterRegistrationSource;

#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsTypo3FractalAdapter extends AutoconfigureTag
{
    public const TAG = 'typo3_fractal.adapter';

    public function __construct(
        string $package = 'dphillips/typo3-fractal-typo3',
        string $label = 'TYPO3 DI adapter',
    ) {
        // Reuse the public contract validation during container compilation.
        new AdapterRegistrationSource(AdapterRegistrationSource::TYPO3_DI, $package, $label);
        parent::__construct(self::TAG);
    }
}
