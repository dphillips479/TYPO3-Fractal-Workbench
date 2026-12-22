<?php

declare(strict_types=1);

namespace Typo3Fractal\Repository;

use InvalidArgumentException;
use Typo3Fractal\Component\ComponentDefinition;

use const DIRECTORY_SEPARATOR;

final readonly class ScenarioPathResolver
{
    private string $canonicalRoot;

    /** @var array<string, ComponentDefinition> */
    private array $components;

    /**
     * @param list<ComponentDefinition> $components
     */
    public function __construct(string $root, array $components)
    {
        if (str_contains($root, "\0")) {
            throw new InvalidArgumentException('Scenario roots may not contain NUL bytes.');
        }
        $canonicalRoot = realpath($root);
        if (!is_string($canonicalRoot) || !is_dir($canonicalRoot)) {
            throw new InvalidArgumentException('The scenario root must be an existing directory.');
        }
        if ($canonicalRoot === DIRECTORY_SEPARATOR) {
            throw new InvalidArgumentException('The filesystem root may not be used as a scenario root.');
        }

        $byIdentifier = [];
        foreach ($components as $component) {
            $byIdentifier[$component->identifier] = $component;
        }

        $this->canonicalRoot = rtrim($canonicalRoot, DIRECTORY_SEPARATOR);
        $this->components = $byIdentifier;
    }

    public function root(): string
    {
        return $this->canonicalRoot;
    }

    public function component(string $identifier): ComponentDefinition
    {
        $component = $this->components[$identifier] ?? null;
        if (!$component instanceof ComponentDefinition) {
            throw new ScenarioRepositoryException(
                ScenarioRepositoryErrorCode::UNKNOWN_COMPONENT,
                sprintf('Unknown scenario component "%s".', $identifier),
            );
        }

        return $component;
    }

    public function scenarioPath(string $identifier): string
    {
        $component = $this->component($identifier);
        $templatePath = realpath($component->templatePath);
        if (!is_string($templatePath) || !is_file($templatePath) || !$this->isWithinRoot($templatePath)) {
            $this->forbidden($identifier, 'The discovered component template is outside the configured scenario root.');
        }

        $basePath = null;
        foreach (['.fluid.html', '.html'] as $suffix) {
            if (str_ends_with($templatePath, $suffix)) {
                $basePath = substr($templatePath, 0, -strlen($suffix));
                break;
            }
        }
        if (!is_string($basePath) || $basePath === '' || str_contains($basePath, "\0")) {
            $this->forbidden($identifier, 'The discovered template does not map to a supported scenario filename.');
        }

        $targetPath = $basePath . '.scenarios.json';
        $parent = realpath(dirname($targetPath));
        if (!is_string($parent) || !$this->isWithinRoot($parent)) {
            $this->forbidden($identifier, 'The derived scenario parent is outside the configured scenario root.');
        }
        $targetPath = $parent . DIRECTORY_SEPARATOR . basename($targetPath);
        if (is_link($targetPath)) {
            $this->forbidden($identifier, 'Scenario files may not be symbolic links.');
        }
        if (file_exists($targetPath) && !is_file($targetPath)) {
            $this->forbidden($identifier, 'The derived scenario target is not a regular file.');
        }
        if (is_file($targetPath)) {
            $resolvedTarget = realpath($targetPath);
            if (!is_string($resolvedTarget) || !$this->isWithinRoot($resolvedTarget)) {
                $this->forbidden($identifier, 'The scenario file resolves outside the configured scenario root.');
            }
        }

        return $targetPath;
    }

    /**
     * @return list<ComponentDefinition>
     */
    public function components(): array
    {
        return array_values($this->components);
    }

    private function isWithinRoot(string $path): bool
    {
        return $path === $this->canonicalRoot
            || str_starts_with($path, $this->canonicalRoot . DIRECTORY_SEPARATOR);
    }

    private function forbidden(string $identifier, string $message): never
    {
        throw new ScenarioRepositoryException(
            ScenarioRepositoryErrorCode::SCENARIO_FORBIDDEN,
            sprintf('Scenario access for component "%s" was denied. %s', $identifier, $message),
        );
    }
}
