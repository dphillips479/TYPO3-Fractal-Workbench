<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use Typo3Fractal\Metadata\ComponentLifecycleMetadata;
use Typo3Fractal\Policy\SlotPolicy;
use Typo3Fractal\Policy\SlotPolicyDocument;
use Typo3Fractal\Scenario\ScenarioDocument;
use Typo3Fractal\Diagnostic\ComponentSupportState;
use Typo3Fractal\Diagnostic\Diagnostic;

/**
 * @phpstan-type ArgumentList list<ComponentArgument>
 * @phpstan-type SlotList list<string>
 * @phpstan-type DependencyList list<string>
 */
final readonly class ComponentDefinition
{
    /**
     * @param list<ComponentArgument> $arguments
     * @param list<string> $slots
     * @param list<string> $dependencies
     */
    public function __construct(
        public string $identifier,
        public string $displayName,
        public string $templatePath,
        public string $relativeTemplatePath,
        public string $templateName,
        public ?string $documentation = null,
        public ?string $documentationPath = null,
        public ?string $relativeDocumentationPath = null,
        public array $arguments = [],
        public array $slots = [],
        public ?string $variantName = null,
        public ?string $variantDisplayName = null,
        public ?string $variantOf = null,
        public ?string $variantOfDisplayName = null,
        public array $dependencies = [],
        public ?ScenarioDocument $scenarioDocument = null,
        public ?string $scenarioPath = null,
        public ?string $relativeScenarioPath = null,
        public ?SlotPolicyDocument $slotPolicy = null,
        public ?string $slotPolicyPath = null,
        public ?string $relativeSlotPolicyPath = null,
        public bool $slotPolicyInherited = false,
        public ?ComponentLifecycleMetadata $lifecycle = null,
        public ?string $lifecycleMetadataPath = null,
        public ?string $relativeLifecycleMetadataPath = null,
        public bool $lifecycleMetadataInherited = false,
        public array $diagnostics = [],
        public string $supportState = ComponentSupportState::FULLY_SUPPORTED,
    ) {
        ComponentSupportState::assert($supportState);
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new \InvalidArgumentException('Component diagnostics must use the shared diagnostic contract.');
            }
        }
    }

    public function isVariant(): bool
    {
        return $this->variantName !== null && $this->variantOf !== null;
    }

    public function componentIdentifier(): string
    {
        return $this->variantOf ?? $this->identifier;
    }

    public function componentDisplayName(): string
    {
        return $this->variantOfDisplayName ?? $this->displayName;
    }

    /**
     * @return array<string, ComponentArgument>
     */
    public function argumentsByName(): array
    {
        $arguments = [];
        foreach ($this->arguments as $argument) {
            $arguments[$argument->name] = $argument;
        }

        return $arguments;
    }

    public function hasScenarios(): bool
    {
        return $this->scenarioDocument !== null;
    }

    public function effectiveSlotPolicy(string $slotName): SlotPolicy
    {
        return $this->slotPolicy?->forSlot($slotName) ?? new SlotPolicy(true);
    }

    public function withMetadata(
        ?ScenarioDocument $scenarioDocument,
        ?string $scenarioPath,
        ?string $relativeScenarioPath,
        ?SlotPolicyDocument $slotPolicy,
        ?string $slotPolicyPath,
        ?string $relativeSlotPolicyPath,
        bool $slotPolicyInherited,
    ): self {
        return new self(
            identifier: $this->identifier,
            displayName: $this->displayName,
            templatePath: $this->templatePath,
            relativeTemplatePath: $this->relativeTemplatePath,
            templateName: $this->templateName,
            documentation: $this->documentation,
            documentationPath: $this->documentationPath,
            relativeDocumentationPath: $this->relativeDocumentationPath,
            arguments: $this->arguments,
            slots: $this->slots,
            variantName: $this->variantName,
            variantDisplayName: $this->variantDisplayName,
            variantOf: $this->variantOf,
            variantOfDisplayName: $this->variantOfDisplayName,
            dependencies: $this->dependencies,
            scenarioDocument: $scenarioDocument,
            scenarioPath: $scenarioPath,
            relativeScenarioPath: $relativeScenarioPath,
            slotPolicy: $slotPolicy,
            slotPolicyPath: $slotPolicyPath,
            relativeSlotPolicyPath: $relativeSlotPolicyPath,
            slotPolicyInherited: $slotPolicyInherited,
            lifecycle: $this->lifecycle,
            lifecycleMetadataPath: $this->lifecycleMetadataPath,
            relativeLifecycleMetadataPath: $this->relativeLifecycleMetadataPath,
            lifecycleMetadataInherited: $this->lifecycleMetadataInherited,
            diagnostics: $this->diagnostics,
            supportState: $this->supportState,
        );
    }

    public function withLifecycleMetadata(
        ComponentLifecycleMetadata $lifecycle,
        string $lifecycleMetadataPath,
        string $relativeLifecycleMetadataPath,
        bool $lifecycleMetadataInherited,
    ): self {
        return new self(
            identifier: $this->identifier,
            displayName: $this->displayName,
            templatePath: $this->templatePath,
            relativeTemplatePath: $this->relativeTemplatePath,
            templateName: $this->templateName,
            documentation: $this->documentation,
            documentationPath: $this->documentationPath,
            relativeDocumentationPath: $this->relativeDocumentationPath,
            arguments: $this->arguments,
            slots: $this->slots,
            variantName: $this->variantName,
            variantDisplayName: $this->variantDisplayName,
            variantOf: $this->variantOf,
            variantOfDisplayName: $this->variantOfDisplayName,
            dependencies: $this->dependencies,
            scenarioDocument: $this->scenarioDocument,
            scenarioPath: $this->scenarioPath,
            relativeScenarioPath: $this->relativeScenarioPath,
            slotPolicy: $this->slotPolicy,
            slotPolicyPath: $this->slotPolicyPath,
            relativeSlotPolicyPath: $this->relativeSlotPolicyPath,
            slotPolicyInherited: $this->slotPolicyInherited,
            lifecycle: $lifecycle,
            lifecycleMetadataPath: $lifecycleMetadataPath,
            relativeLifecycleMetadataPath: $relativeLifecycleMetadataPath,
            lifecycleMetadataInherited: $lifecycleMetadataInherited,
            diagnostics: $this->diagnostics,
            supportState: $this->supportState,
        );
    }

    public function withIdentifier(string $identifier): self
    {
        $scenarioDocument = $this->scenarioDocument === null
            ? null
            : new ScenarioDocument($identifier, $this->scenarioDocument->scenarios(), $this->scenarioDocument->schemaVersion);

        return new self(
            identifier: $identifier,
            displayName: $this->displayName,
            templatePath: $this->templatePath,
            relativeTemplatePath: $this->relativeTemplatePath,
            templateName: $this->templateName,
            documentation: $this->documentation,
            documentationPath: $this->documentationPath,
            relativeDocumentationPath: $this->relativeDocumentationPath,
            arguments: $this->arguments,
            slots: $this->slots,
            variantName: $this->variantName,
            variantDisplayName: $this->variantDisplayName,
            variantOf: $this->variantOf === null ? null : $this->qualifyRelatedIdentifier($identifier, $this->variantOf),
            variantOfDisplayName: $this->variantOfDisplayName,
            dependencies: array_map(fn (string $dependency): string => $this->qualifyRelatedIdentifier($identifier, $dependency), $this->dependencies),
            scenarioDocument: $scenarioDocument,
            scenarioPath: $this->scenarioPath,
            relativeScenarioPath: $this->relativeScenarioPath,
            slotPolicy: $this->slotPolicy,
            slotPolicyPath: $this->slotPolicyPath,
            relativeSlotPolicyPath: $this->relativeSlotPolicyPath,
            slotPolicyInherited: $this->slotPolicyInherited,
            lifecycle: $this->lifecycle,
            lifecycleMetadataPath: $this->lifecycleMetadataPath,
            relativeLifecycleMetadataPath: $this->relativeLifecycleMetadataPath,
            lifecycleMetadataInherited: $this->lifecycleMetadataInherited,
            diagnostics: $this->diagnostics,
            supportState: $this->supportState,
        );
    }

    private function qualifyRelatedIdentifier(string $qualifiedIdentifier, string $related): string
    {
        if (str_contains($related, ':')) {
            return $related;
        }
        [$library] = explode(':', $qualifiedIdentifier, 2);

        return $library . ':' . $related;
    }
}
