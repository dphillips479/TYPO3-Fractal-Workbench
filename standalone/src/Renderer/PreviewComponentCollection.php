<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use Typo3Fractal\Component\StandaloneComponentCollection;
use Typo3Fractal\Component\ComponentTemplatePaths;
use TYPO3Fluid\Fluid\Core\Component\ComponentDefinition;
use TYPO3Fluid\Fluid\Core\Component\ComponentDefinitionProviderInterface;
use Typo3Fractal\Component\CompatibleComponentListProviderInterface;
use TYPO3Fluid\Fluid\Core\Component\ComponentRendererInterface;
use TYPO3Fluid\Fluid\Core\Component\ComponentTemplateResolverInterface;
use TYPO3Fluid\Fluid\Core\ViewHelper\ViewHelperResolverDelegateInterface;
use TYPO3Fluid\Fluid\View\TemplatePaths;

/**
 * Preview-only resolver that can override nested component contexts and mark
 * component render boundaries without changing the source Fluid templates.
 *
 * @internal
 */
final readonly class PreviewComponentCollection implements
    ComponentDefinitionProviderInterface,
    CompatibleComponentListProviderInterface,
    ComponentTemplateResolverInterface,
    ViewHelperResolverDelegateInterface
{
    private \ArrayObject $portableDefinitions;

    /**
     * @param array<string, array{arguments: array<string, mixed>, slots: array<string, string>}> $componentContexts
     */
    public function __construct(
        private StandaloneComponentCollection $components,
        private array $componentContexts,
        private bool $instrumentComponentScopes,
        private ?ComponentInstanceState $instances = null,
    ) {
        $this->portableDefinitions = new \ArrayObject();
    }

    public function getComponentDefinition(string $viewHelperName): ComponentDefinition
    {
        return $this->portableDefinitions[$viewHelperName] ??= PortableComponentDefinition::forCollection($this->components, $viewHelperName);
    }

    public function getComponentRenderer(): ComponentRendererInterface
    {
        return new PreviewComponentRenderer($this, $this->componentContexts, $this->instrumentComponentScopes, $this->instances, $this->components);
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
        return self::class . '\\Portable';
    }
}
