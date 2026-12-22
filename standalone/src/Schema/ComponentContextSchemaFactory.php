<?php

declare(strict_types=1);

namespace Typo3Fractal\Schema;

use Typo3Fractal\Component\ComponentArgument;
use Typo3Fractal\Component\ComponentDefinition;
use Typo3Fractal\Control\ControlMetadataDocument;
use Typo3Fractal\Control\ControlRegistry;
use Typo3Fractal\Control\ControlDefinition;
use Typo3Fractal\Control\ControlType;
use Typo3Fractal\Renderer\PortableComponentDefinition;

final class ComponentContextSchemaFactory
{
    public function __construct(private readonly ControlRegistry $controlRegistry = new ControlRegistry()) {}

    public function create(
        ComponentDefinition $component,
        ?ControlMetadataDocument $controlMetadata = null,
    ): ComponentContextSchema
    {
        $controls = [];
        if ($controlMetadata !== null) {
            $argumentNames = array_map(static fn (ComponentArgument $argument): string => $argument->name, $component->arguments);
            $unknownMetadata = array_values(array_diff($controlMetadata->argumentNames(), $argumentNames));
            if ($unknownMetadata !== []) {
                throw new \InvalidArgumentException(sprintf(
                    'Control metadata references unknown argument "%s".',
                    $unknownMetadata[0],
                ));
            }
        }

        foreach ($component->arguments as $argument) {
            $controls[] = $this->argumentControl($argument, $controlMetadata);
        }
        foreach ($component->slots as $slotName) {
            $controls[] = $this->slotControl($slotName);
        }

        return ComponentContextSchema::forComponent($component, $controls);
    }

    private function argumentControl(
        ComponentArgument $argument,
        ?ControlMetadataDocument $controlMetadata,
    ): ComponentControl
    {
        $valueType = $this->normalizeFluidType($argument->type);
        $metadata = $controlMetadata?->forArgument($argument->name);
        $definition = ($metadata !== null || $this->controlRegistry->hasProviders())
            ? $this->controlRegistry->resolve($argument, $metadata)
            : null;

        if (PortableComponentDefinition::isTypolinkType($argument->type) && $metadata === null && ($definition === null || ($definition->type === ControlType::TEXT && $definition->providerId === null && $definition->label === null))) {
            $definition = new ControlDefinition(ControlType::TEXT, help: 'Enter a TYPO3 link parameter, for example https://example.test/ or t3://page?uid=1.', serialization: 'string');
        }

        return new ComponentControl(
            name: $argument->name,
            source: ComponentControl::SOURCE_ARGUMENT,
            valueType: $valueType,
            controlType: $definition?->type ?? $this->controlTypeForValueType($valueType),
            required: !$argument->optional,
            defaultValue: $this->parseDefaultValue($argument->default, $valueType),
            description: $argument->description,
            definition: $definition,
        );
    }

    private function slotControl(string $slotName): ComponentControl
    {
        return new ComponentControl(
            name: $slotName,
            source: ComponentControl::SOURCE_SLOT,
            valueType: 'slot',
            controlType: 'textarea',
            required: false,
            defaultValue: '',
        );
    }

    private function normalizeFluidType(?string $type): string
    {
        $portable = PortableComponentDefinition::type($type);
        if ($portable === 'string') return 'string';
        $normalized = strtolower(ltrim(trim($type ?? ''), '?'));
        if ($normalized === '') {
            return 'mixed';
        }

        if (str_contains($normalized, '|')) {
            return 'mixed';
        }

        if (str_starts_with($normalized, 'array<') || str_ends_with($normalized, '[]')) {
            return 'array';
        }

        if (str_contains($normalized, '\\')) {
            return 'object';
        }

        return match ($normalized) {
            'bool', 'boolean' => 'boolean',
            'int', 'integer' => 'integer',
            'float', 'double' => 'number',
            'array' => 'array',
            'string' => 'string',
            'object' => 'object',
            default => 'mixed',
        };
    }

    private function controlTypeForValueType(string $valueType): string
    {
        return match ($valueType) {
            'boolean' => 'boolean',
            'integer', 'number' => 'number',
            'array' => 'json',
            'object' => 'object',
            default => 'text',
        };
    }

    private function parseDefaultValue(?string $defaultValue, string $valueType): mixed
    {
        if ($defaultValue === null) {
            return null;
        }

        $scalar = $this->unwrapFluidExpression(trim($defaultValue));

        return match ($valueType) {
            'boolean' => $this->parseBooleanDefault($scalar),
            'integer' => is_numeric($scalar) ? (int)$scalar : $defaultValue,
            'number' => is_numeric($scalar) ? (float)$scalar : $defaultValue,
            'array' => (new FluidDefaultValueParser())->parseCollection($defaultValue),
            default => $defaultValue,
        };
    }

    private function unwrapFluidExpression(string $value): string
    {
        if (preg_match('/^\{(.+)\}$/s', $value, $matches) === 1) {
            return trim($matches[1]);
        }

        return $value;
    }

    private function parseBooleanDefault(string $value): bool|string
    {
        return match (strtolower($value)) {
            '1', 'true', 'yes' => true,
            '0', 'false', 'no' => false,
            default => $value,
        };
    }
}
