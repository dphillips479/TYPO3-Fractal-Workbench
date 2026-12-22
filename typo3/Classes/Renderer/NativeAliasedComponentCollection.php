<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Renderer;

use TYPO3Fluid\Fluid\Core\Component\ComponentDefinition;
use TYPO3Fluid\Fluid\Core\Component\ComponentDefinitionProviderInterface;
use TYPO3Fluid\Fluid\Core\Component\ComponentRendererInterface;
use TYPO3Fluid\Fluid\Core\Component\ComponentTemplateResolverInterface;
use TYPO3Fluid\Fluid\Core\ViewHelper\ViewHelperResolverDelegateInterface;
use TYPO3Fluid\Fluid\View\TemplatePaths;
use Typo3Fractal\Component\CompatibleComponentListProviderInterface;
use Typo3Fractal\Component\StandaloneComponentCollection;
use Typo3Fractal\Renderer\ComponentInstanceState;
use Typo3Fractal\Renderer\PreviewComponentRenderer;

/**
 * Keeps a native renderer and a distinct resolver identity for each Fluid alias.
 *
 * @internal
 */
final readonly class NativeAliasedComponentCollection implements
    ComponentDefinitionProviderInterface,
    CompatibleComponentListProviderInterface,
    ComponentTemplateResolverInterface,
    ViewHelperResolverDelegateInterface
{
    /**
     * @param array<string, array{arguments: array<string, mixed>, slots: array<string, string>}> $componentContexts
     */
    public function __construct(
        private string $alias,
        private StandaloneComponentCollection $components,
        private array $componentContexts = [],
        private bool $instrumentComponentScopes = false,
        private ?ComponentInstanceState $instances = null,
        private string $identityPrefix = '',
    ) {}

    public function getComponentDefinition(string $viewHelperName): ComponentDefinition
    {
        return $this->components->getComponentDefinition($viewHelperName);
    }

    public function getComponentRenderer(): ComponentRendererInterface
    {
        return new PreviewComponentRenderer(
            $this,
            $this->componentContexts,
            $this->instrumentComponentScopes,
            $this->instances,
            $this->components,
            $this->identityPrefix,
        );
    }

    public function getAvailableComponents(): array
    {
        return $this->components->getAvailableComponents();
    }

    public function getTemplatePaths(): TemplatePaths
    {
        return new NativeComponentRenderer($this->components, $this->getNamespace());
    }

    public function getAdditionalVariables(string $viewHelperName): array
    {
        return $this->components->getAdditionalVariables($viewHelperName);
    }

    public function resolveTemplateName(string $viewHelperName): string
    {
        return $this->components->resolveTemplateName($viewHelperName);
    }

    public function resolveViewHelperClassName(string $name): string
    {
        return $this->components->resolveViewHelperClassName($name);
    }

    public function getNamespace(): string
    {
        return self::class . '\\' . ucfirst($this->alias);
    }
}
