<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Component\ComponentLibrarySource;
use Typo3Fractal\Component\ComponentLibraryDescriptor;
use Typo3Fractal\Component\LibraryRootInspectionPolicy;

final readonly class LibraryConfiguration implements JsonSerializable
{
    /** @var list<ProjectPath> */
    public array $excludedTemplatePaths;

    /**
     * @param non-empty-list<ProjectPath> $templatePaths
     * @param list<ProjectPath> $partialPaths
     * @param list<ProjectPath> $layoutPaths
     * @param array<string, string> $namespaces
     * @param list<ProjectPath> $excludedTemplatePaths
     */
    public function __construct(
        public string $id,
        public string $alias,
        public array $templatePaths,
        public array $partialPaths = [],
        public array $layoutPaths = [],
        public array $namespaces = [],
        public ComponentLibrarySource $source = new ComponentLibrarySource(),
        public LibraryRootInspectionPolicy $discoveryPolicy = new LibraryRootInspectionPolicy(),
        array $excludedTemplatePaths = [],
    ) {
        CapabilitySet::assertId($id);
        if (preg_match('/^[a-z][a-z0-9]*$/D', $alias) !== 1) {
            throw new InvalidArgumentException('Library aliases must use lowercase alphanumeric Fluid aliases.');
        }
        if ($templatePaths === []) {
            throw new InvalidArgumentException('Libraries require at least one template path.');
        }
        foreach ([...$templatePaths, ...$partialPaths, ...$layoutPaths, ...$excludedTemplatePaths] as $path) {
            if (!$path instanceof ProjectPath) {
                throw new InvalidArgumentException('Library paths must be resolved ProjectPath instances.');
            }
        }
        foreach ($excludedTemplatePaths as $excludedPath) {
            $insideTemplatePath = false;
            foreach ($templatePaths as $templatePath) {
                if (str_starts_with($excludedPath->absolute(), $templatePath->absolute() . DIRECTORY_SEPARATOR)) {
                    $insideTemplatePath = true;
                    break;
                }
            }
            if (!$insideTemplatePath) {
                throw new InvalidArgumentException('Excluded template paths must be strict descendants of a declared template path.');
            }
        }
        usort($excludedTemplatePaths, static fn (ProjectPath $left, ProjectPath $right): int => strlen($left->absolute()) <=> strlen($right->absolute()) ?: strcmp($left->absolute(), $right->absolute()));
        $collapsedExclusions = [];
        foreach ($excludedTemplatePaths as $excludedPath) {
            foreach ($collapsedExclusions as $parentPath) {
                if (str_starts_with($excludedPath->absolute(), $parentPath->absolute() . DIRECTORY_SEPARATOR)) {
                    continue 2;
                }
            }
            $collapsedExclusions[] = $excludedPath;
        }
        $this->excludedTemplatePaths = $collapsedExclusions;
        foreach ($namespaces as $namespaceAlias => $phpNamespace) {
            if (!is_string($namespaceAlias) || preg_match('/^[a-z][a-z0-9]*$/D', $namespaceAlias) !== 1
                || !is_string($phpNamespace)
                || preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D', $phpNamespace) !== 1
            ) {
                throw new InvalidArgumentException('Fluid namespaces must map stable aliases to PHP namespace prefixes.');
            }
        }
    }

    /** Preserve each trusted provider path's confinement without exposing absolute roots. */
    public static function fromDescriptor(ComponentLibraryDescriptor $library, ?string $preferredRoot = null): self
    {
        $boundaries = $library->allowedRootPaths ?: [
            ...$library->templateRootPaths, ...$library->partialRootPaths, ...$library->layoutRootPaths,
        ];
        // Keep one explicit approved base when all selected paths belong to it.
        // Choosing a narrower boundary per field loses that base in snapshots.
        if ($preferredRoot !== null && in_array($preferredRoot, $boundaries, true)) {
            $inside = true;
            foreach ([...$library->templateRootPaths, ...$library->partialRootPaths, ...$library->layoutRootPaths, ...$library->excludedTemplateRootPaths] as $path) {
                if ($path !== $preferredRoot && !str_starts_with($path, $preferredRoot . DIRECTORY_SEPARATOR)) $inside = false;
            }
            if ($inside) $boundaries = [$preferredRoot];
        }
        usort($boundaries, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $resolve = static function (string $path) use ($boundaries): ProjectPath {
            foreach ($boundaries as $root) {
                if ($path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
                    return ProjectPath::directory($root, $path === $root ? '.' : substr($path, strlen($root) + 1));
                }
            }
            throw new InvalidArgumentException('A trusted library path has no approved root.');
        };
        return new self(
            $library->id, $library->alias,
            array_map($resolve, $library->templateRootPaths),
            array_map($resolve, $library->partialRootPaths),
            array_map($resolve, $library->layoutRootPaths),
            $library->namespaces, $library->source, $library->discoveryPolicy,
            array_map($resolve, $library->excludedTemplateRootPaths),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $paths = [
            'templates' => array_map(static fn (ProjectPath $path): string => $path->relative, $this->templatePaths),
            'partials' => array_map(static fn (ProjectPath $path): string => $path->relative, $this->partialPaths),
            'layouts' => array_map(static fn (ProjectPath $path): string => $path->relative, $this->layoutPaths),
        ];
        if ($this->excludedTemplatePaths !== []) {
            $paths['excludeTemplates'] = array_map(
                static fn (ProjectPath $path): string => $path->relative,
                $this->excludedTemplatePaths,
            );
        }

        return [
            'id' => $this->id,
            'alias' => $this->alias,
            'paths' => $paths,
            'namespaces' => $this->namespaces,
            'discovery' => $this->discoveryPolicy->toArray(),
        ];
    }

    /** @return non-empty-list<string> */
    public function allowedRootPaths(): array
    {
        return array_values(array_unique(array_map(
            static fn (ProjectPath $path): string => $path->projectRoot(),
            [...$this->templatePaths, ...$this->partialPaths, ...$this->layoutPaths, ...$this->excludedTemplatePaths],
        )));
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
