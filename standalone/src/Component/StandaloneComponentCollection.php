<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

final class StandaloneComponentCollection extends DiscoveredComponentCollection
{
    /**
     * @var list<ComponentDefinition>
     */
    private array $definitions;

    private ?ComponentLibraryDescriptor $libraryDescriptor = null;

    public function __construct(
        private readonly string $componentsRoot,
        ComponentDefinition ...$definitions,
    ) {
        $this->definitions = array_values($definitions);
    }

    /**
     * @param list<ComponentDefinition> $definitions
     */
    public static function fromDefinitions(string $componentsRoot, array $definitions): self
    {
        return new self($componentsRoot, ...$definitions);
    }

    public static function forLibrary(
        ComponentLibraryDescriptor $descriptor,
        ?ComponentDiscovery $componentDiscovery = null,
        ?LibraryRootInspector $rootInspector = null,
    ): self {
        $componentDiscovery ??= new ComponentDiscovery(componentAliases: [$descriptor->alias => null], helperNamespaces: $descriptor->namespaces);
        $rootInspector ??= new LibraryRootInspector();
        $definitions = [];
        foreach ($descriptor->templateRootPaths as $templateRootPath) {
            $exclusions = array_values(array_filter(
                $descriptor->excludedTemplateRootPaths,
                static fn (string $path): bool => str_starts_with($path, $templateRootPath . DIRECTORY_SEPARATOR),
            ));
            $rootInspector->assertSafe($templateRootPath, $descriptor->discoveryPolicy, $exclusions);
            array_push($definitions, ...$componentDiscovery->discover($templateRootPath, $exclusions));
        }

        return self::fromLibraryDefinitions($descriptor, $definitions);
    }

    /**
     * @param list<ComponentDefinition> $definitions
     */
    public static function fromLibraryDefinitions(
        ComponentLibraryDescriptor $descriptor,
        array $definitions,
    ): self {
        $collection = new self($descriptor->templateRootPaths[0], ...$definitions);
        $collection->libraryDescriptor = $descriptor;
        // Build the catalog now so collisions fail before a partial collection can be used.
        $collection->getAvailableComponents();

        return $collection;
    }

    public function libraryId(): string
    {
        return $this->libraryDescriptor?->id ?? 'default';
    }

    public function alias(): string
    {
        return $this->libraryDescriptor?->alias ?? 'fr';
    }

    public function qualifiedIdentifier(string $identifier): string
    {
        $this->definitionForIdentifier($identifier);

        return $this->alias() . ':' . $identifier;
    }

    /** @return array<string, string> */
    public function fluidNamespaces(): array
    {
        return $this->libraryDescriptor?->namespaces ?? [];
    }

    protected function componentsRoot(): string
    {
        return $this->componentsRoot;
    }

    /**
     * @return list<ComponentDefinition>
     */
    protected function componentDefinitions(): array
    {
        return $this->definitions;
    }

    protected function templateRootPaths(): array
    {
        return $this->libraryDescriptor?->templateRootPaths ?? parent::templateRootPaths();
    }

    protected function partialRootPaths(): array
    {
        return $this->libraryDescriptor?->partialRootPaths ?? [];
    }

    protected function layoutRootPaths(): array
    {
        return $this->libraryDescriptor?->layoutRootPaths ?? [];
    }
}
