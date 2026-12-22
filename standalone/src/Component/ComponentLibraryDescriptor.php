<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use InvalidArgumentException;
use Typo3Fractal\Configuration\LibraryConfiguration;
use Typo3Fractal\Configuration\ProjectPath;

use const DIRECTORY_SEPARATOR;

/**
 * Immutable, runtime-neutral description of one Fluid component namespace.
 */
final readonly class ComponentLibraryDescriptor
{
    /** @var list<string> */
    public array $excludedTemplateRootPaths;

    /**
     * @param non-empty-list<string> $templateRootPaths
     * @param list<string> $partialRootPaths
     * @param list<string> $layoutRootPaths
     * @param array<string, string> $namespaces
     * @param list<string> $excludedTemplateRootPaths
     */
    public function __construct(
        public string $id,
        public string $alias,
        public array $templateRootPaths,
        public array $partialRootPaths = [],
        public array $layoutRootPaths = [],
        public array $namespaces = [],
        public ComponentLibrarySource $source = new ComponentLibrarySource(),
        public LibraryRootInspectionPolicy $discoveryPolicy = new LibraryRootInspectionPolicy(),
        public array $allowedRootPaths = [],
        array $excludedTemplateRootPaths = [],
    ) {
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $id) !== 1) {
            throw new InvalidArgumentException('Library IDs must be stable lowercase IDs.');
        }
        if (preg_match('/^[a-z][a-z0-9]*$/D', $alias) !== 1) {
            throw new InvalidArgumentException('Library aliases must use lowercase alphanumeric Fluid aliases.');
        }
        if ($templateRootPaths === []) {
            throw new InvalidArgumentException('Component libraries require at least one template root.');
        }

        $this->assertRootPaths($templateRootPaths, 'template');
        $this->assertRootPaths($partialRootPaths, 'partial');
        $this->assertRootPaths($layoutRootPaths, 'layout');
        $this->assertRootPaths($allowedRootPaths, 'allowed');
        $this->assertRootPaths($excludedTemplateRootPaths, 'excluded template');
        $boundaries = $allowedRootPaths === []
            ? [...$templateRootPaths, ...$partialRootPaths, ...$layoutRootPaths]
            : $allowedRootPaths;
        foreach ([...$templateRootPaths, ...$partialRootPaths, ...$layoutRootPaths] as $path) {
            $inside = false;
            foreach ($boundaries as $boundary) {
                if ($path === $boundary || str_starts_with($path, $boundary . DIRECTORY_SEPARATOR)) {
                    $inside = true;
                    break;
                }
            }
            if (!$inside) {
                throw new InvalidArgumentException('Every library path must remain inside an explicitly allowed project or library root.');
            }
        }
        foreach ($excludedTemplateRootPaths as $excludedPath) {
            $insideTemplateRoot = false;
            foreach ($templateRootPaths as $templateRootPath) {
                if (str_starts_with($excludedPath, $templateRootPath . DIRECTORY_SEPARATOR)) {
                    $insideTemplateRoot = true;
                    break;
                }
            }
            if (!$insideTemplateRoot) {
                throw new InvalidArgumentException('Excluded template roots must be strict descendants of a declared template root.');
            }
        }
        usort($excludedTemplateRootPaths, static fn (string $left, string $right): int => strlen($left) <=> strlen($right) ?: strcmp($left, $right));
        $collapsedExclusions = [];
        foreach ($excludedTemplateRootPaths as $excludedPath) {
            foreach ($collapsedExclusions as $parentPath) {
                if (str_starts_with($excludedPath, $parentPath . DIRECTORY_SEPARATOR)) {
                    continue 2;
                }
            }
            $collapsedExclusions[] = $excludedPath;
        }
        $this->excludedTemplateRootPaths = $collapsedExclusions;
        foreach ($namespaces as $namespaceAlias => $phpNamespace) {
            if (!is_string($namespaceAlias) || preg_match('/^[a-z][a-z0-9]*$/D', $namespaceAlias) !== 1
                || !is_string($phpNamespace)
                || preg_match('/^[A-Z][A-Za-z0-9]*(?:\\\\[A-Z][A-Za-z0-9]*)*$/D', $phpNamespace) !== 1
            ) {
                throw new InvalidArgumentException('Fluid namespaces must map stable aliases to PHP namespace prefixes.');
            }
        }
    }

    public static function fromConfiguration(LibraryConfiguration $configuration): self
    {
        return new self(
            id: $configuration->id,
            alias: $configuration->alias,
            templateRootPaths: array_map(
                static fn (ProjectPath $path): string => $path->absolute(),
                $configuration->templatePaths,
            ),
            partialRootPaths: array_map(
                static fn (ProjectPath $path): string => $path->absolute(),
                $configuration->partialPaths,
            ),
            layoutRootPaths: array_map(
                static fn (ProjectPath $path): string => $path->absolute(),
                $configuration->layoutPaths,
            ),
            namespaces: $configuration->namespaces,
            source: $configuration->source,
            discoveryPolicy: $configuration->discoveryPolicy,
            allowedRootPaths: $configuration->allowedRootPaths(),
            excludedTemplateRootPaths: array_map(
                static fn (ProjectPath $path): string => $path->absolute(),
                $configuration->excludedTemplatePaths,
            ),
        );
    }

    /**
     * @param list<string> $paths
     */
    private function assertRootPaths(array $paths, string $kind): void
    {
        $resolvedPaths = [];
        foreach ($paths as $path) {
            if (!is_string($path) || $path === '' || str_contains($path, "\0")) {
                throw new InvalidArgumentException(sprintf('Library %s roots must be non-empty directory paths.', $kind));
            }
            $resolved = realpath($path);
            if ($resolved === false || !is_dir($resolved) || is_link($path)) {
                throw new InvalidArgumentException(sprintf('Library %s roots must be existing non-symlink directories.', $kind));
            }
            $normalized = rtrim($path, DIRECTORY_SEPARATOR);
            if ($normalized === '') {
                $normalized = DIRECTORY_SEPARATOR;
            }
            if ($normalized !== $resolved) {
                throw new InvalidArgumentException(sprintf('Library %s roots must use canonical absolute paths.', $kind));
            }
            if (isset($resolvedPaths[$resolved])) {
                throw new InvalidArgumentException(sprintf('Library %s roots must not contain duplicates.', $kind));
            }
            $resolvedPaths[$resolved] = true;
        }
    }
}
