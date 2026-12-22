<?php

declare(strict_types=1);

namespace Typo3Fractal\Composition;

use Closure;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Component\StandaloneComponentCollection;
use Typo3Fractal\Renderer\DeferredArgumentRendererInterface;
use Typo3Fractal\Scenario\ComponentNode;
use Typo3Fractal\Scenario\ScenarioNode;
use Typo3Fractal\Scenario\TextNode;
use TYPO3Fluid\Fluid\Core\Component\ComponentRendererInterface;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContextInterface;

final readonly class StructuredCompositionRenderer
{
    public function __construct(
        private StandaloneComponentCollection $components,
        private ComponentRendererInterface $renderer,
        private RenderingContextInterface $renderingContext,
        private ?CompositionValidator $validator = null,
    ) {}

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, string|list<ScenarioNode>> $slots
     */
    public function render(ComponentDefinition $root, array $arguments, array $slots): string
    {
        $validator = $this->validator ?? new CompositionValidator($this->components);
        $validator->validate($root, $arguments, $slots)->throwIfInvalid();

        return $this->renderer->renderComponent(
            $root->identifier,
            $this->preparedArguments($root, $arguments),
            $this->slotClosures($slots),
            $this->renderingContext,
        );
    }

    /**
     * @param array<string, string|list<ScenarioNode>> $slots
     * @return array<string, Closure>
     */
    private function slotClosures(array $slots): array
    {
        $closures = [];
        foreach ($slots as $name => $content) {
            $closures[$name] = fn (): string => is_string($content)
                ? $content
                : $this->renderSlotContent($content);
        }

        return $closures;
    }

    /**
     * @param list<ScenarioNode> $nodes
     */
    public function renderSlotContent(array $nodes): string
    {
        $output = '';
        foreach ($nodes as $node) {
            if ($node instanceof TextNode) {
                $output .= htmlspecialchars($node->text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                continue;
            }
            if (!$node instanceof ComponentNode) {
                continue;
            }

            $output .= $this->renderer->renderComponent(
                $node->componentIdentifier,
                $this->preparedArguments($this->components->definitionForIdentifier($node->componentIdentifier), $node->arguments()),
                $this->slotClosures($node->slots()),
                $this->renderingContext,
            );
        }

        return $output;
    }

    /** @param array<string,mixed> $arguments @return array<string,mixed> */
    private function preparedArguments(ComponentDefinition $component, array $arguments): array
    {
        return $this->renderer instanceof DeferredArgumentRendererInterface
            ? $arguments
            : $this->fluidArguments($component, $arguments);
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function fluidArguments(ComponentDefinition $component, array $arguments): array
    {
        // JSON object maps remain objects for validation and persistence. Fluid
        // requires PHP arrays for declared array arguments at the render seam.
        foreach ($component->arguments as $argument) {
            if (($argument->type === 'array' || str_starts_with($argument->type ?? '', 'array<') || str_ends_with($argument->type ?? '', '[]'))
                && array_key_exists($argument->name, $arguments)) {
                $arguments[$argument->name] = $this->arrayValue($arguments[$argument->name], $argument->type);
            }
        }

        return $arguments;
    }

    private function arrayValue(mixed $value, string $type = 'array'): mixed
    {
        if ($value instanceof \stdClass) {
            $value = get_object_vars($value);
        }
        if (is_array($value)) {
            $itemType = null;
            if (str_ends_with($type, '[]')) {
                $itemType = substr($type, 0, -2);
            } elseif (preg_match('/^array<(.+)>$/D', $type, $parts) === 1) {
                $types = explode(',', $parts[1], 2);
                $itemType = trim($types[count($types) - 1]);
            }
            foreach ($value as $key => $item) {
                if ($itemType === null || $itemType === 'array' || str_starts_with($itemType, 'array<') || str_ends_with($itemType, '[]')) {
                    $value[$key] = $this->arrayValue($item, $itemType ?? 'array');
                }
            }
        }

        return $value;
    }
}
