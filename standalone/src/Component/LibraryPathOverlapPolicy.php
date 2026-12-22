<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use const DIRECTORY_SEPARATOR;

/** Shared fail-closed path ownership rule for source merging and runtime catalogs. */
final class LibraryPathOverlapPolicy
{
    private function __construct() {}

    public static function conflicts(
        ComponentLibraryDescriptor $left,
        ComponentLibraryDescriptor $right,
    ): bool {
        foreach (self::ownedPaths($left) as $leftPath) {
            foreach (self::ownedPaths($right) as $rightPath) {
                if (!self::overlaps($leftPath['path'], $rightPath['path'])) {
                    continue;
                }
                if (!self::isExplicitlyPartitioned($left, $leftPath, $right, $rightPath)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<array{path: string, kind: string}> */
    private static function ownedPaths(ComponentLibraryDescriptor $library): array
    {
        return [
            ...array_map(static fn (string $path): array => ['path' => $path, 'kind' => 'template'], $library->templateRootPaths),
            ...array_map(static fn (string $path): array => ['path' => $path, 'kind' => 'partial'], $library->partialRootPaths),
            ...array_map(static fn (string $path): array => ['path' => $path, 'kind' => 'layout'], $library->layoutRootPaths),
        ];
    }

    private static function overlaps(string $left, string $right): bool
    {
        return $left === $right
            || str_starts_with($left, $right . DIRECTORY_SEPARATOR)
            || str_starts_with($right, $left . DIRECTORY_SEPARATOR);
    }

    /**
     * @param array{path: string, kind: string} $leftPath
     * @param array{path: string, kind: string} $rightPath
     */
    private static function isExplicitlyPartitioned(
        ComponentLibraryDescriptor $left,
        array $leftPath,
        ComponentLibraryDescriptor $right,
        array $rightPath,
    ): bool {
        if ($leftPath['path'] === $rightPath['path']) {
            return false;
        }
        if ($leftPath['kind'] === 'template'
            && str_starts_with($rightPath['path'], $leftPath['path'] . DIRECTORY_SEPARATOR)
        ) {
            return self::pathIsExcludedBy($rightPath['path'], $left);
        }
        if ($rightPath['kind'] === 'template'
            && str_starts_with($leftPath['path'], $rightPath['path'] . DIRECTORY_SEPARATOR)
        ) {
            return self::pathIsExcludedBy($leftPath['path'], $right);
        }

        return false;
    }

    private static function pathIsExcludedBy(string $path, ComponentLibraryDescriptor $library): bool
    {
        foreach ($library->excludedTemplateRootPaths as $excludedRootPath) {
            if ($path === $excludedRootPath || str_starts_with($path, $excludedRootPath . DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }
}
