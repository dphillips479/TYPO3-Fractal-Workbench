<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use InvalidArgumentException;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticException;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;
use TYPO3Fluid\Fluid\Core\Component\AbstractComponentCollection;
use TYPO3Fluid\Fluid\View\TemplatePaths;

use const DIRECTORY_SEPARATOR;

abstract class DiscoveredComponentCollection extends AbstractComponentCollection
{
    /**
     * @var array<string, ComponentDefinition>|null
     */
    private ?array $definitionsByIdentifier = null;

    abstract protected function componentsRoot(): string;

    public function getTemplatePaths(): TemplatePaths
    {
        $templatePaths = new ComponentTemplatePaths($this->getNamespace());
        $templatePaths->setTemplateRootPaths($this->normalizedRootPaths($this->templateRootPaths()));
        $templatePaths->setPartialRootPaths($this->normalizedRootPaths($this->partialRootPaths()));
        $templatePaths->setLayoutRootPaths($this->normalizedRootPaths($this->layoutRootPaths()));

        return $templatePaths;
    }

    public function resolveTemplateName(string $viewHelperName): string
    {
        return $this->templateNameFromRelativePath(
            $this->definitionForIdentifier($viewHelperName)->relativeTemplatePath,
        );
    }

    /**
     * @return list<string>
     */
    public function getAvailableComponents(): array
    {
        return array_keys($this->definitionsByIdentifier());
    }

    public function definitionForIdentifier(string $identifier): ComponentDefinition
    {
        // Fluid resolves each dotted name fragment with ucfirst(), so callers
        // may use Navigation.Item as well as the catalogue's navigation.item.
        $identifier = implode('.', array_map(lcfirst(...), explode('.', $identifier)));
        $definition = $this->definitionsByIdentifier()[$identifier] ?? null;
        if (!$definition instanceof ComponentDefinition) {
            throw new InvalidArgumentException(sprintf('Unknown discovered component "%s".', $identifier));
        }

        return $definition;
    }

    /**
     * @return list<ComponentDefinition>
     */
    protected function componentDefinitions(): array
    {
        return $this->componentDiscovery()->discover($this->normalizedComponentsRoot());
    }

    protected function componentDiscovery(): ComponentDiscovery
    {
        return new ComponentDiscovery();
    }

    /**
     * @return non-empty-list<string>
     */
    protected function templateRootPaths(): array
    {
        return [$this->componentsRoot()];
    }

    /** @return list<string> */
    protected function partialRootPaths(): array
    {
        return [];
    }

    /** @return list<string> */
    protected function layoutRootPaths(): array
    {
        return [];
    }

    /**
     * @return array<string, ComponentDefinition>
     */
    private function definitionsByIdentifier(): array
    {
        if ($this->definitionsByIdentifier === null) {
            $this->definitionsByIdentifier = [];
            foreach ($this->componentDefinitions() as $definition) {
                if (isset($this->definitionsByIdentifier[$definition->identifier])) {
                    throw new DiagnosticException([new Diagnostic(
                        code: 'library.component_collision',
                        severity: DiagnosticSeverity::ERROR,
                        scope: 'library',
                        message: sprintf('Component identifier "%s" is ambiguous in its library.', $definition->identifier),
                        remediation: 'Keep each component identifier in exactly one configured template root.',
                    )]);
                }
                $this->definitionsByIdentifier[$definition->identifier] = $definition;
            }
        }

        return $this->definitionsByIdentifier;
    }

    /**
     * @param list<string> $paths
     * @return list<string>
     */
    private function normalizedRootPaths(array $paths): array
    {
        return array_map(
            static fn (string $path): string => rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR,
            $paths,
        );
    }

    private function normalizedComponentsRoot(): string
    {
        return rtrim($this->componentsRoot(), DIRECTORY_SEPARATOR);
    }

    private function templateNameFromRelativePath(string $relativeTemplatePath): string
    {
        if (str_ends_with($relativeTemplatePath, '.html')) {
            return substr($relativeTemplatePath, 0, -strlen('.html'));
        }

        return $relativeTemplatePath;
    }
}
