<?php

declare(strict_types=1);

namespace Typo3Fractal\Export;

use Closure;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;

final readonly class HttpExportArtifactStore
{
    private const DIRECTORY = 'http-artifacts';
    private const LOCK = '.export.lock';

    public function __construct(
        private string $baseDirectory,
        private HttpExportRetention $retention = new HttpExportRetention(),
    ) {
        if (trim($baseDirectory) === '' || str_contains($baseDirectory, "\0")) {
            throw new RuntimeException('HTTP export base directory must not be empty.');
        }
    }

    /**
     * @template T
     * @param Closure(HttpExportArtifact): T $publisher
     * @return array{artifact: HttpExportArtifact, result: T}
     */
    public function publish(Closure $publisher): array
    {
        $root = $this->artifactRoot();
        $lockPath = $root . DIRECTORY_SEPARATOR . self::LOCK;
        if (is_link($lockPath) || (file_exists($lockPath) && !is_file($lockPath))) {
            throw new RuntimeException('HTTP export artifact lock must be a regular file without a symlink boundary.');
        }
        $lock = fopen($lockPath, 'c');
        if (!is_resource($lock)) {
            throw new RuntimeException('Could not open the HTTP export artifact lock.');
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Could not acquire the HTTP export artifact lock.');
            }
            $artifact = $this->newArtifact($root);
            try {
                $result = $publisher($artifact);
            } catch (Throwable $exception) {
                if (is_dir($artifact->targetDirectory) && !is_link($artifact->targetDirectory)) {
                    $this->removeTree($root, $artifact->targetDirectory);
                }
                throw $exception;
            }
            $resolved = realpath($artifact->targetDirectory);
            if (!is_string($resolved) || $resolved !== $artifact->targetDirectory || !is_dir($resolved) || is_link($resolved)) {
                throw new RuntimeException('HTTP export publication did not produce a confined artifact directory.');
            }
            $this->cleanup($root, $artifact->id);

            return ['artifact' => $artifact, 'result' => $result];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function artifactRoot(): string
    {
        $input = rtrim($this->baseDirectory, DIRECTORY_SEPARATOR);
        if ($input === '' || is_link($input) || (file_exists($input) && !is_dir($input))) {
            throw new RuntimeException('HTTP export base must be a directory without a symlink boundary.');
        }
        if (!is_dir($input) && !mkdir($input, 0700, true) && !is_dir($input)) {
            throw new RuntimeException('Could not create the HTTP export base directory.');
        }
        $base = realpath($input);
        if (!is_string($base) || is_link($input)) {
            throw new RuntimeException('Could not resolve the HTTP export base directory safely.');
        }

        $artifactInput = $base . DIRECTORY_SEPARATOR . self::DIRECTORY;
        if (is_link($artifactInput) || (file_exists($artifactInput) && !is_dir($artifactInput))) {
            throw new RuntimeException('HTTP export artifact storage must be a directory without a symlink boundary.');
        }
        if (!is_dir($artifactInput) && !mkdir($artifactInput, 0700) && !is_dir($artifactInput)) {
            throw new RuntimeException('Could not create HTTP export artifact storage.');
        }
        $root = realpath($artifactInput);
        if (!is_string($root) || $root !== $artifactInput || !str_starts_with($root, $base . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('HTTP export artifact storage escaped its configured base.');
        }

        return $root;
    }

    private function newArtifact(string $root): HttpExportArtifact
    {
        for ($attempt = 0; $attempt < 32; $attempt++) {
            $id = 'export-' . gmdate('Ymd\THis\Z') . '-' . bin2hex(random_bytes(8));
            $target = $root . DIRECTORY_SEPARATOR . $id;
            if (!file_exists($target) && !is_link($target)) {
                return new HttpExportArtifact($id, $target);
            }
        }

        throw new RuntimeException('Could not allocate a unique HTTP export artifact ID.');
    }

    private function cleanup(string $root, string $preserveId): void
    {
        $entries = scandir($root);
        if (!is_array($entries)) {
            throw new RuntimeException('Could not inspect HTTP export artifact storage.');
        }
        $now = time();
        $artifacts = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === self::LOCK) {
                continue;
            }
            $path = $root . DIRECTORY_SEPARATOR . $entry;
            if (preg_match('/^export-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}$/D', $entry) === 1) {
                if (is_link($path) || !is_dir($path) || realpath($path) !== $path) {
                    continue;
                }
                $modified = filemtime($path);
                if (!is_int($modified)) {
                    throw new RuntimeException('Could not read HTTP export artifact retention metadata.');
                }
                $artifacts[] = ['id' => $entry, 'path' => $path, 'modified' => $modified];
                continue;
            }
            if (preg_match('/^\.export-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}\.fractal-(?:stage|backup)-[a-f0-9]{24}$/D', $entry) === 1
                && !is_link($path)
                && is_dir($path)
            ) {
                $modified = filemtime($path);
                if (is_int($modified) && $modified < $now - $this->retention->maxAgeSeconds) {
                    $this->removeTree($root, $path);
                }
            }
        }

        usort($artifacts, static function (array $left, array $right) use ($preserveId): int {
            if ($left['id'] === $preserveId) {
                return -1;
            }
            if ($right['id'] === $preserveId) {
                return 1;
            }

            return $right['modified'] <=> $left['modified'] ?: strcmp($right['id'], $left['id']);
        });
        foreach ($artifacts as $index => $artifact) {
            $expired = $artifact['modified'] < $now - $this->retention->maxAgeSeconds;
            if ($artifact['id'] !== $preserveId && ($expired || $index >= $this->retention->maxArtifacts)) {
                $this->removeTree($root, $artifact['path']);
            }
        }
    }

    private function removeTree(string $root, string $path): void
    {
        if (!str_starts_with($path, $root . DIRECTORY_SEPARATOR) || dirname($path) !== $root || is_link($path)) {
            throw new RuntimeException('HTTP export cleanup refused an unconfined artifact path.');
        }
        if (!is_dir($path)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            if (!$item instanceof SplFileInfo) {
                continue;
            }
            $itemPath = $item->getPathname();
            if (!str_starts_with($itemPath, $path . DIRECTORY_SEPARATOR)) {
                throw new RuntimeException('HTTP export cleanup encountered an unconfined entry.');
            }
            $removed = $item->isDir() && !$item->isLink() ? rmdir($itemPath) : unlink($itemPath);
            if (!$removed) {
                throw new RuntimeException('Could not remove an expired HTTP export artifact.');
            }
        }
        if (!rmdir($path)) {
            throw new RuntimeException('Could not remove an expired HTTP export artifact directory.');
        }
    }
}
