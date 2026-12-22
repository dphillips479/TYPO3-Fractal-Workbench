<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use InvalidArgumentException;
use Typo3Fractal\Configuration\EffectiveProjectConfiguration;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

use const SORT_STRING;

/**
 * Deterministic workspace catalog. Fluid receives the returned per-alias
 * collections directly, so equal local identifiers never need flattening.
 */
final class MultiLibraryComponentCollection
{
    /** @var array<string, ComponentLibraryDescriptor> */
    private array $librariesById = [];

    /** @var array<string, StandaloneComponentCollection> */
    private array $collectionsByAlias = [];

    /** @var array<string, AliasedComponentCollection> */
    private array $namespacesByAlias = [];

    /**
     * @param list<ComponentLibraryDescriptor> $libraries
     */
    public function __construct(array $libraries, ?ComponentDiscovery $componentDiscovery = null)
    {
        if ($libraries === []) {
            throw new InvalidArgumentException('A multi-library collection requires at least one library.');
        }
        foreach ($libraries as $library) {
            if (!$library instanceof ComponentLibraryDescriptor) {
                throw new InvalidArgumentException('Multi-library collections accept only library descriptors.');
            }
        }

        usort(
            $libraries,
            static fn (ComponentLibraryDescriptor $left, ComponentLibraryDescriptor $right): int => strcmp($left->id, $right->id),
        );
        $diagnostics = [];
        $ids = [];
        $aliases = [];
        $fluidNamespaces = [];
        $ownedLibraries = [];
        foreach ($libraries as $library) {
            if (isset($ids[$library->id])) {
                $diagnostics[] = $this->conflictDiagnostic(
                    'library.duplicate_id',
                    sprintf('Library ID "%s" is configured more than once.', $library->id),
                    'Give every component library a unique stable ID.',
                );
            }
            if (isset($aliases[$library->alias])) {
                $diagnostics[] = $this->conflictDiagnostic(
                    'library.duplicate_alias',
                    sprintf('Library alias "%s" is configured more than once.', $library->alias),
                    'Give every component library a unique Fluid alias.',
                );
            }
            $ids[$library->id] = true;
            $aliases[$library->alias] = true;
            foreach ($ownedLibraries as $ownedLibrary) {
                if ($ownedLibrary->id !== $library->id
                    && LibraryPathOverlapPolicy::conflicts($ownedLibrary, $library)
                ) {
                    $diagnostics[] = $this->conflictDiagnostic(
                        'library.path_conflict',
                        sprintf('Libraries "%s" and "%s" have overlapping configured paths.', $ownedLibrary->id, $library->id),
                        'Assign each discovered or manually configured library a distinct project-confined root.',
                    );
                }
            }
            $ownedLibraries[] = $library;
            foreach ($library->namespaces as $namespaceAlias => $phpNamespace) {
                if (isset($aliases[$namespaceAlias]) || isset($ids[$namespaceAlias])) {
                    $diagnostics[] = $this->conflictDiagnostic(
                        'library.namespace_alias_collision',
                        sprintf('Fluid namespace alias "%s" collides with a component library identity.', $namespaceAlias),
                        'Use distinct aliases for component libraries and PHP ViewHelper namespaces.',
                    );
                }
                if (isset($fluidNamespaces[$namespaceAlias]) && $fluidNamespaces[$namespaceAlias] !== $phpNamespace) {
                    $diagnostics[] = $this->conflictDiagnostic(
                        'library.namespace_collision',
                        sprintf('Fluid namespace alias "%s" resolves to conflicting PHP namespaces.', $namespaceAlias),
                        'Map each Fluid namespace alias to exactly one public PHP namespace.',
                    );
                }
                $fluidNamespaces[$namespaceAlias] = $phpNamespace;
            }
        }
        foreach (array_keys($fluidNamespaces) as $namespaceAlias) {
            if (isset($aliases[$namespaceAlias]) || isset($ids[$namespaceAlias])) {
                $diagnostics[] = $this->conflictDiagnostic(
                    'library.namespace_alias_collision',
                    sprintf('Fluid namespace alias "%s" collides with a component library identity.', $namespaceAlias),
                    'Use distinct aliases for component libraries and PHP ViewHelper namespaces.',
                );
            }
        }
        if ($diagnostics !== []) {
            throw new DiagnosticException($diagnostics);
        }

        $componentDiscovery ??= new ComponentDiscovery(componentAliases: array_fill_keys(array_keys($aliases), null), helperNamespaces: $fluidNamespaces);
        foreach ($libraries as $library) {
            $collection = StandaloneComponentCollection::forLibrary($library, $componentDiscovery);
            $this->librariesById[$library->id] = $library;
            $this->collectionsByAlias[$library->alias] = $collection;
            $this->namespacesByAlias[$library->alias] = new AliasedComponentCollection($library->alias, $collection);
        }
    }

