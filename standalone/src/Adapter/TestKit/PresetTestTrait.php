<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\TestKit;

use PHPUnit\Framework\Assert;
use Typo3Fractal\Preset\FractalPresetInterface;
use Typo3Fractal\Preset\PresetRegistry;
use Typo3Fractal\Preset\PresetResolver;
use Typo3Fractal\Preset\PresetSelection;

trait PresetTestTrait
{
    /** @param array<string, mixed> $options @return array<string, mixed> */
    protected function assertPresetContract(string $projectRoot, FractalPresetInterface $preset, array $options): array
    {
        $definition = $preset->definition();
        Assert::assertSame($definition->jsonSerialize(), $preset->definition()->jsonSerialize());
        $layers = (new PresetResolver())->resolve(
            $projectRoot,
            new PresetRegistry([$preset]),
            [new PresetSelection($definition->id, $options)],
        );
        Assert::assertCount(1, $layers);
        Assert::assertSame('preset.' . $definition->id, $layers[0]['source']);
        Assert::assertSame(1, $layers[0]['data']['schemaVersion']);

        return $layers[0]['data'];
    }
}
