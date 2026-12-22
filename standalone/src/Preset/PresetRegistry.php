<?php

declare(strict_types=1);

namespace Typo3Fractal\Preset;

use InvalidArgumentException;

final readonly class PresetRegistry
{
    /** @var array<string, AdapterPresetDefinition> */
    private array $definitions;

    /** @param iterable<FractalPresetInterface> $presets */
    public function __construct(iterable $presets = [])
    {
        $definitions = [];
        foreach ($presets as $preset) {
            if (!$preset instanceof FractalPresetInterface) {
                throw new InvalidArgumentException('Preset registries accept only Fractal preset contracts.');
            }
            $definition = $preset->definition();
            if (isset($definitions[$definition->id])) {
                throw new InvalidArgumentException(sprintf('Preset ID "%s" is registered more than once.', $definition->id));
            }
            $definitions[$definition->id] = $definition;
        }
        ksort($definitions, SORT_STRING);
        $this->definitions = $definitions;
    }

    /** @param iterable<FractalPresetInterface> $presets */
    public function with(iterable $presets): self
    {
        return new self([...array_values($this->definitions), ...iterator_to_array((function () use ($presets): \Generator {
            yield from $presets;
        })(), false)]);
    }

    public function get(string $id): AdapterPresetDefinition
    {
        return $this->definitions[$id]
            ?? throw new InvalidArgumentException(sprintf('Selected preset "%s" is not installed.', $id));
    }

    /** @return list<AdapterPresetDefinition> */
    public function all(): array
    {
        return array_values($this->definitions);
    }
}
