<?php

declare(strict_types=1);

namespace Typo3Fractal\Preset;

use InvalidArgumentException;

final class PresetResolver
{
    /**
     * @param list<PresetSelection> $selections
     * @return list<array{source: string, data: array<string, mixed>}>
     */
    public function resolve(string $projectRoot, PresetRegistry $registry, array $selections): array
    {
        $resolved = [];
        $seen = [];
        $aliases = [];
        $namespaces = [];
        foreach ($selections as $selection) {
            if (!$selection instanceof PresetSelection) {
                throw new InvalidArgumentException('Preset selections must use the public selection contract.');
            }
            if (isset($seen[$selection->id])) {
                throw new InvalidArgumentException(sprintf('Preset "%s" is selected more than once.', $selection->id));
            }
            $seen[$selection->id] = true;
            $definition = $registry->get($selection->id);
            $options = $this->options($projectRoot, $definition, $selection->options);
            $configuration = $this->substitute($definition->configuration, $options);
            if (!is_array($configuration) || array_is_list($configuration)) {
                throw new InvalidArgumentException('Resolved preset configuration must remain a mapping.');
            }
            $configuration['schemaVersion'] = 1;
            $this->assertAliasCompatibility($configuration, $aliases, $namespaces);
            $resolved[] = ['source' => 'preset.' . $definition->id, 'data' => $configuration];
        }

        return $resolved;
    }

    /** @param array<string, mixed> $options @return array<string, mixed> */
    private function options(string $projectRoot, AdapterPresetDefinition $definition, array $options): array
    {
        foreach (array_keys($options) as $name) {
            if (!is_string($name) || !isset($definition->options[$name])) {
                throw new InvalidArgumentException(sprintf('Unknown option "%s" for preset "%s".', (string)$name, $definition->id));
            }
        }
        $resolved = [];
        foreach ($definition->options as $name => $option) {
            if (array_key_exists($name, $options)) {
                $value = $options[$name];
            } elseif ($option->default !== null) {
                $value = $option->default;
            } elseif ($option->required) {
                throw new InvalidArgumentException(sprintf('Required option "%s" is missing for preset "%s".', $name, $definition->id));
            } else {
                continue;
            }
            $resolved[$name] = $option->normalize($projectRoot, $name, $value);
        }

        return $resolved;
    }

    /** @param array<string, mixed> $options */
    private function substitute(mixed $value, array $options): mixed
    {
        if (is_array($value)) {
            $resolved = [];
            foreach ($value as $key => $child) {
                $resolvedKey = is_string($key) ? $this->substituteString($key, $options, true) : $key;
                if (!is_string($resolvedKey) && !is_int($resolvedKey)) {
                    throw new InvalidArgumentException('Preset placeholders used as mapping keys must resolve to strings.');
                }
                if (array_key_exists($resolvedKey, $resolved)) {
                    throw new InvalidArgumentException(sprintf('Preset placeholder creates duplicate key "%s".', (string)$resolvedKey));
                }
                $resolved[$resolvedKey] = $this->substitute($child, $options);
            }

            return $resolved;
        }
        if (!is_string($value)) {
            return $value;
        }
        if (preg_match('/^\{\{option\.([a-z][A-Za-z0-9]*)\}\}$/D', $value, $match) === 1) {
            if (!array_key_exists($match[1], $options)) {
                throw new InvalidArgumentException(sprintf('Preset template references unset option "%s".', $match[1]));
            }

            return $options[$match[1]];
        }

        return $this->substituteString($value, $options, false);
    }

    /** @param array<string, mixed> $options */
    private function substituteString(string $value, array $options, bool $key): string
    {
        $resolved = preg_replace_callback(
            '/\{\{option\.([a-z][A-Za-z0-9]*)\}\}/',
            static function (array $match) use ($options): string {
                if (!array_key_exists($match[1], $options) || !is_scalar($options[$match[1]])) {
                    throw new InvalidArgumentException(sprintf('Preset string placeholder "%s" must resolve to a scalar.', $match[1]));
                }

                return (string)$options[$match[1]];
            },
            $value,
        );
        if (!is_string($resolved) || str_contains($resolved, '{{option.')) {
            throw new InvalidArgumentException('Preset template contains an unknown or malformed placeholder.');
        }
        if ($key && $resolved === '') {
            throw new InvalidArgumentException('Preset mapping keys must not resolve to empty strings.');
        }

        return $resolved;
    }

    /** @param array<string, mixed> $configuration @param array<string, string> $aliases @param array<string, string> $namespaces */
    private function assertAliasCompatibility(array $configuration, array &$aliases, array &$namespaces): void
    {
        $libraries = $configuration['libraries'] ?? [];
        if (!is_array($libraries) || array_is_list($libraries)) {
            return;
        }
        foreach ($libraries as $libraryId => $library) {
            if (!is_string($libraryId) || !is_array($library) || array_is_list($library)) {
                continue;
            }
            $alias = $library['alias'] ?? null;
            if (is_string($alias)) {
                if (isset($aliases[$alias]) && $aliases[$alias] !== $libraryId) {
                    throw new InvalidArgumentException(sprintf('Preset library alias "%s" conflicts across libraries.', $alias));
                }
                $aliases[$alias] = $libraryId;
            }
            $libraryNamespaces = $library['namespaces'] ?? [];
            if (!is_array($libraryNamespaces) || array_is_list($libraryNamespaces)) {
                continue;
            }
            foreach ($libraryNamespaces as $namespaceAlias => $namespace) {
                if (is_string($namespaceAlias) && is_string($namespace)) {
                    if (isset($namespaces[$namespaceAlias]) && $namespaces[$namespaceAlias] !== $namespace) {
                        throw new InvalidArgumentException(sprintf('Preset namespace alias "%s" has conflicting targets.', $namespaceAlias));
                    }
                    $namespaces[$namespaceAlias] = $namespace;
                }
            }
        }
    }
}
