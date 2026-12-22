<?php

declare(strict_types=1);

namespace Typo3Fractal\Review;

use Closure;
use JsonException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

final class ReviewAppBuilder
{
    /** @param Closure(string, string): int|false|null $writer */
    public function __construct(
        private readonly ?Closure $writer = null,
        private readonly ReviewAppView $view = new ReviewAppView(),
    ) {
    }

    public function build(string $targetDirectory, ReviewCatalogue $catalogue, bool $replaceExisting = false): ReviewBuildResult
    {
        $target = $this->target($targetDirectory);
        $stage = $target['parent'] . '/.' . $target['name'] . '.review-stage-' . bin2hex(random_bytes(10));
        $backup = null;
        $promoted = false;
        if (!mkdir($stage, 0755)) {
            throw new ReviewException('review.stage_failed', 'The review app staging directory could not be created.');
        }
        try {
            $this->write($stage, 'index.html', $this->view->render($catalogue));
            $data = $catalogue->jsonSerialize();
            $this->writeJson($stage, 'review-data.json', $data);
            $this->writeJson($stage, 'review-report.json', $this->report($data));
            foreach ($catalogue->components() as $component) {
                foreach ($component->previews() as $preview) {
                    $this->write($stage, $preview->outputPath($component->id), $preview->document());
                }
            }
            [$files, $digest] = $this->verify($stage);
            if (file_exists($target['path']) || is_link($target['path'])) {
                if (is_link($target['path']) || !is_dir($target['path'])) {
                    throw new ReviewException('review.target_invalid', 'Review targets must be non-symlink directories.');
                }
                if ($this->entries($target['path']) !== [] && !$replaceExisting) {
                    throw new ReviewException('review.target_exists', 'Review app replacement requires explicit consent.');
                }
                if ($this->entries($target['path']) === []) {
                    if (!rmdir($target['path'])) {
                        throw new RuntimeException('Could not clear the empty review target.');
                    }
                } else {
                    $backup = $target['parent'] . '/.' . $target['name'] . '.review-backup-' . bin2hex(random_bytes(10));
                    if (!rename($target['path'], $backup)) {
                        throw new RuntimeException('Could not preserve the existing review target.');
                    }
                }
            }
            if (!rename($stage, $target['path'])) {
                if ($backup !== null && !file_exists($target['path'])) {
                    rename($backup, $target['path']);
                    $backup = null;
                }
                throw new RuntimeException('Could not atomically promote the review app.');
            }
            $promoted = true;
            if ($backup !== null) {
                $this->removeTree($backup);
            }

            return new ReviewBuildResult($target['path'], $files, $digest);
        } catch (Throwable $exception) {
            if (!$promoted && is_dir($stage)) {
                $this->removeTree($stage);
            }
            if ($backup !== null && !file_exists($target['path']) && is_dir($backup)) {
                rename($backup, $target['path']);
            }
            if ($exception instanceof ReviewException) {
                throw $exception;
            }
            throw new ReviewException('review.build_failed', 'The review app could not be built; prior output was preserved.');
        }
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function report(array $data): array
    {
        $statuses = [];
        $quality = [];
        foreach ($data['components'] as $component) {
            $status = $component['lifecycle']['status'] ?? 'not-declared';
            $statuses[$status] = ($statuses[$status] ?? 0) + 1;
            $machine = $component['quality']['machineStatus'] ?? 'not-supplied';
            $quality[$machine] = ($quality[$machine] ?? 0) + 1;
        }
        ksort($statuses, SORT_STRING);
        ksort($quality, SORT_STRING);

        return [
            'schemaVersion' => 1,
            'kind' => 'typo3-fractal-static-review-report',
            'catalogueDigest' => 'sha256:' . hash('sha256', $this->json($data)),
            'summary' => [
                'components' => $data['componentCount'],
                'lifecycle' => $statuses,
                'quality' => $quality,
            ],
            'catalogue' => $data,
        ];
    }

    /** @return array{parent: string, name: string, path: string} */
    private function target(string $target): array
    {
        $target = rtrim($target, '/');
        $name = basename($target);
        $parent = realpath(dirname($target));
        if ($target === '' || $name === '' || $name === '.' || $name === '..' || $parent === false || !is_dir($parent) || is_link(dirname($target))) {
            throw new ReviewException('review.target_invalid', 'The review target requires an existing non-symlink parent directory.');
        }

        return ['parent' => $parent, 'name' => $name, 'path' => $parent . '/' . $name];
    }

    private function writeJson(string $root, string $relative, array $data): void
    {
        $this->write($root, $relative, $this->json($data) . "\n");
    }

    /** @throws JsonException */
    private function json(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function write(string $root, string $relative, string $contents): void
    {
        if (str_starts_with($relative, '/') || str_contains($relative, '..') || str_contains($relative, '\\')) {
            throw new ReviewException('review.output_invalid', 'Review output paths must remain bundle-relative.');
        }
        $target = $root . '/' . $relative;
        $directory = dirname($target);
        if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
            throw new RuntimeException('Could not create a review output directory.');
        }
        $written = $this->writer instanceof Closure
            ? ($this->writer)($target, $contents)
            : file_put_contents($target, $contents, LOCK_EX);
        if ($written !== strlen($contents)) {
            throw new RuntimeException('Could not write a complete review output file.');
        }
        chmod($target, 0644);
    }

    /** @return array{list<string>, string} */
    private function verify(string $root): array
    {
        $files = [];
        $digests = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $entry) {
            if ($entry->isLink() || !$entry->isFile()) {
                throw new ReviewException('review.bundle_invalid', 'Review bundles may contain regular files only.');
            }
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($entry->getPathname(), strlen($root) + 1));
            $digest = hash_file('sha256', $entry->getPathname());
            if (!is_string($digest)) {
                throw new ReviewException('review.bundle_invalid', 'A review bundle file could not be verified.');
            }
            $files[] = $relative;
            $digests[$relative] = 'sha256:' . $digest;
        }
        sort($files, SORT_STRING);
        ksort($digests, SORT_STRING);
        foreach (['index.html', 'review-data.json', 'review-report.json'] as $required) {
            if (!in_array($required, $files, true)) {
                throw new ReviewException('review.bundle_invalid', 'The review bundle is incomplete.');
            }
        }

        return [$files, 'sha256:' . hash('sha256', $this->json($digests))];
    }

    /** @return list<string> */
    private function entries(string $directory): array
    {
        $entries = scandir($directory);
        return is_array($entries) ? array_values(array_diff($entries, ['.', '..'])) : [];
    }

    private function removeTree(string $directory): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $entry) {
            $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($directory);
    }
}
