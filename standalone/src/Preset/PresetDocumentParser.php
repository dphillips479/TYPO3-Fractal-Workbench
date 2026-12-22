<?php

declare(strict_types=1);

namespace Typo3Fractal\Preset;

use InvalidArgumentException;
use JsonException;

final class PresetDocumentParser
{
    private const MAX_BYTES = 1_048_576;

    public function parseFile(string $filename): AdapterPresetDefinition
    {
        if (is_link($filename) || !is_file($filename)) {
            throw new InvalidArgumentException('Preset documents must be regular files.');
        }
        $size = filesize($filename);
        if (!is_int($size) || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Preset documents must not exceed one MiB.');
        }
        $contents = file_get_contents($filename);
        if (!is_string($contents)) {
            throw new InvalidArgumentException('Preset document could not be read.');
        }
        try {
            $data = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Preset document is not valid JSON.', previous: $exception);
        }
        if (!is_array($data) || array_is_list($data)) {
            throw new InvalidArgumentException('Preset document root must be an object.');
        }

        return $this->parse($data);
    }

    /** @param array<string, mixed> $data */
    public function parse(array $data): AdapterPresetDefinition
    {
        $this->allowed($data, [
            '$schema', 'schemaVersion', 'id', 'label', 'description', 'package',
            'compatibility', 'options', 'configuration', 'limitations', 'syntheticOnly',
        ], 'preset');
        if (($data['schemaVersion'] ?? null) !== 1) {
            throw new InvalidArgumentException('Preset documents must declare schemaVersion 1.');
        }
        $package = $this->mapping($data['package'] ?? null, 'package');
        $this->allowed($package, ['name', 'version'], 'package');
        $compatibility = $this->mapping($data['compatibility'] ?? null, 'compatibility');
        $this->allowed($compatibility, ['php', 'typo3'], 'compatibility');
        $optionsData = $this->mapping($data['options'] ?? [], 'options');
        $options = [];
        foreach ($optionsData as $name => $optionData) {
            if (!is_string($name)) {
                throw new InvalidArgumentException('Preset option names must be strings.');
            }
            $option = $this->mapping($optionData, sprintf('option %s', $name));
            $this->allowed($option, ['type', 'required', 'default', 'description'], sprintf('option %s', $name));
            $options[$name] = new PresetOptionDefinition(
                $this->string($option['type'] ?? null, sprintf('option %s type', $name)),
                $option['required'] ?? false,
                $option['default'] ?? null,
                $option['description'] ?? '',
            );
            if (!is_bool($option['required'] ?? false) || !is_string($option['description'] ?? '')) {
                throw new InvalidArgumentException('Preset option metadata has invalid scalar types.');
            }
        }
        $configuration = $this->mapping($data['configuration'] ?? null, 'configuration');
        $limitations = $data['limitations'] ?? [];
        $supportedTypo3 = $compatibility['typo3'] ?? null;
        if (!is_array($limitations) || !array_is_list($limitations)
            || !is_array($supportedTypo3) || !array_is_list($supportedTypo3)
            || !is_bool($data['syntheticOnly'] ?? false)
        ) {
            throw new InvalidArgumentException('Preset compatibility or boundary metadata is invalid.');
        }

        return new AdapterPresetDefinition(
            $this->string($data['id'] ?? null, 'id'),
            $this->string($data['label'] ?? null, 'label'),
            $this->string($data['description'] ?? null, 'description'),
            $this->string($package['name'] ?? null, 'package name'),
            $this->string($package['version'] ?? null, 'package version'),
            $options,
            $configuration,
            $supportedTypo3,
            $this->string($compatibility['php'] ?? null, 'PHP compatibility'),
            $limitations,
            $data['syntheticOnly'] ?? false,
        );
    }

    /** @param array<string, mixed> $data @param list<string> $allowed */
    private function allowed(array $data, array $allowed, string $scope): void
    {
        foreach (array_keys($data) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new InvalidArgumentException(sprintf('Unknown %s field "%s".', $scope, (string)$key));
            }
        }
    }

    /** @return array<string, mixed> */
    private function mapping(mixed $value, string $name): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new InvalidArgumentException(sprintf('Preset %s must be a mapping.', $name));
        }

        return $value;
    }

    private function string(mixed $value, string $name): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('Preset %s must be a non-empty string.', $name));
        }

        return trim($value);
    }
}
