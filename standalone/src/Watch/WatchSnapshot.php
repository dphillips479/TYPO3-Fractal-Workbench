<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

use FilesystemIterator;
use JsonSerializable;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final readonly class WatchSnapshot implements JsonSerializable
{
    private const MAX_FILES = 20_000;
    private const MAX_FILE_BYTES = 16_777_216;

    /** @var array<string, WatchFile> */
    private array $files;

    /** @param list<WatchFile> $files */
    public function __construct(array $files)
    {
        $indexed = [];
        foreach ($files as $file) {
            if (!$file instanceof WatchFile || isset($indexed[$file->path])) {
                throw new WatchException('watch.snapshot_invalid', 'Snapshot files must be typed and uniquely addressed.');
            }
            $indexed[$file->path] = $file;
        }
        ksort($indexed, SORT_STRING);
        $this->files = $indexed;
    }

    /** @param list<WatchRule> $rules */
    public static function capture(string $projectRoot, array $rules): self
    {
        $root = realpath($projectRoot);
        if ($root === false || !is_dir($root) || is_link($projectRoot)) {
            throw new WatchException('watch.root_invalid', 'The watch root must be an existing non-symlink directory.');
        }
        $files = [];
        foreach ($rules as $rule) {
            if (!$rule instanceof WatchRule) {
                throw new WatchException('watch.rule_invalid', 'Watch snapshots accept only watch rules.');
            }
            $candidate = $root . '/' . $rule->root;
            if (!file_exists($candidate)) {
                continue;
            }
            if (is_link($candidate)) {
                throw new WatchException('watch.symlink_denied', 'Watch scopes must not contain symbolic links.');
            }
            $entries = is_dir($candidate)
                ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($candidate, FilesystemIterator::SKIP_DOTS))
                : [$candidate];
            foreach ($entries as $entry) {
                $path = $entry instanceof SplFileInfo ? $entry->getPathname() : $entry;
                if (is_link($path)) {
                    throw new WatchException('watch.symlink_denied', 'Watch scopes must not contain symbolic links.');
                }
                if (!is_file($path)) {
                    continue;
                }
                $real = realpath($path);
                if ($real === false || !str_starts_with($real, $root . '/')) {
                    throw new WatchException('watch.path_escaped', 'A watched file escaped the project root.');
                }
                $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen($root) + 1));
                if (!$rule->accepts($relative)) {
                    continue;
                }
                $size = filesize($real);
                if (!is_int($size) || $size > self::MAX_FILE_BYTES) {
                    throw new WatchException('watch.file_too_large', 'A watched file exceeds the supported size.');
                }
                if (isset($files[$relative]) && $files[$relative]->kind !== $rule->kind) {
                    throw new WatchException('watch.rule_ambiguous', 'A watched path is claimed by multiple kinds.');
                }
                $digest = hash_file('sha256', $real);
                if (!is_string($digest)) {
                    throw new WatchException('watch.file_unreadable', 'A watched file could not be read.');
                }
                $files[$relative] = new WatchFile($relative, $rule->kind, 'sha256:' . $digest, $size);
                if (count($files) > self::MAX_FILES) {
                    throw new WatchException('watch.files_exceeded', 'The watch scope exceeds the supported file count.');
                }
            }
        }

        return new self(array_values($files));
    }

    /** @return list<WatchEvent> */
    public function changesSince(self $previous): array
    {
        $removed = array_diff_key($previous->files, $this->files);
        $added = array_diff_key($this->files, $previous->files);
        $events = [];

        // Infer a rename only when one removed and one added file uniquely share kind and digest.
        foreach ($removed as $oldPath => $oldFile) {
            $matches = array_filter(
                $added,
                static fn (WatchFile $file): bool => $file->kind === $oldFile->kind && $file->digest === $oldFile->digest,
            );
            if (count($matches) !== 1) {
                continue;
            }
            $newPath = array_key_first($matches);
            $reverse = array_filter(
                $removed,
                static fn (WatchFile $file): bool => $file->kind === $oldFile->kind && $file->digest === $oldFile->digest,
            );
            if (count($reverse) !== 1 || $newPath === null) {
                continue;
            }
            $newFile = $added[$newPath];
            $events[] = new WatchEvent(WatchEvent::RENAMED, $newPath, $newFile->kind, $newFile->digest, $oldPath);
            unset($removed[$oldPath], $added[$newPath]);
        }
        foreach ($removed as $file) {
            $events[] = new WatchEvent(WatchEvent::REMOVED, $file->path, $file->kind);
        }
        foreach ($added as $file) {
            $events[] = new WatchEvent(WatchEvent::ADDED, $file->path, $file->kind, $file->digest);
        }
        foreach (array_intersect_key($this->files, $previous->files) as $path => $file) {
            if ($file->digest !== $previous->files[$path]->digest || $file->kind !== $previous->files[$path]->kind) {
                $events[] = new WatchEvent(WatchEvent::CHANGED, $path, $file->kind, $file->digest);
            }
        }
        usort($events, static fn (WatchEvent $a, WatchEvent $b): int => strcmp($a->path . '|' . $a->type, $b->path . '|' . $b->type));

        return $events;
    }

    /** @return array{schemaVersion: int, files: list<WatchFile>} */
    public function jsonSerialize(): array
    {
        return ['schemaVersion' => 1, 'files' => array_values($this->files)];
    }
}
