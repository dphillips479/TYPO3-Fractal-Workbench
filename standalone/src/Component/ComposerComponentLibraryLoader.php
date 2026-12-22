<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use JsonException;
use Typo3Fractal\Configuration\ProjectConfigurationLoader;

/**
 * Data-only Composer discovery. It parses JSON and never includes project PHP,
 * invokes Composer scripts, or autoloads a class.
 */
final readonly class ComposerComponentLibraryLoader
{
    private const MAX_BYTES = 5_242_880;

    public function __construct(private ProjectConfigurationLoader $configurationLoader = new ProjectConfigurationLoader()) {}

    /** @return list<ComponentLibraryDescriptor> */
    public function load(string $projectRoot, string $metadataFile): array
    {
        $root = realpath($projectRoot);
        $file = realpath($metadataFile);
        if (!is_string($root) || !is_dir($root) || !is_string($file) || !is_file($file)
            || ($file !== $root && !str_starts_with($file, $root . DIRECTORY_SEPARATOR))
        ) {
            throw new \InvalidArgumentException('Composer library metadata must be a project-confined JSON file.');
        }
        $size = filesize($file);
        if (!is_int($size) || $size > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Composer library metadata exceeds the five MiB limit.');
        }
        $contents = file_get_contents($file);
        if (!is_string($contents)) {
            throw new \InvalidArgumentException('Composer library metadata is unreadable.');
        }
        try {
            $document = json_decode($contents, true, 128, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new \InvalidArgumentException('Composer library metadata is invalid JSON.', 0, $exception);
        }
        if (!is_array($document)) {
            throw new \InvalidArgumentException('Composer library metadata must be a JSON object or package list.');
        }

        $packages = isset($document['packages']) && is_array($document['packages'])
            ? $document['packages']
            : [$document];
        $descriptors = [];
        foreach ($packages as $package) {
            if (!is_array($package) || array_is_list($package)) {
                continue;
            }
            $name = $package['name'] ?? 'project/root';
            $extra = $package['extra']['typo3-fractal']['libraries'] ?? null;
            if (!is_string($name) || !is_array($extra) || $extra === [] || array_is_list($extra)) {
                continue;
            }
            $packageRoot = $this->packageRoot($root, dirname($file), $package['install_path'] ?? '.');
            $prefix = $packageRoot === $root ? '' : ltrim(substr($packageRoot, strlen($root)), DIRECTORY_SEPARATOR) . '/';
            $libraries = [];
            foreach ($extra as $id => $library) {
                if (!is_string($id) || !is_array($library) || array_is_list($library)) {
                    throw new \InvalidArgumentException('Composer component libraries must map stable IDs to data-only configuration.');
                }
                $libraries[$id] = $this->prefixPaths($library, $prefix);
            }
            $configuration = $this->configurationLoader->resolve($root, ['composer-metadata' => [
                'schemaVersion' => 1,
                'libraries' => $libraries,
            ]]);
            foreach ($configuration->libraries as $library) {
                $descriptor = ComponentLibraryDescriptor::fromConfiguration($library);
                $descriptors[] = new ComponentLibraryDescriptor(
                    $descriptor->id,
                    $descriptor->alias,
                    $descriptor->templateRootPaths,
                    $descriptor->partialRootPaths,
                    $descriptor->layoutRootPaths,
                    $descriptor->namespaces,
                    new ComponentLibrarySource(
                        ComponentLibrarySource::COMPOSER_METADATA,
                        'composer',
                        $name . ':' . basename($file),
                    ),
                    $descriptor->discoveryPolicy,
                    [$root],
                );
            }
        }

        return $descriptors;
    }

    private function packageRoot(string $projectRoot, string $metadataDirectory, mixed $installPath): string
    {
        if (!is_string($installPath) || $installPath === '' || str_contains($installPath, "\0")) {
            throw new \InvalidArgumentException('Composer install paths must be non-empty strings.');
        }
        $candidate = str_starts_with($installPath, DIRECTORY_SEPARATOR)
            ? $installPath
            : $metadataDirectory . DIRECTORY_SEPARATOR . $installPath;
        $canonical = realpath($candidate);
        if (!is_string($canonical) || !is_dir($canonical)
            || ($canonical !== $projectRoot && !str_starts_with($canonical, $projectRoot . DIRECTORY_SEPARATOR))
        ) {
            throw new \InvalidArgumentException('Composer package roots must remain inside the project root.');
        }

        return $canonical;
    }

    /** @param array<string, mixed> $library @return array<string, mixed> */
    private function prefixPaths(array $library, string $prefix): array
    {
        if (!isset($library['paths']) || !is_array($library['paths']) || array_is_list($library['paths'])) {
            return $library;
        }
        foreach (['templates', 'partials', 'layouts'] as $kind) {
            if (!isset($library['paths'][$kind]) || !is_array($library['paths'][$kind])) {
                continue;
            }
            $library['paths'][$kind] = array_map(
                static fn (mixed $path): mixed => is_string($path) ? $prefix . ltrim($path, '/') : $path,
                $library['paths'][$kind],
            );
        }

        return $library;
    }
}
