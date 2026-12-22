<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

use const DIRECTORY_SEPARATOR;
use const SORT_STRING;

/** Performs a bounded, non-executing scan before the full analyzer runs. */
final readonly class LibraryRootInspector
{
    /** @param list<string> $excludedRootPaths */
    public function inspect(string $root, LibraryRootInspectionPolicy $policy, array $excludedRootPaths = []): LibraryRootInspectionReport
    {
        $canonicalRoot = realpath($root);
        if (!is_string($canonicalRoot) || !is_dir($canonicalRoot) || is_link($root)) {
            throw new \InvalidArgumentException('Discovery roots must be existing canonical non-symlink directories.');
        }
        $excludedRootPaths = $this->normalizedExcludedRootPaths($canonicalRoot, $excludedRootPaths);

        $templates = [];
        $componentLike = 0;
        $likelyRoots = [];
        $observationLimit = min(100_001, max($policy->maximumTemplateFiles + 1, $policy->sampleSize, 2_000));
        $iterator = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($canonicalRoot, RecursiveDirectoryIterator::SKIP_DOTS),
                static function (SplFileInfo $entry) use ($excludedRootPaths): bool {
                    $path = $entry->getPathname();
                    foreach ($excludedRootPaths as $excludedRootPath) {
                        if ($path === $excludedRootPath || str_starts_with($path, $excludedRootPath . DIRECTORY_SEPARATOR)) {
                            return false;
                        }
                    }

                    return true;
                },
            ),
        );
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile() || $file->isLink()) {
                continue;
            }
            $path = $file->getPathname();
            if (!str_ends_with($path, '.fluid.html') && !str_ends_with($path, '.html')) {
                continue;
            }
            $relative = ltrim(substr($path, strlen($canonicalRoot)), DIRECTORY_SEPARATOR);
            $templates[] = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
            $base = preg_replace('/(?:\.fluid)?\.html$/D', '', basename($path));
            if (is_string($base) && $base !== '' && $base === basename(dirname($path))) {
                ++$componentLike;
            }
            $normalized = str_replace(DIRECTORY_SEPARATOR, '/', $path);
            if (preg_match('~^(.*/(?:Resources/Private/)?Components)(?:/|$)~', $normalized, $matches) === 1) {
                $candidate = realpath($matches[1]);
                if (is_string($candidate) && ($candidate === $canonicalRoot || str_starts_with($candidate, $canonicalRoot . DIRECTORY_SEPARATOR))) {
                    $relativeCandidate = ltrim(substr($candidate, strlen($canonicalRoot)), DIRECTORY_SEPARATOR);
                    $likelyRoots[$relativeCandidate === '' ? '.' : str_replace(DIRECTORY_SEPARATOR, '/', $relativeCandidate)] = true;
                }
            }
            if (count($templates) >= $observationLimit) {
                break;
            }
        }
        sort($templates, SORT_STRING);
        $templateCount = count($templates);
        $density = $templateCount === 0 ? 1.0 : $componentLike / $templateCount;
        $reasons = [];
        if (is_dir($canonicalRoot . '/.git') || (is_file($canonicalRoot . '/composer.json') && is_dir($canonicalRoot . '/vendor'))) {
            $reasons[] = 'The selected directory looks like a repository or Composer project root.';
        }
        $typo3Packages = glob($canonicalRoot . '/vendor/typo3/cms-*', GLOB_ONLYDIR) ?: [];
        if (count($typo3Packages) >= 3) {
            $reasons[] = sprintf('The root contains %d TYPO3 Core packages.', count($typo3Packages));
        }
        if ($templateCount > $policy->maximumTemplateFiles) {
            $reasons[] = sprintf(
                'The bounded preflight observed more than the configured %d template files.',
                $policy->maximumTemplateFiles,
            );
        }
        if ($templateCount >= 20 && $density < $policy->minimumComponentDensity) {
            $reasons[] = sprintf(
                'Only %.1f%% of observed templates use the conventional component file layout.',
                $density * 100,
            );
        }
        if ($canonicalRoot !== '/' && basename($canonicalRoot) !== 'Components' && $likelyRoots !== []) {
            $reasons[] = 'Narrower component directories were found below the selected root.';
        }

        $likelyRootPaths = array_keys($likelyRoots);
        sort($likelyRootPaths, SORT_STRING);
        $likelyRootPaths = array_slice($likelyRootPaths, 0, $policy->sampleSize);

        return new LibraryRootInspectionReport(
            basename($canonicalRoot) ?: '.',
            $templateCount,
            round($density, 4),
            $reasons,
            array_slice($templates, 0, $policy->sampleSize),
            $likelyRootPaths,
            $policy->broadRootConfirmed,
        );
    }

    /** @param list<string> $excludedRootPaths */
    public function assertSafe(string $root, LibraryRootInspectionPolicy $policy, array $excludedRootPaths = []): LibraryRootInspectionReport
    {
        $report = $this->inspect($root, $policy, $excludedRootPaths);
        if (!$report->requiresConfirmation()) {
            return $report;
        }
        $detail = json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        throw new DiagnosticException([new Diagnostic(
            code: 'discovery.root_suspicious',
            severity: DiagnosticSeverity::ERROR,
            scope: 'discovery',
            message: 'The configured library root is suspiciously broad; full component analysis was not started.',
            detail: is_string($detail) ? $detail : null,
            remediation: 'Select one of the reported likely component roots, or explicitly confirm/configure the threshold for this library. Path confinement remains mandatory.',
        )]);
    }

    /**
     * @param list<string> $excludedRootPaths
     * @return list<string>
     */
    private function normalizedExcludedRootPaths(string $canonicalRoot, array $excludedRootPaths): array
    {
        $normalized = [];
        foreach ($excludedRootPaths as $excludedRootPath) {
            if (!is_string($excludedRootPath) || $excludedRootPath === '' || str_contains($excludedRootPath, "\0")) {
                throw new \InvalidArgumentException('Excluded inspection roots must be existing canonical directory paths.');
            }
            $canonicalExcludedRoot = realpath($excludedRootPath);
            if (!is_string($canonicalExcludedRoot) || !is_dir($canonicalExcludedRoot) || is_link($excludedRootPath)
                || $canonicalExcludedRoot !== rtrim($excludedRootPath, DIRECTORY_SEPARATOR)
                || !str_starts_with($canonicalExcludedRoot, $canonicalRoot . DIRECTORY_SEPARATOR)
            ) {
                throw new \InvalidArgumentException('Excluded inspection roots must be canonical strict descendants of the inspected root.');
            }
            $normalized[$canonicalExcludedRoot] = true;
        }

        $paths = array_keys($normalized);
        usort($paths, static fn (string $left, string $right): int => strlen($left) <=> strlen($right) ?: strcmp($left, $right));
        $collapsed = [];
        foreach ($paths as $path) {
            foreach ($collapsed as $parent) {
                if (str_starts_with($path, $parent . DIRECTORY_SEPARATOR)) {
                    continue 2;
                }
            }
            $collapsed[] = $path;
        }

        return $collapsed;
    }
}
