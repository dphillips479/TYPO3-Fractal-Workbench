<?php

declare(strict_types=1);

namespace Typo3Fractal\Asset;

use JsonException;
use Throwable;
use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Adapter\Provider\AssetRequest;
use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Adapter\Provider\PreviewAssetDescriptor;
use Typo3Fractal\Adapter\Provider\PreviewAssetProviderInterface;
use Typo3Fractal\Configuration\ProjectPath;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final readonly class SimpleJsonManifestAssetProvider implements PreviewAssetProviderInterface
{
    private const MAX_BYTES = 1_048_576;
    private const MAX_NODES = 5_000;

    private ProjectPath $manifest;

    public function __construct(
        private AdapterDescriptor $descriptor,
        private string $projectRoot,
        string $manifest,
        private string $viteBase = '/',
        private array $entryPrefixes = [],
    ) {
        try {
            new \Typo3Fractal\Configuration\AssetPublicBase($viteBase);
            new AssetEntryPrefixes($entryPrefixes);
            $this->manifest = ProjectPath::file($projectRoot, $manifest);
        } catch (Throwable $exception) {
            throw $this->failure(
                'asset.manifest-unavailable',
                'The preview asset manifest is unavailable.',
                'Configure an existing project-confined JSON manifest.',
                $exception,
            );
        }
    }

    public function adapterDescriptor(): AdapterDescriptor
    {
        return $this->descriptor;
    }

    public function supports(AssetRequest $request): bool
    {
        return true;
    }

    public function assets(AssetRequest $request): PreviewAssetCollection
    {
        return $this->resolveAssets($request, false);
    }

    private function resolveAssets(AssetRequest $request, bool $demand): PreviewAssetCollection
    {
        try {
            $document = $this->readDocument($request->entrypoints);
            $assets = [];
            $entrypoints = [];
            $assetEntrypoints = [];
            foreach ($document['assets'] as $definition) {
                if (!is_array($definition) || array_is_list($definition)) {
                    throw new JsonException('Asset entries must be objects.');
                }
                [$asset, $entries] = $this->parseAsset($definition);
                $assets[] = $asset;
                $assetEntrypoints[$asset->id] = $entries;
                foreach ($entries as $entrypoint) {
                    $entrypoints[$entrypoint] = true;
                }
            }

            $complete = PreviewAssetCollection::fromCandidates($assets);
            $bindings = [];
            $canonicalAliases = [];
            foreach (array_keys($entrypoints) as $alias) {
                $alias = (string)$alias;
                $canonical = 'vite-entry.' . substr(hash('sha256', $this->descriptor->id . "\0" . $alias), 0, 32);
                $canonicalAliases[$canonical] = $alias;
                $bindings[$alias] = [$canonical];
            }
            foreach ($document['entrypointSources'] ?? [] as $source => $aliases) {
                foreach ($aliases as $alias) {
                    $canonical = array_search($alias, $canonicalAliases, true);
                    if ($canonical === false) throw new JsonException('Manifest source references an undeclared entrypoint.');
                    $bindings[$source] = array_values(array_unique([...($bindings[$source] ?? []), $canonical]));
                }
            }
            $bindings = (new AssetEntryPrefixes($this->entryPrefixes))->bind($bindings);
            $bind = function (PreviewAssetCollection $collection) use ($bindings, $canonicalAliases, $request): PreviewAssetCollection {
                if ($bindings === []) return $collection;
                return new PreviewAssetCollection($collection->assets, $bindings, function (array $entries) use ($canonicalAliases, $request): PreviewAssetCollection {
                    $aliases = [];
                    foreach ($entries as $entry) $aliases[] = $canonicalAliases[$entry];
                    return $this->resolveAssets(new AssetRequest($request->context, $aliases, $request->interactive), true);
                });
            };
            if ($request->entrypoints === [] && !$demand) {
                return $bind($complete);
            }
            foreach ($request->entrypoints as $entrypoint) {
                if (!isset($entrypoints[$entrypoint])) {
                    throw $this->failure(
                        'asset.entrypoint-missing',
                        'A requested preview asset entrypoint is unavailable.',
                        'Declare the entrypoint in the selected preview asset manifest.',
                    );
                }
            }

            $selected = [];
            foreach ($complete->assets as $asset) {
                $entries = $assetEntrypoints[$asset->id];
                if ($entries === [] || array_intersect($request->entrypoints, $entries) !== []) {
                    $selected[$asset->id] = $asset;
                }
            }
            $includeDependencies = function (PreviewAssetDescriptor $asset) use (&$includeDependencies, &$selected, $complete): void {
                foreach ($asset->dependencies as $dependency) {
                    if (isset($selected[$dependency])) {
                        continue;
                    }
                    $dependencyAsset = $complete->byId($dependency);
                    if ($dependencyAsset !== null) {
                        $selected[$dependency] = $dependencyAsset;
                        $includeDependencies($dependencyAsset);
                    }
                }
            };
            foreach (array_values($selected) as $asset) {
                $includeDependencies($asset);
            }

            return $bind(PreviewAssetCollection::fromCandidates($selected));
        } catch (DiagnosticException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw $this->failure(
                'asset.manifest-invalid',
                'The preview asset manifest is invalid or unavailable.',
                'Correct the bounded JSON manifest and keep every local path inside the project.',
                $exception,
            );
        }
    }

    /**
     * @param list<string> $entrypoints
     * @return array{schemaVersion: int, assets: list<mixed>, entrypointSources?: array<string,list<string>>}
     */
    private function readDocument(array $entrypoints): array
    {
        $size = filesize($this->manifest->absolute());
        if ($size === false || $size > self::MAX_BYTES) {
            throw new JsonException('Manifest size is invalid.');
        }
        $contents = file_get_contents($this->manifest->absolute());
        if ($contents === false || strlen($contents) > self::MAX_BYTES) {
            throw new JsonException('Manifest cannot be read safely.');
        }
        $this->assertNoDuplicateObjectKeys($contents);
        $document = json_decode($contents, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($document) || array_is_list($document)) {
            throw new JsonException('Manifest shape is unsupported.');
        }
        $nodes = 0;
        $countNodes = static function (mixed $value) use (&$countNodes, &$nodes): void {
            if (++$nodes > self::MAX_NODES) {
                throw new JsonException('Manifest contains too many values.');
            }
            if (is_array($value)) {
                foreach ($value as $child) {
                    $countNodes($child);
                }
            }
        };
        $countNodes($document);

        $isSimpleManifest = count($document) === 2
            && array_key_exists('schemaVersion', $document)
            && array_key_exists('assets', $document)
            && $document['schemaVersion'] === 1
            && is_array($document['assets'])
            && array_is_list($document['assets']);
        if (!$isSimpleManifest) {
            return (new ViteManifestParser($this->projectRoot, $this->manifest, $this->viteBase))->parse($document, $entrypoints);
        }

        return $document;
    }

    /**
     * @param array<string, mixed> $definition
     * @return array{PreviewAssetDescriptor, list<string>}
     */
    private function parseAsset(array $definition): array
    {
        $allowed = [
            'id', 'type', 'uri', 'integrity', 'media', 'mimeType', 'crossOrigin',
            'dependencies', 'order', 'attributes', 'inlineContent', 'localSource', 'entrypoints', 'inject',
        ];
        if (array_diff(array_keys($definition), $allowed) !== []) {
            throw new JsonException('Manifest asset fields are unsupported.');
        }
        foreach (['id', 'type'] as $required) {
            if (!isset($definition[$required]) || !is_string($definition[$required])) {
                throw new JsonException('Manifest asset fields are missing.');
            }
        }
        foreach (['uri', 'integrity', 'media', 'mimeType', 'crossOrigin', 'inlineContent', 'localSource'] as $nullableString) {
            if (array_key_exists($nullableString, $definition)
                && $definition[$nullableString] !== null
                && !is_string($definition[$nullableString])
            ) {
                throw new JsonException('Manifest asset string metadata is invalid.');
            }
        }
        $dependencies = $this->stringList($definition['dependencies'] ?? []);
        $entrypoints = $this->stringList($definition['entrypoints'] ?? []);
        foreach ($entrypoints as $entrypoint) {
            if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/D', $entrypoint) !== 1) {
                throw new JsonException('Manifest entrypoints must be safe stable IDs.');
            }
        }
        if (count($entrypoints) !== count(array_unique($entrypoints))) {
            throw new JsonException('Manifest entrypoints must be unique.');
        }
        $attributes = $definition['attributes'] ?? [];
        if (!is_array($attributes) || ($attributes !== [] && array_is_list($attributes))) {
            throw new JsonException('Manifest asset attributes must be an object.');
        }
        foreach ($attributes as $value) {
            if (!is_string($value) && !is_bool($value)) {
                throw new JsonException('Manifest asset attributes are invalid.');
            }
        }
        $order = $definition['order'] ?? 0;
        if (!is_int($order)) {
            throw new JsonException('Manifest asset order must be an integer.');
        }
        if (array_key_exists('inject', $definition) && !is_bool($definition['inject'])) {
            throw new JsonException('Manifest injection flags must be booleans.');
        }
        $localSource = isset($definition['localSource'])
            ? ProjectPath::file($this->projectRoot, $definition['localSource'])
            : null;
        $id = $definition['id'];

        return [new PreviewAssetDescriptor(
            $id,
            $definition['type'],
            $definition['uri'] ?? null,
            $definition['integrity'] ?? null,
            $attributes,
            $definition['media'] ?? null,
            $definition['mimeType'] ?? null,
            $definition['crossOrigin'] ?? null,
            $dependencies,
            $order,
            $definition['inlineContent'] ?? null,
            new AssetProvenance($this->descriptor->id, 'manifest', $this->manifest->relative . ':' . $id),
            $localSource,
            $definition['inject'] ?? true,
        ), $entrypoints];
    }

    /** @return list<string> */
    private function stringList(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new JsonException('Manifest asset lists are invalid.');
        }
        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new JsonException('Manifest asset lists accept only strings.');
            }
        }

        return $value;
    }

    private function failure(
        string $code,
        string $message,
        string $remediation,
        ?Throwable $previous = null,
    ): DiagnosticException {
        return new DiagnosticException([new Diagnostic(
            $code,
            DiagnosticSeverity::ERROR,
            'asset',
            $message,
            remediation: $remediation,
            adapterId: $this->descriptor->id,
        )], $previous);
    }

    private function assertNoDuplicateObjectKeys(string $json): void
    {
        /** @var list<array{type: string, keys: array<string, true>}> $stack */
        $stack = [];
        $length = strlen($json);
        for ($offset = 0; $offset < $length; ++$offset) {
            $character = $json[$offset];
            if ($character === '{') {
                $stack[] = ['type' => 'object', 'keys' => []];
                continue;
            }
            if ($character === '[') {
                $stack[] = ['type' => 'array', 'keys' => []];
                continue;
            }
            if ($character === '}' || $character === ']') {
                array_pop($stack);
                continue;
            }
            if ($character !== '"') {
                continue;
            }

            $start = $offset;
            while (++$offset < $length) {
                if ($json[$offset] === '\\') {
                    ++$offset;
                    continue;
                }
                if ($json[$offset] === '"') {
                    break;
                }
            }
            $next = $offset + 1;
            while ($next < $length && in_array($json[$next], [" ", "\t", "\r", "\n"], true)) {
                ++$next;
            }
            $stackIndex = array_key_last($stack);
            if ($next >= $length || $json[$next] !== ':' || $stackIndex === null || $stack[$stackIndex]['type'] !== 'object') {
                continue;
            }
            $key = json_decode(substr($json, $start, $offset - $start + 1), true, 2, JSON_THROW_ON_ERROR);
            if (!is_string($key) || isset($stack[$stackIndex]['keys'][$key])) {
                throw new JsonException('Manifest object keys must be unique.');
            }
            $stack[$stackIndex]['keys'][$key] = true;
        }
    }
}
