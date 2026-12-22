<?php

declare(strict_types=1);

namespace Typo3Fractal\Preset;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Configuration\ProjectPath;

final readonly class PresetOptionDefinition implements JsonSerializable
{
    private const TYPES = [
        'string', 'boolean', 'integer', 'stableId', 'relativePath',
        'stringList', 'pathList', 'namespaceMap',
    ];

    public function __construct(
        public string $type,
        public bool $required = false,
        public mixed $default = null,
        public string $description = '',
    ) {
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(sprintf('Unknown preset option type "%s".', $type));
        }
        if ($description !== '' && trim($description) === '') {
            throw new InvalidArgumentException('Preset option descriptions must be empty or non-blank.');
        }
        if ($required && $default !== null) {
            throw new InvalidArgumentException('Required preset options may not declare defaults.');
        }
    }

    public function normalize(string $projectRoot, string $name, mixed $value): mixed
    {
        return match ($this->type) {
            'string' => $this->string($name, $value),
            'boolean' => $this->boolean($name, $value),
            'integer' => $this->integer($name, $value),
            'stableId' => $this->stableId($name, $value),
            'relativePath' => $this->path($projectRoot, $name, $value),
            'stringList' => $this->stringList($name, $value),
            'pathList' => array_map(
                fn (string $path): string => $this->path($projectRoot, $name, $path),
                $this->stringList($name, $value),
            ),
            'namespaceMap' => $this->namespaceMap($name, $value),
        };
    }

    public function jsonSerialize(): array
    {
        $data = ['type' => $this->type, 'required' => $this->required];
        if ($this->default !== null) {
            $data['default'] = $this->default;
        }
        if ($this->description !== '') {
            $data['description'] = $this->description;
        }

        return $data;
    }

    private function string(string $name, mixed $value): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException(sprintf('Preset option "%s" must be a non-empty string.', $name));
        }

        return trim($value);
    }

    private function boolean(string $name, mixed $value): bool
    {
        if (!is_bool($value)) {
            throw new InvalidArgumentException(sprintf('Preset option "%s" must be boolean.', $name));
        }

        return $value;
    }

    private function integer(string $name, mixed $value): int
    {
        if (!is_int($value)) {
            throw new InvalidArgumentException(sprintf('Preset option "%s" must be an integer.', $name));
        }

        return $value;
    }

    private function stableId(string $name, mixed $value): string
    {
        $value = $this->string($name, $value);
        CapabilitySet::assertId($value);

        return $value;
    }

    private function path(string $projectRoot, string $name, mixed $value): string
    {
        $value = $this->string($name, $value);
        try {
            return ProjectPath::output($projectRoot, $value)->relative;
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException(
                sprintf('Preset option "%s" must be a confined project-relative path.', $name),
                previous: $exception,
            );
        }
    }

    /** @return list<string> */
    private function stringList(string $name, mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException(sprintf('Preset option "%s" must be a list.', $name));
        }
        $normalized = [];
        foreach ($value as $entry) {
            $normalized[] = $this->string($name, $entry);
        }
        if (count($normalized) !== count(array_unique($normalized))) {
            throw new InvalidArgumentException(sprintf('Preset option "%s" must not contain duplicates.', $name));
        }

        return $normalized;
    }

    /** @return array<string, string> */
    private function namespaceMap(string $name, mixed $value): array
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new InvalidArgumentException(sprintf('Preset option "%s" must be a namespace mapping.', $name));
        }
        $normalized = [];
        foreach ($value as $alias => $namespace) {
            if (!is_string($alias) || preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/D', $alias) !== 1
                || !is_string($namespace) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D', $namespace) !== 1
            ) {
                throw new InvalidArgumentException(sprintf('Preset option "%s" contains an invalid namespace.', $name));
            }
            $normalized[$alias] = $namespace;
        }
        ksort($normalized, SORT_STRING);

        return $normalized;
    }
}
