<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ProjectPath implements JsonSerializable
{
    private function __construct(
        public string $relative,
        private string $resolved,
        private string $projectRoot,
    ) {}

    public static function directory(string $projectRoot, string $relative): self
    {
        return self::resolve($projectRoot, $relative, 'directory', true);
    }

    public static function file(string $projectRoot, string $relative): self
    {
        return self::resolve($projectRoot, $relative, 'file', true);
    }

    public static function output(string $projectRoot, string $relative): self
    {
        return self::resolve($projectRoot, $relative, 'output', false);
    }

    public function absolute(): string
    {
        return $this->resolved;
    }

    public function projectRoot(): string
    {
        return $this->projectRoot;
    }

    public function jsonSerialize(): string
    {
        return $this->relative;
    }

    private static function resolve(
        string $projectRoot,
        string $relative,
        string $kind,
        bool $mustExist,
    ): self {
        $root = realpath($projectRoot);
        if ($root === false || !is_dir($root)) {
            throw new InvalidArgumentException('The project root must be an existing directory.');
        }
        $segments = explode('/', $relative);
        if ($relative === '' || str_contains($relative, "\0") || str_contains($relative, '\\')
            || str_starts_with($relative, '/') || preg_match('/^[A-Za-z]:/', $relative) === 1
            || in_array('..', $segments, true)
            || ($relative !== '.' && in_array('.', $segments, true))
        ) {
            throw new InvalidArgumentException('Configured paths must be normalized project-relative paths without traversal.');
        }
        $normalized = trim(preg_replace('~/+~', '/', $relative) ?? $relative, '/');
        $normalized = $normalized === '' ? '.' : $normalized;
        $candidate = $normalized === '.' ? $root : $root . '/' . $normalized;

        if ($mustExist) {
            $resolved = realpath($candidate);
            $validType = $kind === 'file' ? is_file($candidate) : is_dir($candidate);
            if ($resolved === false || !$validType || is_link($candidate)) {
                throw new InvalidArgumentException(sprintf('Configured %s paths must exist and may not be symlinks.', $kind));
            }
        } else {
            $resolved = $candidate;
            $existingParent = is_dir($candidate) ? $candidate : dirname($candidate);
            while (!file_exists($existingParent) && $existingParent !== dirname($existingParent)) {
                $existingParent = dirname($existingParent);
            }
            $parent = realpath($existingParent);
            if ($parent === false || is_link($candidate)
                || ($parent !== $root && !str_starts_with($parent, $root . '/'))
            ) {
                throw new InvalidArgumentException('Configured output paths must resolve through an existing project directory.');
            }
        }
        if ($resolved !== $root && !str_starts_with($resolved, $root . '/')) {
            throw new InvalidArgumentException('Configured paths must remain inside the project root.');
        }

        return new self($normalized, $resolved, $root);
    }
}
