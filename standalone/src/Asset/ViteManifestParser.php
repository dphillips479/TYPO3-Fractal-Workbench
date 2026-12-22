<?php

declare(strict_types=1);

namespace Typo3Fractal\Asset;

use JsonException;
use Typo3Fractal\Configuration\ProjectPath;

/** @internal Converts a bounded raw Vite manifest to the existing simple asset document. */
final readonly class ViteManifestParser
{
    public function __construct(
        private string $projectRoot,
        private ProjectPath $manifest,
        private string $publicBase = '/',
    ) {
        new \Typo3Fractal\Configuration\AssetPublicBase($publicBase);
    }

    /**
     * @param array<string, mixed> $document
     * @param list<string> $selectedEntrypoints
     * @return array{schemaVersion: int, assets: list<array<string, mixed>>, entrypointSources: array<string,list<string>>}
     */
    public function parse(array $document, array $selectedEntrypoints = []): array
    {
        if ($document === []) {
            throw new JsonException('Vite manifests must declare at least one chunk.');
        }

        $chunks = [];
        foreach ($document as $key => $definition) {
            if (!is_string($key) || !$this->safeRelativePath($key)
                || !is_array($definition) || array_is_list($definition)
            ) {
                throw new JsonException('Vite manifest chunk declarations are invalid.');
            }
            $allowed = ['file', 'name', 'names', 'src', 'isEntry', 'isDynamicEntry', 'imports', 'dynamicImports', 'css', 'assets'];
            if (array_diff(array_keys($definition), $allowed) !== []) {
                throw new JsonException('Vite manifest chunk fields are unsupported.');
            }
            if (!isset($definition['file']) || !is_string($definition['file'])) {
                throw new JsonException('Vite manifest chunks require an output file.');
            }
            foreach (['name', 'src'] as $field) {
                if (isset($definition[$field]) && !is_string($definition[$field])) {
                    throw new JsonException('Vite manifest chunk names and sources must be strings.');
                }
            }
            foreach (['isEntry', 'isDynamicEntry'] as $field) {
                if (isset($definition[$field]) && !is_bool($definition[$field])) {
                    throw new JsonException('Vite manifest entry flags must be booleans.');
                }
            }
            if (array_key_exists('names', $definition)) {
                if (!$this->isStringList($definition['names']) || count($definition['names']) > 128) {
                    throw new JsonException('Vite output names must be a bounded string list.');
                }
                foreach ($definition['names'] as $name) {
                    if ($name === '' || strlen($name) > 1024 || preg_match('/[\x00-\x1f\x7f]/', $name) === 1) {
                        throw new JsonException('Vite output names must contain bounded printable metadata.');
                    }
                }
            }
            foreach (['imports', 'dynamicImports', 'css', 'assets'] as $field) {
                if (isset($definition[$field]) && !$this->isStringList($definition[$field])) {
                    throw new JsonException('Vite manifest dependency fields must be string lists.');
                }
            }

            $file = $this->outputFile($definition['file']);
            foreach ([...($definition['css'] ?? []), ...($definition['assets'] ?? [])] as $relatedFile) {
                $this->outputFile($relatedFile);
            }
            $chunks[$key] = [
                'file' => $file,
                'name' => $definition['name'] ?? null,
                'src' => $definition['src'] ?? null,
                'isEntry' => $definition['isEntry'] ?? false,
                'imports' => $definition['imports'] ?? [],
                'dynamicImports' => $definition['dynamicImports'] ?? [],
                'css' => array_map($this->outputFile(...), $definition['css'] ?? []),
                'assets' => array_map($this->outputFile(...), $definition['assets'] ?? []),
            ];
        }

        foreach ($chunks as $chunk) {
            foreach ([...$chunk['imports'], ...$chunk['dynamicImports']] as $dependency) {
                if (!isset($chunks[$dependency])) {
                    throw new JsonException('Vite manifest chunk dependencies must reference declared chunks.');
                }
            }
        }

        $friendlyAliases = [];
        $aliasCounts = [];
        foreach ($chunks as $key => $chunk) {
            if (!$chunk['isEntry']) {
                continue;
            }
            $friendly = $this->entryAlias($key, $chunk['name']);
            $friendlyAliases[$key] = $friendly;
            $aliasCounts[$friendly] = ($aliasCounts[$friendly] ?? 0) + 1;
        }
        $entryAliases = [];
        $entrypointSources = [];
        foreach ($friendlyAliases as $key => $friendly) {
            $alias = $aliasCounts[$friendly] === 1 ? $friendly : 'vite-source.' . hash('sha256', $key);
            if (isset($entryAliases[$alias])) throw new JsonException('Vite manifest logical entry identities conflict.');
            $entryAliases[$alias] = $key;
            foreach (array_unique([$key, $chunks[$key]['src'] ?? $key]) as $source) {
                if (!$this->safeSourceReference($source)) throw new JsonException('Vite entry source references must be exact normalized relative or EXT: identifiers.');
                if (isset($entrypointSources[$source]) && $entrypointSources[$source] !== [$alias]) throw new JsonException('Vite entry source references are ambiguous.');
                $entrypointSources[$source] = [$alias];
            }
        }
        foreach ($entryAliases as $alias => $key) {
            $alias = (string)$alias;
            $friendly = $friendlyAliases[$key];
            $entrypointSources[$friendly] = array_values(array_unique([...($entrypointSources[$friendly] ?? []), $alias]));
        }
        if ($entryAliases === []) {
            throw new JsonException('Vite manifests must declare at least one entry chunk.');
        }

        /** @var array<string, array<string, true>> $entrypointsByChunk */
        $entrypointsByChunk = [];
        $eagerChunks = [];
        $eagerEntryKeys = [];
        foreach ($entryAliases as $alias => $entryKey) {
            $alias = (string)$alias;
            $this->markReachable($entryKey, $alias, $chunks, $entrypointsByChunk, true);
            if ($selectedEntrypoints === [] || in_array($alias, $selectedEntrypoints, true)) {
                $eagerEntryKeys[$entryKey] = true;
                $this->markReachable($entryKey, $alias, $chunks, $eagerChunks, false);
            }
        }

        /** @var array<string, array<string, true>> $entrypointsByCss */
        $entrypointsByCss = [];
        $eagerCss = [];
        $entrypointsByResource = [];
        foreach ($entrypointsByChunk as $key => $aliases) {
            foreach ($chunks[$key]['css'] as $css) {
                foreach (array_keys($aliases) as $alias) {
                    $entrypointsByCss[$css][$alias] = true;
                }
                if (isset($eagerChunks[$key])) {
                    $eagerCss[$css] = true;
                }
            }
            foreach ($chunks[$key]['assets'] as $resource) {
                foreach (array_keys($aliases) as $alias) {
                    $entrypointsByResource[$resource][$alias] = true;
                }
            }
        }

        // With cssCodeSplit disabled Vite emits a global style.css record
        // without linking it from entry chunks. Keep that stylesheet available
        // for every entry rather than silently dropping the build's styling.
        foreach ($chunks as $key => $chunk) {
            if ($key === 'style.css' && !$chunk['isEntry'] && $this->type($chunk['file']) === AssetType::STYLESHEET) {
                $entrypointsByCss[$chunk['file']] = [];
                $eagerCss[$chunk['file']] = true;
            }
        }

        if (count($entrypointsByCss) > 1000) {
            throw new JsonException('Vite manifests may declare at most 1000 stylesheets.');
        }
        $assets = [];
        foreach ($entrypointsByCss as $file => $aliases) {
            $assets[] = [
                'id' => $this->assetId('style', $file),
                'type' => AssetType::STYLESHEET,
                'uri' => $this->uri($file),
                'localSource' => $file,
                'entrypoints' => $this->sortedKeys($aliases),
                'order' => -1000 + count($assets),
                'inject' => isset($eagerCss[$file]),
            ];
        }
        foreach ($entrypointsByResource as $file => $aliases) {
            $assets[] = [
                'id' => $this->assetId($this->idKind($file), $file),
                'type' => $this->type($file),
                'uri' => $this->uri($file),
                'localSource' => $file,
                'entrypoints' => $this->sortedKeys($aliases),
                'inject' => false,
            ];
        }
        foreach ($entrypointsByChunk as $key => $aliases) {
            $chunk = $chunks[$key];
            $type = $this->type($chunk['file']);
            $dependencies = [];
            foreach ($chunk['imports'] as $import) {
                if (isset($entrypointsByChunk[$import])) {
                    $dependencies[] = $this->assetId($this->idKind($chunks[$import]['file']), $chunks[$import]['file']);
                }
            }
            foreach ($chunk['css'] as $css) {
                $dependencies[] = $this->assetId('style', $css);
            }
            $dependencies = array_values(array_unique($dependencies));
            sort($dependencies, SORT_STRING);
            $assets[] = [
                'id' => $this->assetId($this->idKind($chunk['file']), $chunk['file']),
                'type' => $type,
                'uri' => $this->uri($chunk['file']),
                'localSource' => $chunk['file'],
                'dependencies' => $dependencies,
                'entrypoints' => $this->sortedKeys($aliases),
                'inject' => $type === AssetType::STYLESHEET
                    ? isset($eagerChunks[$key])
                    : (isset($eagerEntryKeys[$key]) && $type === AssetType::MODULE_SCRIPT),
            ];
        }

        // A file can be a CSS entry, an imported chunk and a related resource
        // simultaneously. Publish one descriptor with all reachability metadata.
        $unique = [];
        foreach ($assets as $asset) {
            $id = $asset['id'];
            if (!isset($unique[$id])) {
                $unique[$id] = $asset;
                continue;
            }
            $existing = $unique[$id];
            if ($existing['uri'] !== $asset['uri'] || $existing['localSource'] !== $asset['localSource']) {
                throw new JsonException('Vite output asset identities collide.');
            }
            foreach (['entrypoints', 'dependencies'] as $field) {
                $values = array_values(array_unique([...($existing[$field] ?? []), ...($asset[$field] ?? [])]));
                if ($field === 'dependencies') {
                    $values = array_values(array_diff($values, [$id]));
                }
                sort($values, SORT_STRING);
                $existing[$field] = $values;
            }
            $existing['inject'] = $existing['inject'] || $asset['inject'];
            if (isset($asset['order'])) {
                $existing['order'] = min($existing['order'] ?? $asset['order'], $asset['order']);
            }
            $unique[$id] = $existing;
        }

        return ['schemaVersion' => 1, 'assets' => array_values($unique), 'entrypointSources' => $entrypointSources];
    }

    /**
     * @param array<string, array{file: string, name: ?string, isEntry: bool, imports: list<string>, dynamicImports: list<string>, css: list<string>, assets: list<string>}> $chunks
     * @param array<string, array<string, true>> $entrypointsByChunk
     */
    private function markReachable(string $key, string $alias, array $chunks, array &$entrypointsByChunk, bool $dynamic): void
    {
        if (isset($entrypointsByChunk[$key][$alias])) {
            return;
        }
        $entrypointsByChunk[$key][$alias] = true;
        $imports = $dynamic ? [...$chunks[$key]['imports'], ...$chunks[$key]['dynamicImports']] : $chunks[$key]['imports'];
        foreach ($imports as $import) {
            $this->markReachable($import, $alias, $chunks, $entrypointsByChunk, $dynamic);
        }
    }

    private function outputFile(string $file): string
    {
        if (!$this->safeRelativePath($file)) {
            throw new JsonException('Vite manifest output paths must be normalized relative paths.');
        }
        $manifestDirectory = dirname($this->manifest->relative);
        $outputDirectory = basename($manifestDirectory) === '.vite'
            ? dirname($manifestDirectory)
            : $manifestDirectory;
        $relative = $outputDirectory === '.' ? $file : $outputDirectory . '/' . $file;

        return ProjectPath::file($this->projectRoot, $relative)->relative;
    }

    private function uri(string $projectRelativeFile): string
    {
        $manifestDirectory = dirname($this->manifest->relative);
        $outputDirectory = basename($manifestDirectory) === '.vite'
            ? dirname($manifestDirectory)
            : $manifestDirectory;
        $prefixLength = $outputDirectory === '.' ? 0 : strlen($outputDirectory) + 1;

        return $this->publicBase . substr($projectRelativeFile, $prefixLength);
    }

    private function type(string $file): string
    {
        return match (strtolower((string)pathinfo($file, PATHINFO_EXTENSION))) {
            'js', 'mjs' => AssetType::MODULE_SCRIPT,
            'css' => AssetType::STYLESHEET,
            'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'ico' => AssetType::IMAGE,
            'mp4', 'webm', 'mp3', 'ogg', 'oga', 'ogv', 'wav', 'm4a' => AssetType::MEDIA,
            'woff', 'woff2', 'ttf', 'otf' => AssetType::FONT,
            default => throw new JsonException('Vite resource types are unsupported.'),
        };
    }

    private function idKind(string $file): string
    {
        return match ($this->type($file)) {
            AssetType::STYLESHEET => 'style',
            AssetType::MODULE_SCRIPT => 'module',
            default => $this->type($file),
        };
    }

    private function assetId(string $kind, string $file): string
    {
        return 'vite.' . $kind . '.' . substr(hash('sha256', $file), 0, 16);
    }

    private function entryAlias(string $key, ?string $name): string
    {
        if (is_string($name) && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/D', $name) === 1) {
            return $name;
        }
        $alias = (string)pathinfo(basename($key), PATHINFO_FILENAME);
        $alias = preg_replace('/[^a-zA-Z0-9._-]+/', '-', $alias) ?? '';
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/D', $alias) !== 1) {
            throw new JsonException('Vite entry chunks require a safe unique name.');
        }

        return $alias;
    }

    /** @return list<string> */
    private function sortedKeys(array $values): array
    {
        $keys = array_keys($values);
        sort($keys, SORT_STRING);

        return $keys;
    }

    private function isStringList(mixed $value): bool
    {
        return is_array($value)
            && array_is_list($value)
            && array_filter($value, static fn (mixed $item): bool => !is_string($item)) === [];
    }

    private function safeSourceReference(string $source): bool
    {
        if (str_starts_with($source, 'EXT:')) {
            if (preg_match('~^EXT:[a-z0-9_-]+/(.+)$~D', $source, $match) !== 1) return false;
            $source = $match[1];
        } elseif (str_contains($source, ':')) return false;
        return $this->safeRelativePath($source) && $this->safeRelativePath(rawurldecode($source));
    }

    private function safeRelativePath(string $path): bool
    {
        return $path !== ''
            && !str_starts_with($path, '/')
            && !str_contains($path, '\\')
            && !str_contains($path, "\0")
            && preg_match('/^[A-Za-z]:/', $path) !== 1
            && !in_array('..', explode('/', $path), true)
            && !in_array('.', explode('/', $path), true)
            && preg_match('/[?#\x00-\x1F\x7F<>"\']/', $path) !== 1;
    }
}
