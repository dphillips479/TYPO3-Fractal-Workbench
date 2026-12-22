<?php

declare(strict_types=1);

namespace Typo3Fractal\Preset;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class AdapterPresetDefinition implements FractalPresetInterface, JsonSerializable
{
    /**
     * @param array<string, PresetOptionDefinition> $options
     * @param array<string, mixed> $configuration
     * @param list<string> $supportedTypo3
     * @param list<string> $limitations
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $description,
        public string $package,
        public string $packageVersion,
        public array $options,
        public array $configuration,
        public array $supportedTypo3 = ['13.4', '14'],
        public string $supportedPhp = '^8.2',
        public array $limitations = [],
        public bool $syntheticOnly = false,
    ) {
        CapabilitySet::assertId($id);
        if (trim($label) === '' || trim($description) === '') {
            throw new InvalidArgumentException('Preset labels and descriptions must be non-empty.');
        }
        if (preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~D', $package) !== 1
            || preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/D', $packageVersion) !== 1
        ) {
            throw new InvalidArgumentException('Preset package metadata is invalid.');
        }
        if ($configuration === [] || array_is_list($configuration)) {
            throw new InvalidArgumentException('Preset configuration must be a non-empty mapping.');
        }
        foreach ($options as $name => $option) {
            if (!is_string($name) || preg_match('/^[a-z][A-Za-z0-9]*$/D', $name) !== 1
                || !$option instanceof PresetOptionDefinition
            ) {
                throw new InvalidArgumentException('Preset options must map stable camelCase names to definitions.');
            }
        }
        if ($supportedTypo3 === [] || array_diff($supportedTypo3, ['13.4', '14']) !== []) {
            throw new InvalidArgumentException('Presets support TYPO3 13.4, 14, or both.');
        }
        foreach ($limitations as $limitation) {
            if (!is_string($limitation) || trim($limitation) === '') {
                throw new InvalidArgumentException('Preset limitations must be non-empty strings.');
            }
        }
    }

    public function definition(): self
    {
        return $this;
    }

    public function jsonSerialize(): array
    {
        return [
            'schemaVersion' => 1,
            'id' => $this->id,
            'label' => $this->label,
            'description' => $this->description,
            'package' => ['name' => $this->package, 'version' => $this->packageVersion],
            'compatibility' => ['php' => $this->supportedPhp, 'typo3' => $this->supportedTypo3],
            'options' => $this->options,
            'configuration' => $this->configuration,
            'limitations' => $this->limitations,
            'syntheticOnly' => $this->syntheticOnly,
        ];
    }
}
