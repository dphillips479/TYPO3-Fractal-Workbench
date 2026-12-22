<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use TYPO3Fluid\Fluid\Core\Component\ComponentDefinition as FluidComponentDefinition;
use TYPO3Fluid\Fluid\Core\Component\ComponentDefinitionProviderInterface;
use Typo3Fractal\Component\CompatibleComponentListProviderInterface;
use TYPO3Fluid\Fluid\Core\Component\ComponentRenderer;
use TYPO3Fluid\Fluid\Core\Component\ComponentRendererInterface;
use TYPO3Fluid\Fluid\Core\Component\ComponentTemplateResolverInterface;
use TYPO3Fluid\Fluid\Core\ViewHelper\ViewHelperResolverDelegateInterface;
use TYPO3Fluid\Fluid\View\TemplatePaths;

/**
 * Gives each configured Fluid alias an independent resolver-delegate identity.
 * Fluid otherwise keys equal StandaloneComponentCollection instances by class
 * and the last alias would overwrite all earlier libraries.
 */
final readonly class AliasedComponentCollection implements
    ComponentDefinitionProviderInterface,
    CompatibleComponentListProviderInterface,
    ComponentTemplateResolverInterface,
    ViewHelperResolverDelegateInterface
{
    public function __construct(
        private string $alias,
        private StandaloneComponentCollection $components,
    ) {}

    public function getComponentDefinition(string $viewHelperName): FluidComponentDefinition
    {
        return $this->components->getComponentDefinition($viewHelperName);
    }

    public function getComponentRenderer(): ComponentRendererInterface
    {
        return new ComponentRenderer($this);
    }

    public function getAvailableComponents(): array
    {
        return $this->components->getAvailableComponents();
    }

    public function getTemplatePaths(): TemplatePaths
    {
        return new ComponentTemplatePaths($this->getNamespace(), $this->components->getTemplatePaths());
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
