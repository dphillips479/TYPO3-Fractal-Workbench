<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use Typo3Fractal\Component\StandaloneComponentCollection;
use Typo3Fractal\Composition\CompositionValidator;
use Typo3Fractal\Composition\StructuredCompositionRenderer;
use TYPO3Fluid\Fluid\Core\Component\ComponentDefinitionProviderInterface;
use TYPO3Fluid\Fluid\Core\Component\ComponentRenderer;
use TYPO3Fluid\Fluid\Core\Component\ComponentTemplateResolverInterface;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContextInterface;

/** @internal */
final readonly class PreviewComponentRenderer implements DeferredArgumentRendererInterface
{
    /**
     * @param array<string, array{arguments: array<string, mixed>, slots: array<string, string>}> $componentContexts
     */
    public function __construct(
        private ComponentTemplateResolverInterface $componentResolver,
        private array $componentContexts,
        private bool $instrumentComponentScopes,
        private ?ComponentInstanceState $instances = null,
        private ?StandaloneComponentCollection $components = null,
        private string $identityPrefix = '',
    ) {}

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, \Closure> $slots
     */
    public function renderComponent(
        string $viewHelperName,
        array $arguments,
        array $slots,
        RenderingContextInterface $parentRenderingContext,
    ): string {
        if ($this->components !== null) {
            $viewHelperName = $this->components->definitionForIdentifier($viewHelperName)->identifier;
        }
        $context = $this->componentContexts[$viewHelperName] ?? ['arguments' => [], 'slots' => []];
        $arguments = array_merge($arguments, $context['arguments']);
        $slots = array_merge($slots, $this->slotClosures($context['slots']));

        // Fluid's compiled ComponentAdapter passes only explicit arguments;
        // its interpreted path also supplies optional defaults. Use Fluid's
        // actual definition in both paths so values and identities agree.
        if ($this->componentResolver instanceof ComponentDefinitionProviderInterface) {
            foreach ($this->componentResolver->getComponentDefinition($viewHelperName)->getArgumentDefinitions() as $name => $definition) {
                if (!array_key_exists($name, $arguments) && !$definition->isRequired()) {
                    $arguments[$name] = $definition->getDefaultValue();
                }
            }
        }

        if ($parentRenderingContext->hasAttribute(PreviewArgumentResolverInterface::class)) {
            $resolver = $parentRenderingContext->getAttribute(PreviewArgumentResolverInterface::class);
            if ($resolver instanceof PortableArgumentResolverInterface) $arguments = $resolver->portable($arguments);
        }
        $token = null;
        if ($this->instances !== null && $this->components !== null) {
            [$token, $arguments, $instanceSlots] = $this->instances->enter(
                $this->identityPrefix . $viewHelperName,
                $this->components->definitionForIdentifier($viewHelperName),
                $arguments,
            );
        }
        try {
            if (($instanceSlots ?? []) !== []) {
                (new CompositionValidator($this->components))->validate(
                    $this->components->definitionForIdentifier($viewHelperName), $arguments, $instanceSlots,
                )->throwIfInvalid();
                $composition = new StructuredCompositionRenderer($this->components, $this, $parentRenderingContext);
                foreach ($instanceSlots as $name => $nodes) {
                    $slots[$name] = static fn (): string => $composition->renderSlotContent($nodes);
                }
            }
            if ($token !== null) {
                foreach ($slots as $name => $slot) {
                    $slots[$name] = function () use ($slot, $token, $name): string {
                        $content = (string)$slot();
                        $this->instances->recordSlot($token, $name, $content);
                        return $content;
                    };
                }
            }
            if ($this->components !== null) {
                $arguments = (new StructuredCompositionRenderer($this->components, $this, $parentRenderingContext))->fluidArguments(
                    $this->components->definitionForIdentifier($viewHelperName), $arguments,
                );
            }
            if ($parentRenderingContext->hasAttribute(PreviewArgumentResolverInterface::class)) {
                $arguments = $parentRenderingContext->getAttribute(PreviewArgumentResolverInterface::class)
                    ->resolve($this->identityPrefix . $viewHelperName, $arguments);
            }
            $html = (new ComponentRenderer($this->componentResolver))->renderComponent(
                $viewHelperName, $arguments, $slots, $parentRenderingContext,
            );
        } finally {
            if ($token !== null) {
                $this->instances->leave();
            }
        }
        if (!$this->instrumentComponentScopes) {
            return $html;
        }
        $scopeToken = bin2hex($this->identityPrefix . $viewHelperName);
        $marker = $scopeToken . ($token !== null ? ':' . $token : '');
        return sprintf('<!--t3f-component-start:%s-->%s<!--t3f-component-end:%s-->', $marker, $html, $marker);
    }

    /**
     * @param array<string, string> $slots
     * @return array<string, \Closure>
     */
    private function slotClosures(array $slots): array
    {
        $slotClosures = [];
        foreach ($slots as $name => $content) {
            $slotClosures[$name] = static fn (): string => $content;
        }

        return $slotClosures;
    }
}
