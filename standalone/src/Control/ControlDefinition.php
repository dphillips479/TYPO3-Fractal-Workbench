<?php

declare(strict_types=1);

namespace Typo3Fractal\Control;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class ControlDefinition implements JsonSerializable
{
    public ?string $label;
    public ?string $help;
    public ?string $placeholder;

    /** @var list<ControlChoice> */
    public array $choices;

    /**
     * @param list<ControlChoice> $choices
     */
    public function __construct(
        public string $type,
        ?string $label = null,
        ?string $help = null,
        ?string $placeholder = null,
        array $choices = [],
        public ControlConstraints $constraints = new ControlConstraints(),
        public ?string $serialization = null,
        public ?string $valueProvider = null,
        public ?string $providerId = null,
    ) {
        if (!in_array($type, ControlType::all(), true) && !in_array($type, ['textarea', 'object'], true)) {
            if ($providerId === null) {
                throw new InvalidArgumentException(sprintf('Unsupported core control type "%s".', $type));
            }
            CapabilitySet::assertId($type);
        }
        foreach ($choices as $choice) {
            if (!$choice instanceof ControlChoice) {
                throw new InvalidArgumentException('Control definitions accept only typed choices.');
            }
        }
        for ($index = 0; $index < count($choices); ++$index) {
            for ($other = $index + 1; $other < count($choices); ++$other) {
                if ($choices[$index]->value === $choices[$other]->value) {
                    throw new InvalidArgumentException('Control choices must not contain duplicate values.');
                }
            }
        }
        if ($choices !== [] && !in_array($type, [ControlType::SELECT, ControlType::MULTISELECT], true)) {
            throw new InvalidArgumentException('Only select controls may declare choices.');
        }
        if (in_array($type, [ControlType::SELECT, ControlType::MULTISELECT], true)
            && $choices === []
            && $valueProvider === null
            && $providerId === null
        ) {
            throw new InvalidArgumentException('Select controls require fixed choices or a value provider.');
        }
        if ($serialization !== null && !in_array($serialization, ['string', 'boolean', 'integer', 'number', 'array', 'object', 'mixed'], true)) {
            throw new InvalidArgumentException('Unsupported control serialization type.');
        }
        $coreSerialization = match ($type) {
            ControlType::BOOLEAN => ['boolean', 'mixed'],
            ControlType::INTEGER => ['integer', 'number', 'mixed'],
            ControlType::NUMBER => ['number', 'mixed'],
            ControlType::MULTISELECT, ControlType::LIST => ['array', 'mixed'],
            ControlType::JSON => ['array', 'object', 'mixed'],
            ControlType::READONLY => ['string', 'boolean', 'integer', 'number', 'array', 'object', 'mixed'],
            default => ['string', 'mixed'],
        };
        if ($serialization !== null && in_array($type, ControlType::all(), true) && !in_array($serialization, $coreSerialization, true)) {
            throw new InvalidArgumentException('Control serialization does not match the selected core control type.');
        }
        if ($valueProvider !== null && !in_array($type, [ControlType::SELECT, ControlType::MULTISELECT], true)) {
            throw new InvalidArgumentException('Value providers may be configured only for select controls.');
        }
        if (in_array($type, ControlType::all(), true)) {
            $constraintKeys = array_keys($constraints->values);
            $allowedConstraintKeys = match ($type) {
                ControlType::INTEGER, ControlType::NUMBER => ['min', 'max', 'step'],
                ControlType::TEXT, ControlType::MULTILINE, ControlType::URL, ControlType::COLOR, ControlType::DATETIME => ['minLength', 'maxLength'],
                ControlType::MULTISELECT => ['minItems', 'maxItems'],
                ControlType::LIST => ['minItems', 'maxItems', 'itemType'],
                default => [],
            };
            if (array_diff($constraintKeys, $allowedConstraintKeys) !== []) {
                throw new InvalidArgumentException('A control constraint is not applicable to the selected core control type.');
            }
        }
        foreach ([$valueProvider, $providerId] as $stableId) {
            if ($stableId !== null) {
                CapabilitySet::assertId($stableId);
            }
        }
        $this->label = PublicDiagnosticText::optional($label);
        $this->help = PublicDiagnosticText::optional($help);
        $this->placeholder = PublicDiagnosticText::optional($placeholder);
        $this->choices = array_values($choices);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $definition = ['type' => $this->type];
        foreach (['label', 'help', 'placeholder', 'serialization', 'valueProvider', 'providerId'] as $field) {
            if ($this->{$field} !== null) {
                $definition[$field] = $this->{$field};
            }
        }
        if ($this->choices !== []) {
            $definition['choices'] = array_map(static fn (ControlChoice $choice): array => $choice->toArray(), $this->choices);
        }
        if ($this->constraints->values !== []) {
            $definition['constraints'] = $this->constraints->toArray();
        }

        return $definition;
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
