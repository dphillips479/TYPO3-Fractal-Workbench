<?php

declare(strict_types=1);

namespace Typo3Fractal\Export;

use JsonException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

use const DIRECTORY_SEPARATOR;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const SORT_STRING;

final class ExportBundleVerifier
{
    /** @return array<string, mixed> */
    public function verify(string $bundleDirectory): array
    {
        $root = realpath($bundleDirectory);
        if (!is_string($root) || !is_dir($bundleDirectory) || is_link($bundleDirectory)) {
            throw new RuntimeException('The export bundle must be an existing non-symlink directory.');
        }
        try {
            $manifest = json_decode($this->read($root . '/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('The export bundle manifest is invalid JSON.', 0, $exception);
        }
        if (!is_array($manifest)
            || ($manifest['schemaVersion'] ?? null) !== 2
            || ($manifest['schema'] ?? null) !== 'export-manifest-v2.schema.json'
            || ExportProfile::tryFrom((string)($manifest['profile'] ?? '')) === null
            || !is_array($manifest['files'] ?? null)
            || !is_array($manifest['components'] ?? null)
            || !is_array($manifest['assets'] ?? null)
            || !is_string($manifest['bundleDigest'] ?? null)
        ) {
            throw new RuntimeException('The export bundle does not satisfy manifest v2.');
        }
        $this->assertManifestShape($manifest);
        $bundleDigest = $manifest['bundleDigest'];
        unset($manifest['bundleDigest']);
        if (!hash_equals($bundleDigest, $this->digest($manifest))) {
            throw new RuntimeException('The export bundle manifest digest does not match its content.');
        }
        $manifest['bundleDigest'] = $bundleDigest;

        $expectedFiles = $this->files($root);
        if ($expectedFiles !== $manifest['files']) {
            throw new RuntimeException('The export bundle inventory does not exactly match its files.');
        }
        $inventory = [];
        foreach ($manifest['files'] as $file) {
            if (!is_array($file)
                || !is_string($file['path'] ?? null)
                || !is_string($file['sha256'] ?? null)
                || !is_int($file['bytes'] ?? null)
            ) {
                throw new RuntimeException('The export bundle file inventory is invalid.');
            }
            if (isset($inventory[$file['path']])) {
                throw new RuntimeException('The export bundle file inventory contains a duplicate path.');
            }
            $inventory[$file['path']] = true;
            $path = $this->path($root, $file['path']);
            $hash = is_file($path) && !is_link($path) ? hash_file('sha256', $path) : false;
            if (!is_string($hash) || !hash_equals($file['sha256'], 'sha256:' . $hash)) {
                throw new RuntimeException('An export bundle artifact failed digest validation.');
            }
            if ($file['bytes'] !== filesize($path)) {
                throw new RuntimeException('An export bundle artifact failed size validation.');
            }
        }
        foreach ($manifest['components'] as $component) {
            if (!is_array($component)) {
                throw new RuntimeException('The export bundle component inventory is invalid.');
            }
            foreach (['html', 'preview', 'documentation', 'template', 'scenario', 'policy'] as $field) {
                $path = $component[$field] ?? null;
                if ($path !== null && (!is_string($path) || !isset($inventory[$path]))) {
                    throw new RuntimeException('An export bundle component references an uninventoried artifact.');
                }
            }
        }
        foreach ($manifest['assets'] as $asset) {
            foreach (['outputPath', 'publicPath'] as $field) {
                $outputPath = is_array($asset) ? ($asset[$field] ?? null) : null;
                if ($outputPath !== null && (!is_string($outputPath) || !isset($inventory[$outputPath]))) {
                    throw new RuntimeException('An export bundle asset references an uninventoried artifact.');
                }
            }
        }

        return $manifest;
    }

    /** @param array<string, mixed> $manifest */
    private function assertManifestShape(array $manifest): void
    {
        $keys = array_keys($manifest);
        sort($keys, SORT_STRING);
        $expectedKeys = [
            'assetDigest',
            'assets',
            'backend',
            'bundleDigest',
            'components',
            'configurationDigest',
            'contractDigest',
            'files',
            'profile',
            'portability',
            'schema',
            'schemaVersion',
            'tool',
        ];
        sort($expectedKeys, SORT_STRING);
        $legacyExpectedKeys = array_values(array_filter(
            $expectedKeys,
            static fn (string $key): bool => $key !== 'portability',
        ));
        if ($keys !== $expectedKeys && $keys !== $legacyExpectedKeys) {
            throw new RuntimeException('The export bundle manifest has missing or unknown top-level fields.');
        }
        foreach (['configurationDigest', 'contractDigest', 'assetDigest', 'bundleDigest'] as $field) {
            $this->assertDigest($manifest[$field] ?? null);
        }
        $tool = $manifest['tool'] ?? null;
        if (!is_array($tool)
            || array_keys($tool) !== ['name', 'version']
            || ($tool['name'] ?? null) !== 'dphillips/typo3-fractal'
            || !is_string($tool['version'] ?? null)
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._+-]{0,63}$/D', $tool['version']) !== 1
        ) {
            throw new RuntimeException('The export bundle producer metadata is invalid.');
        }
        $backend = $manifest['backend'] ?? null;
        if (!is_array($backend)
            || array_keys($backend) !== ['id', 'capabilities', 'capabilityDigest']
            || !is_string($backend['id'] ?? null)
            || preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $backend['id']) !== 1
            || !is_array($backend['capabilities'] ?? null)
        ) {
            throw new RuntimeException('The export bundle backend metadata is invalid.');
        }
        $this->assertDigest($backend['capabilityDigest'] ?? null);
        foreach ($backend['capabilities'] as $capability => $supported) {
            if (!is_string($capability) || !is_bool($supported)) {
                throw new RuntimeException('The export bundle capability metadata is invalid.');
            }
        }
        if (isset($manifest['portability'])) {
            $portability = $manifest['portability'];
            if (!is_array($portability)
                || array_keys($portability) !== ['selfContained', 'runtimeRequired', 'notice']
                || !is_bool($portability['selfContained'] ?? null)
                || (($portability['runtimeRequired'] ?? null) !== null && !is_string($portability['runtimeRequired']))
                || !is_string($portability['notice'] ?? null)
                || trim($portability['notice']) === ''
            ) {
                throw new RuntimeException('The export bundle portability notice is invalid.');
            }
        }
        $profile = ExportProfile::from($manifest['profile']);
        $identifiers = [];
        foreach ($manifest['components'] as $component) {
            $componentKeys = is_array($component) ? array_keys($component) : [];
            if ($componentKeys !== [
                'identifier',
                'displayName',
                'contractDigest',
                'html',
                'preview',
                'documentation',
                'documentationLocale',
                'template',
                'scenario',
                'policy',
            ]
                || !is_string($component['identifier'] ?? null)
                || !is_string($component['displayName'] ?? null)
                || isset($identifiers[$component['identifier']])
            ) {
                throw new RuntimeException('The export bundle component metadata is invalid or ambiguous.');
            }
            $identifiers[$component['identifier']] = true;
            $this->assertDigest($component['contractDigest'] ?? null);
            $locale = $component['documentationLocale'] ?? null;
            if (!is_array($locale)
                || array_keys($locale) !== ['requested', 'effective', 'available', 'fallbackUsed', 'diagnostics']
                || !is_string($locale['requested'])
                || !is_string($locale['effective'])
                || !is_array($locale['available'])
                || count(array_filter($locale['available'], 'is_string')) !== count($locale['available'])
                || !is_bool($locale['fallbackUsed'])
                || !is_array($locale['diagnostics'])
            ) {
                throw new RuntimeException('The export bundle documentation locale metadata is invalid.');
            }
            foreach (['html', 'preview'] as $field) {
                if (!is_string($component[$field] ?? null)) {
                    throw new RuntimeException('The export bundle component is missing a rendered artifact.');
                }
            }
            foreach (['documentation', 'template', 'scenario', 'policy'] as $field) {
                if (($component[$field] ?? null) !== null && !is_string($component[$field])) {
                    throw new RuntimeException('The export bundle component has an invalid optional artifact.');
                }
            }
            if ($profile === ExportProfile::RENDERED
                && ($component['documentation'] !== null
                    || $component['template'] !== null
                    || $component['scenario'] !== null
                    || $component['policy'] !== null)
            ) {
                throw new RuntimeException('A rendered export bundle contains review or source artifacts.');
            }
            if ($profile === ExportProfile::REVIEW && $component['template'] !== null) {
                throw new RuntimeException('A review export bundle contains source templates.');
            }
        }
    }

