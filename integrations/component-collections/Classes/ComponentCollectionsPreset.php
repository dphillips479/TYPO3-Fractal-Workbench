<?php

declare(strict_types=1);

namespace DPhillips\Typo3FractalComponentCollections;

use DPhillips\Typo3Fractal\DependencyInjection\AsTypo3FractalPreset;
use Typo3Fractal\Preset\AdapterPresetDefinition;
use Typo3Fractal\Preset\FractalPresetInterface;
use Typo3Fractal\Preset\PresetDocumentParser;

#[AsTypo3FractalPreset]
final readonly class ComponentCollectionsPreset implements FractalPresetInterface
{
    public function __construct(private PresetDocumentParser $parser) {}

    public function definition(): AdapterPresetDefinition
    {
        return $this->parser->parseFile(dirname(__DIR__) . '/Resources/Private/Fractal/preset.json');
    }
}
