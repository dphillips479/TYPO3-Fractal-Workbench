<?php

declare(strict_types=1);

namespace Typo3Fractal\Composition;

use stdClass;
use Typo3Fractal\Component\ComponentArgument;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Component\StandaloneComponentCollection;
use Typo3Fractal\Scenario\ComponentNode;
use Typo3Fractal\Scenario\ScenarioNode;
use Typo3Fractal\Scenario\TextNode;
use Typo3Fractal\Validation\ContractLimits;
use Typo3Fractal\Validation\ContractViolation;
use Typo3Fractal\Validation\JsonPointer;
use Typo3Fractal\Validation\ValidationResult;
use Typo3Fractal\Validation\ViolationCode;

final class CompositionValidator
{
    /** @var list<ContractViolation> */
    private array $violations = [];

    private int $nodeCount = 0;

    public function __construct(
        private readonly StandaloneComponentCollection $components,
    ) {}

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, string|list<ScenarioNode>> $slots
     */
    public function validate(ComponentDefinition $root, array $arguments, array $slots): ValidationResult
    {
        $this->violations = [];
        $this->nodeCount = 0;
        $this->validateArguments($arguments, $root, '/arguments', $root->identifier);
        $this->validateSlots($slots, $root, '/slots', [$root->identifier], 1, $root->identifier);

        return new ValidationResult($this->violations);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function validateArguments(
        array $arguments,
        ComponentDefinition $component,
        string $path,
        string $sourceComponent,
    ): void {
        $declaredArguments = $component->argumentsByName();
        foreach ($arguments as $name => $value) {
            $argumentPath = JsonPointer::append($path, $name);
            $argument = $declaredArguments[$name] ?? null;
            if (!$argument instanceof ComponentArgument) {
                $this->violate(
                    ViolationCode::UNKNOWN_ARGUMENT,
                    $argumentPath,
                    sprintf('Argument "%s" is not declared by component "%s".', $name, $component->identifier),
                    $sourceComponent,
                );
                continue;
            }
            if ($argument->type !== null && !$this->argumentValueMatchesType($value, $argument->type)) {
                $this->violate(
                    ViolationCode::INVALID_ARGUMENT_VALUE,
                    $argumentPath,
                    sprintf('Argument "%s" does not match declared type "%s".', $name, $argument->type),
                    $sourceComponent,
                );
            }
        }

        foreach ($component->arguments as $argument) {
            if (!$argument->optional && !array_key_exists($argument->name, $arguments)) {
                $this->violate(
                    ViolationCode::INVALID_ARGUMENT_VALUE,
                    JsonPointer::append($path, $argument->name),
                    sprintf('Required argument "%s" is missing for component "%s".', $argument->name, $component->identifier),
                    $sourceComponent,
                );
            }
        }
    }

    /**
     * @param array<string, string|list<ScenarioNode>> $slots
     * @param list<string> $componentStack
     */
    private function validateSlots(
        array $slots,
        ComponentDefinition $component,
        string $path,
        array $componentStack,
        int $componentDepth,
        string $sourceComponent,
    ): void {
        foreach ($slots as $slotName => $content) {
            $slotPath = JsonPointer::append($path, $slotName);
            if (!in_array($slotName, $component->slots, true)) {
                $this->violate(
                    ViolationCode::UNKNOWN_SLOT,
                    $slotPath,
                    sprintf('Slot "%s" is not declared by component "%s".', $slotName, $component->identifier),
                    $sourceComponent,
                );
                continue;
            }

            if (is_string($content)) {
                continue;
            }
            if (!is_array($content)) {
                $this->violate(
                    ViolationCode::UNKNOWN_NODE_TYPE,
                    $slotPath,
                    'Structured slot content must be an ordered list of scenario nodes.',
                    $sourceComponent,
                );
                continue;
            }

            $policy = $component->effectiveSlotPolicy($slotName);
            foreach ($content as $nodeIndex => $node) {
                $nodePath = JsonPointer::append($slotPath, $nodeIndex);
                ++$this->nodeCount;
                if ($this->nodeCount > ContractLimits::MAX_NODES_PER_SCENARIO) {
                    $this->violate(
                        ViolationCode::MAX_NODES_EXCEEDED,
                        $nodePath,
                        sprintf('A composition may contain at most %d nodes.', ContractLimits::MAX_NODES_PER_SCENARIO),
                        $sourceComponent,
                    );
                    return;
                }

                if ($node instanceof TextNode) {
                    if (!$policy->textAllowed) {
                        $this->violate(
                            ViolationCode::TEXT_NOT_ALLOWED,
                            $nodePath,
                            sprintf('Text is not allowed in slot "%s" of component "%s".', $slotName, $component->identifier),
                            $sourceComponent,
                        );
                    }
                    continue;
                }
                if (!$node instanceof ComponentNode) {
                    $this->violate(
                        ViolationCode::UNKNOWN_NODE_TYPE,
                        $nodePath,
                        'Structured slot content may contain only text or component nodes.',
                        $sourceComponent,
                    );
                    continue;
                }

                $nestedIdentifier = $node->componentIdentifier;
                $componentPath = JsonPointer::append($nodePath, 'component');
                if (in_array($nestedIdentifier, $componentStack, true)) {
                    $this->violate(
                        ViolationCode::CYCLE_DETECTED,
                        $componentPath,
                        sprintf('Component "%s" creates a recursive composition cycle.', $nestedIdentifier),
                        $sourceComponent,
                    );
                    continue;
                }

                $nestedDepth = $componentDepth + 1;
                if ($nestedDepth > ContractLimits::MAX_COMPONENT_DEPTH) {
                    $this->violate(
                        ViolationCode::MAX_DEPTH_EXCEEDED,
                        $nodePath,
                        sprintf('Component nesting may not exceed depth %d.', ContractLimits::MAX_COMPONENT_DEPTH),
                        $sourceComponent,
                    );
                    continue;
                }

                try {
                    $nested = $this->components->definitionForIdentifier($nestedIdentifier);
                } catch (\InvalidArgumentException) {
                    $this->violate(
                        ViolationCode::UNKNOWN_COMPONENT,
                        $componentPath,
                        sprintf('Nested component "%s" was not discovered.', $nestedIdentifier),
                        $sourceComponent,
                    );
                    continue;
                }

                $category = explode('.', $nestedIdentifier, 2)[0];
                if (!in_array($nestedIdentifier, $policy->componentIdentifiers(), true)
                    && !in_array($category, $policy->categories(), true)
                ) {
                    $this->violate(
                        ViolationCode::COMPONENT_NOT_ALLOWED,
                        $componentPath,
                        sprintf('Nested component "%s" is not allowed in slot "%s".', $nestedIdentifier, $slotName),
                        $sourceComponent,
                    );
                }

                $this->validateArguments(
                    $node->arguments(),
                    $nested,
                    JsonPointer::append($nodePath, 'arguments'),
                    $sourceComponent,
                );
                $this->validateSlots(
                    $node->slots(),
                    $nested,
                    JsonPointer::append($nodePath, 'slots'),
                    [...$componentStack, $nestedIdentifier],
                    $nestedDepth,
                    $sourceComponent,
                );
            }
        }
    }

    private function argumentValueMatchesType(mixed $value, string $declaredType): bool
    {
        $type = strtolower(trim($declaredType));
        if (str_contains($type, '|')) {
            foreach (explode('|', $type) as $candidate) {
                if ($this->argumentValueMatchesType($value, $candidate)) {
                    return true;
                }
            }

            return false;
        }
        if (str_starts_with($type, '?')) {
            return $value === null || $this->argumentValueMatchesType($value, substr($type, 1));
        }

        return match ($type) {
            'mixed' => true,
            'null' => $value === null,
            'string' => is_string($value),
            'bool', 'boolean' => is_bool($value),
            'int', 'integer' => is_int($value),
            'float', 'double', 'number' => is_int($value) || is_float($value),
            'array' => is_array($value) || $value instanceof stdClass,
            'object' => $value instanceof stdClass,
            default => true,
        };
    }

    private function violate(string $code, string $path, string $message, string $sourceComponent): void
    {
        $this->violations[] = new ContractViolation($code, $path, $message, $sourceComponent);
    }
}