    private function assertDigest(mixed $digest): void
    {
        if (!is_string($digest) || preg_match('/^sha256:[0-9a-f]{64}$/D', $digest) !== 1) {
            throw new RuntimeException('The export bundle contains an invalid digest.');
        }
    }

    /** @return list<array{path: string, sha256: string, bytes: int, kind: string}> */
    private function files(string $root): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile() || $file->isLink()) {
                continue;
            }
            $path = $file->getPathname();
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root) + 1));
            if ($relative === 'manifest.json') {
                continue;
            }
            $bytes = filesize($path);
            $hash = hash_file('sha256', $path);
            if (!is_int($bytes) || !is_string($hash)) {
                throw new RuntimeException('Could not digest an export bundle artifact.');
            }
            $files[] = [
                'path' => $relative,
                'sha256' => 'sha256:' . $hash,
                'bytes' => $bytes,
                'kind' => $this->kind($relative),
            ];
        }
        usort($files, static fn (array $left, array $right): int => strcmp($left['path'], $right['path']));

        return $files;
    }

    private function kind(string $path): string
    {
        return match (true) {
            $path === 'export-manifest-v2.schema.json' => 'schema',
            str_starts_with($path, 'components/') && str_ends_with($path, '/index.html') => 'rendered',
            str_starts_with($path, 'components/') => 'preview',
            str_starts_with($path, 'assets/') => 'asset',
            str_starts_with($path, 'documentation/') => 'documentation',
            str_starts_with($path, 'templates/') => 'template',
            str_starts_with($path, 'metadata/scenarios/') => 'scenario',
            str_starts_with($path, 'metadata/policies/') => 'policy',
            default => 'artifact',
        };
    }

    private function path(string $root, string $relative): string
    {
        $relative = str_replace('\\', '/', $relative);
        if ($relative === ''
            || str_starts_with($relative, '/')
            || str_contains($relative, "\0")
            || str_contains($relative, '/../')
            || str_starts_with($relative, '../')
            || preg_match('/^[A-Za-z]:/', $relative) === 1
        ) {
            throw new RuntimeException('The export bundle contains an unsafe artifact path.');
        }

        return $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    private function read(string $path): string
    {
        $contents = file_get_contents($path);
        if (!is_string($contents)) {
            throw new RuntimeException('Could not read an export bundle artifact.');
        }

        return $contents;
    }

    private function digest(mixed $value): string
    {
        try {
            $json = json_encode($this->canonicalize($value), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Could not verify the deterministic export bundle digest.', 0, $exception);
        }

        return 'sha256:' . hash('sha256', $json);
    }

    private function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
