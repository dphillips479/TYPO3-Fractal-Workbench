<?php

declare(strict_types=1);

namespace Typo3Fractal\Performance;

use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class PerformanceCacheKey
{
    public const INPUT_CATEGORIES = ['templates', 'metadata', 'scenarios', 'configuration', 'adapters', 'assets'];

    /** @param array<string, list<string>> $inputs */
    public static function fromInputs(array $inputs): string
    {
        if (array_keys($inputs) !== self::INPUT_CATEGORIES) {
            throw new InvalidArgumentException('Performance cache keys require every declared input category in canonical order.');
        }
        $records = [];
        foreach ($inputs as $category => $values) {
            sort($values, SORT_STRING);
            foreach ($values as $value) {
                if (!is_string($value) || $value === '') {
                    throw new InvalidArgumentException('Performance cache inputs must be non-empty strings.');
                }
                if (is_link($value)) {
                    throw new InvalidArgumentException('Performance cache inputs may not be symlinks.');
                }
                if (is_dir($value)) {
                    $files = [];
                    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($value, RecursiveDirectoryIterator::SKIP_DOTS));
                    foreach ($iterator as $file) {
                        if ($file instanceof SplFileInfo && $file->isFile() && !$file->isLink()) {
                            $files[] = $file->getPathname();
                        }
                    }
                    sort($files, SORT_STRING);
                    foreach ($files as $file) {
                        $records[] = [$category, substr($file, strlen(rtrim($value, DIRECTORY_SEPARATOR)) + 1), hash_file('sha256', $file)];
                    }
                    continue;
                }
                $records[] = is_file($value)
                    ? [$category, basename($value), hash_file('sha256', $value)]
                    : [$category, 'value', hash('sha256', $value)];
            }
        }

        return 'sha256:' . hash('sha256', json_encode($records, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}
