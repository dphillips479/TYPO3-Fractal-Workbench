<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview;

use JsonSerializable;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Scenario\ScenarioNode;
use Typo3Fractal\Schema\ComponentContextSchema;

/**
 * @phpstan-type PreviewModelArray array{
 *     component: array{identifier: string, displayName: string, templateName: string, relativeTemplatePath: string, relativeDocumentationPath: string|null, documentation: string|null, dependencies: list<string>, variant: array{name: string, displayName: string, componentIdentifier: string, componentDisplayName: string}|null},
 *     context: array{arguments: array<string, mixed>, slots: array<string, string|list<array<string, mixed>>>},
 *     schema: array<string, mixed>
 * }
 */
final readonly class ComponentPreviewModel implements JsonSerializable
{
    /**
     * @param array<string, mixed> $arguments
     * @param array<string, string|list<ScenarioNode>> $slots
     */
    public function __construct(
        public ComponentDefinition $component,
        public ComponentContextSchema $schema,
        public array $arguments,
        public array $slots,
    ) {}

    /**
     * @return PreviewModelArray
     */
    public function toArray(): array
    {
        return [
            'component' => [
                'identifier' => $this->component->identifier,
                'displayName' => $this->component->displayName,
                'templateName' => $this->component->templateName,
                'relativeTemplatePath' => $this->component->relativeTemplatePath,
                'relativeDocumentationPath' => $this->component->relativeDocumentationPath,
                'documentation' => $this->component->documentation,
                'dependencies' => $this->component->dependencies,
                'variant' => $this->component->isVariant() ? [
                    'name' => $this->component->variantName,
                    'displayName' => $this->component->variantDisplayName,
                    'componentIdentifier' => $this->component->componentIdentifier(),
                    'componentDisplayName' => $this->component->componentDisplayName(),
                ] : null,
            ],
            'context' => [
                'arguments' => $this->arguments,
                'slots' => $this->slotsToArray(),
            ],
            'schema' => $this->schema->toArray(),
        ];
    }

    /**
     * @return PreviewModelArray
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @return array<string, string|list<array<string, mixed>>>
     */
    private function slotsToArray(): array
    {
        $slots = [];
        foreach ($this->slots as $name => $content) {
            $slots[$name] = is_string($content)
                ? $content
                : array_map(static fn (ScenarioNode $node): array => $node->toArray(), $content);
        }

        return $slots;
    }
}
