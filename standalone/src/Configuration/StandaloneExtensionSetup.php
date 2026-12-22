<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use JsonException;

/** Detects portable setup data along one explicitly selected component path. */
final readonly class StandaloneExtensionSetup
{
    private const MAX_BYTES = 1_048_576;

    public function __construct(private LiteralPhpArrayReader $php = new LiteralPhpArrayReader()) {}

    /**
     * @return array{alias:string,paths:array{templates:list<string>,partials?:list<string>,layouts?:list<string>},namespaces?:array<string,string>}
     */
    public function detect(string $projectRoot, string $componentsRelativePath): array
    {
        $selected = ProjectPath::directory($projectRoot, $componentsRelativePath);
        $project = $selected->projectRoot();
        [$extension, $extensionKey] = $this->extension($project, $selected->absolute());
        $paths = ['templates' => [$selected->relative]];
        $alias = 'fr';
        $namespaces = [];
        if ($extension !== null) {
            $collections = $this->metadata($project, $extension, 'Configuration/Fluid/ComponentCollections.php');
            $registered = $this->metadata($project, $extension, 'Configuration/Fluid/Namespaces.php');
            $knownCollections = [];
            $matches = [];
            foreach ($collections as $namespace => $definition) {
                $namespace = $this->namespace($namespace);
                if (isset($knownCollections[$namespace]) || !is_array($definition)) $this->fail('Component collection definitions must have unique namespace keys and literal arrays.');
                $knownCollections[$namespace] = true;
                $roots = $this->pathValues($definition['templatePaths'] ?? []);
                foreach ($roots as $identifier) {
                    if (!str_starts_with($identifier, 'EXT:' . $extensionKey . '/')) continue;
                    $root = $this->resolvePath($project, $extension, $extensionKey, $identifier);
                    if ($root->absolute() === $selected->absolute()) {
                        $matches[$namespace] = $definition;
                    }
                }
            }
            if (count($matches) > 1) $this->fail('More than one component collection declares the selected template path.');
            if ($knownCollections !== [] && $matches === []) $this->fail('No literal component collection matches the selected template path.');
            $collection = $matches === [] ? null : array_key_first($matches);
            $aliases = [];
            foreach ($registered as $name => $values) {
                if (!is_string($name) || preg_match('/^[a-z][a-z0-9]*$/D', $name) !== 1) $this->fail('Fluid aliases must be lowercase alphanumeric identifiers.');
                if (is_string($values)) $values = [$values];
                if (!is_array($values) || count($values) !== 1) $this->fail('A detected Fluid alias must declare exactly one namespace.');
                $namespace = $this->namespace(array_values($values)[0]);
                if ($name === 'f' && in_array($namespace, ['TYPO3\\CMS\\Fluid\\ViewHelpers', 'TYPO3Fluid\\Fluid\\ViewHelpers'], true)) continue;
                if (isset($knownCollections[$namespace])) {
                    if ($namespace === $collection) $aliases[] = $name;
                    continue;
                }
                // A foreign collection class and a helper namespace have the same
                // string representation. Never autoload PHP to guess their kind.
                if (!str_ends_with($namespace, '\\ViewHelpers')) $this->fail('A namespace is not a declared collection or an unambiguous ViewHelpers namespace.');
                $namespaces[$name] = $namespace;
            }
            if ($collection !== null) {
                if (count($aliases) !== 1 || $aliases[0] === 'f') $this->fail('The selected component collection requires exactly one non-reserved Fluid alias.');
                $alias = $aliases[0];
                $definition = $matches[$collection];
                $paths['templates'] = $this->resolvedPaths($project, $extension, $extensionKey, $definition['templatePaths']);
                foreach (['partials' => 'partialPaths', 'layouts' => 'layoutPaths'] as $target => $field) {
                    if (array_key_exists($field, $definition)) {
                        $declared = $this->resolvedPaths($project, $extension, $extensionKey, $definition[$field]);
                        if ($declared !== []) $paths[$target] = $declared;
                    }
                }
            }
        }
        $conventionRoot = $extension ?? $project;
        foreach (['partials' => 'Partials', 'layouts' => 'Layouts'] as $target => $directory) {
            if (isset($paths[$target])) continue;
            $candidate = $conventionRoot . '/Resources/Private/' . $directory;
            if (!file_exists($candidate) && !is_link($candidate)) continue;
            $path = ProjectPath::directory($project, $this->relative($project, $candidate));
            $paths[$target] = [$path->relative];
        }
        if (isset($namespaces[$alias])) $this->fail('The detected component alias also names a ViewHelper namespace.');
        ksort($namespaces, SORT_STRING);
        return ['alias' => $alias, 'paths' => $paths, ...($namespaces === [] ? [] : ['namespaces' => $namespaces])];
    }

    /** @return array{?string,?string} */
    private function extension(string $project, string $selected): array
    {
        $directory = $selected;
        for ($ancestors = 0; $ancestors < 64; ++$ancestors) {
            $candidate = $directory . '/composer.json';
            if (file_exists($candidate) || is_link($candidate)) {
                $contents = $this->read($project, $candidate);
                try {
                    $composer = json_decode($contents, true, 22, JSON_THROW_ON_ERROR);
                } catch (JsonException $exception) {
                    throw new InvalidArgumentException('Composer metadata is not bounded valid JSON; provide explicit fractal.yaml configuration.', 0, $exception);
                }
                if (!is_array($composer) || ($composer !== [] && array_is_list($composer))) $this->fail('Composer metadata must be an object.');
                $nodes = 0;
                $this->boundedTree($composer, 0, $nodes);
                if (isset($composer['extra']) && !is_array($composer['extra'])) $this->fail('Composer extra metadata must be an object.');
                $typo3 = $composer['extra']['typo3/cms'] ?? [];
                if (!is_array($typo3)) $this->fail('Composer TYPO3 metadata must be an object.');
                if (array_key_exists('extension-key', $typo3)) {
                    $key = $typo3['extension-key'];
                    if (!is_string($key) || strlen($key) > 128 || preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $key) !== 1) $this->fail('The Composer TYPO3 extension key is invalid.');
                    return [$directory, $key];
                }
            }
            foreach (['ComponentCollections.php', 'Namespaces.php'] as $file) {
                $metadata = $directory . '/Configuration/Fluid/' . $file;
                if (file_exists($metadata) || is_link($metadata)) $this->fail('TYPO3 Fluid metadata requires a Composer extra.typo3/cms.extension-key declaration for safe automatic setup.');
            }
            if ($directory === $project) return [null, null];
            $directory = dirname($directory);
        }
        $this->fail('The selected component path has too many ancestors for bounded metadata detection.');
    }

    /** @return array<array-key,mixed> */
    private function metadata(string $project, string $extension, string $relative): array
    {
        $candidate = $extension . '/' . $relative;
        if (!file_exists($candidate) && !is_link($candidate)) return [];
        try {
            return $this->php->parse($this->read($project, $candidate));
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException($relative . ' must be a bounded literal PHP return array; provide explicit fractal.yaml configuration for dynamic or unsupported metadata.', 0, $exception);
        }
    }

    private function read(string $project, string $candidate): string
    {
        $path = ProjectPath::file($project, $this->relative($project, $candidate));
        $contents = @file_get_contents($path->absolute(), false, null, 0, self::MAX_BYTES + 1);
        if (!is_string($contents) || strlen($contents) > self::MAX_BYTES) $this->fail('Metadata files must be readable and no larger than one MiB.');
        return $contents;
    }

    /** @return list<string> */
    private function pathValues(mixed $paths): array
    {
        if (!is_array($paths)) $this->fail('Component collection paths must be literal priority arrays.');
        foreach ($paths as $priority => $path) {
            if (!is_int($priority) || !is_string($path) || $path === '') $this->fail('Component collection paths require integer priorities and nonempty strings.');
        }
        ksort($paths, SORT_NUMERIC);
        return array_values($paths);
    }

    /** @return list<string> */
    private function resolvedPaths(string $project, string $extension, string $key, mixed $paths): array
    {
        $resolved = [];
        foreach ($this->pathValues($paths) as $identifier) {
            $path = $this->resolvePath($project, $extension, $key, $identifier);
            $resolved[$path->relative] = $path->relative;
        }
        return array_values($resolved);
    }

    private function resolvePath(string $project, string $extension, string $key, string $identifier): ProjectPath
    {
        $prefix = 'EXT:' . $key . '/';
        if (!str_starts_with($identifier, $prefix)) $this->fail('A selected collection contains a foreign or non-EXT path that cannot be resolved from the selected extension.');
        $path = substr($identifier, strlen($prefix));
        if ($path === '' || preg_match('/[\x00-\x1F\x7F]/', $path)) $this->fail('A declared component collection path is invalid.');
        try {
            return ProjectPath::directory($project, $this->relative($project, $extension . '/' . $path));
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException('A declared component collection path must exist and remain confined to the project without traversal or symlinks. Provide explicit fractal.yaml configuration.', 0, $exception);
        }
    }

    private function relative(string $project, string $path): string
    {
        if ($path === $project) return '.';
        if (!str_starts_with($path, $project . '/')) $this->fail('Detected metadata paths must remain inside the project root.');
        return substr($path, strlen($project) + 1);
    }

    private function namespace(mixed $namespace): string
    {
        if (!is_string($namespace)) $this->fail('Fluid namespaces must be literal namespace strings.');
        $namespace = ltrim($namespace, '\\');
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D', $namespace) !== 1) $this->fail('A Fluid namespace has invalid PHP namespace syntax.');
        return $namespace;
    }

    private function boundedTree(mixed $value, int $depth, int &$nodes): void
    {
        if (++$nodes > 5000 || $depth > 20) $this->fail('Composer metadata exceeds 20 levels or 5000 nodes.');
        if (is_array($value)) foreach ($value as $child) $this->boundedTree($child, $depth + 1, $nodes);
    }

    private function fail(string $reason): never
    {
        throw new InvalidArgumentException($reason . ' Provide explicit fractal.yaml configuration.');
    }
}