    public static function fromConfiguration(
        EffectiveProjectConfiguration $configuration,
        ?ComponentDiscovery $componentDiscovery = null,
    ): self {
        return new self(array_values(array_map(
            ComponentLibraryDescriptor::fromConfiguration(...),
            $configuration->libraries,
        )), $componentDiscovery);
    }

    /** @return list<string> */
    public function aliases(): array
    {
        $aliases = array_keys($this->collectionsByAlias);
        sort($aliases, SORT_STRING);

        return $aliases;
    }

    /** @return array<string, ComponentLibraryDescriptor> */
    public function libraries(): array
    {
        return $this->librariesById;
    }

    /** @return array<string, AliasedComponentCollection> */
    public function componentNamespaces(): array
    {
        return $this->namespacesByAlias;
    }

    public function collectionForAlias(string $alias): StandaloneComponentCollection
    {
        $collection = $this->collectionsByAlias[$alias] ?? null;
        if (!$collection instanceof StandaloneComponentCollection) {
            throw new InvalidArgumentException(sprintf('Unknown component library alias "%s".', $alias));
        }

        return $collection;
    }

    public function collectionForLibrary(string $libraryId): StandaloneComponentCollection
    {
        $library = $this->librariesById[$libraryId] ?? null;
        if (!$library instanceof ComponentLibraryDescriptor) {
            throw new InvalidArgumentException(sprintf('Unknown component library "%s".', $libraryId));
        }

        return $this->collectionForAlias($library->alias);
    }

    /** @return list<string> */
    public function getAvailableComponents(?string $alias = null): array
    {
        if ($alias !== null) {
            return array_map(
                static fn (string $identifier): string => $alias . ':' . $identifier,
                $this->collectionForAlias($alias)->getAvailableComponents(),
            );
        }

        $identifiers = [];
        foreach ($this->collectionsByAlias as $libraryAlias => $collection) {
            foreach ($collection->getAvailableComponents() as $identifier) {
                $identifiers[] = $libraryAlias . ':' . $identifier;
            }
        }
        sort($identifiers, SORT_STRING);

        return $identifiers;
    }

    public function definitionForQualifiedIdentifier(string $qualifiedIdentifier): ComponentDefinition
    {
        [$library, $identifier] = array_pad(explode(':', $qualifiedIdentifier, 2), 2, null);
        if ($library === '' || $identifier === null || $identifier === '') {
            throw new InvalidArgumentException('Qualified component identifiers must use library:identifier.');
        }
        if (isset($this->librariesById[$library])) {
            return $this->collectionForLibrary($library)->definitionForIdentifier($identifier);
        }

        return $this->collectionForAlias($library)->definitionForIdentifier($identifier);
    }

    public function libraryIdForQualifiedIdentifier(string $qualifiedIdentifier): string
    {
        [$library] = explode(':', $qualifiedIdentifier, 2);
        if (isset($this->librariesById[$library])) {
            return $library;
        }
        foreach ($this->librariesById as $id => $descriptor) {
            if ($descriptor->alias === $library) {
                return $id;
            }
        }

        throw new InvalidArgumentException(sprintf('Unknown component library identity "%s".', $library));
    }

    public function qualifiedIdentifier(string $libraryId, string $identifier): string
    {
        $this->collectionForLibrary($libraryId)->definitionForIdentifier($identifier);

        return $libraryId . ':' . $identifier;
    }

    private function conflictDiagnostic(string $code, string $message, string $remediation): Diagnostic
    {
        return new Diagnostic(
            code: $code,
            severity: DiagnosticSeverity::ERROR,
            scope: 'library',
            message: $message,
            remediation: $remediation,
        );
    }
}
