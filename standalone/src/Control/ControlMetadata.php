<?php

declare(strict_types=1);

namespace Typo3Fractal\Control;

use InvalidArgumentException;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class ControlMetadata
{
    /** @var list<ControlChoice> */
    public array $choices;

    /**
     * @param list<ControlChoice> $choices
     */
    public function __construct(
        public string $type,
        public ?string $label = null,
        public ?string $help = null,
        public ?string $placeholder = null,
        array $choices = [],
        public ControlConstraints $constraints = new ControlConstraints(),
        public ?string $serialization = null,
        public ?string $valueProvider = null,
        public ?string $controlProvider = null,
    ) {
        foreach ([$valueProvider, $controlProvider] as $id) {
            if ($id !== null) {
                CapabilitySet::assertId($id);
            }
        }
        $this->choices = array_values($choices);
        $this->definition($controlProvider);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $allowed = ['type', 'label', 'help', 'placeholder', 'choices', 'constraints', 'serialization', 'valueProvider', 'controlProvider'];
        foreach (array_keys($data) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new InvalidArgumentException('Control metadata contains an unsupported field; implementation class and service names are forbidden.');
            }
        }
        if (!isset($data['type']) || !is_string($data['type'])) {
            throw new InvalidArgumentException('Control metadata requires a string type.');
        }
        foreach (['label', 'help', 'placeholder', 'serialization', 'valueProvider', 'controlProvider'] as $field) {
            if (isset($data[$field]) && !is_string($data[$field])) {
                throw new InvalidArgumentException(sprintf('Control metadata field "%s" must be a string.', $field));
            }
        }
        if (isset($data['choices']) && (!is_array($data['choices']) || !array_is_list($data['choices']))) {
            throw new InvalidArgumentException('Control choices must be an ordered list.');
        }
        $choices = [];
        foreach ($data['choices'] ?? [] as $choice) {
            if (!is_array($choice) || array_diff(array_keys($choice), ['value', 'label']) !== [] || !array_key_exists('value', $choice) || !isset($choice['label']) || !is_string($choice['label'])) {
                throw new InvalidArgumentException('Each control choice requires only a scenario-safe scalar value and string label.');
            }
            if (!is_string($choice['value']) && !is_int($choice['value']) && !is_float($choice['value']) && !is_bool($choice['value']) && $choice['value'] !== null) {
                throw new InvalidArgumentException('Control choice values must be scenario-safe JSON scalars.');
            }
            $choices[] = new ControlChoice($choice['value'], $choice['label']);
        }
        if (isset($data['constraints']) && !is_array($data['constraints'])) {
            throw new InvalidArgumentException('Control constraints must be an object.');
        }

        return new self(
            type: $data['type'],
            label: $data['label'] ?? null,
            help: $data['help'] ?? null,
            placeholder: $data['placeholder'] ?? null,
            choices: $choices,
            constraints: new ControlConstraints($data['constraints'] ?? []),
            serialization: $data['serialization'] ?? null,
            valueProvider: $data['valueProvider'] ?? null,
            controlProvider: $data['controlProvider'] ?? null,
        );
    }

    public function definition(?string $providerId = null): ControlDefinition
    {
        return new ControlDefinition(
            type: $this->type,
            label: $this->label,
            help: $this->help,
            placeholder: $this->placeholder,
            choices: $this->choices,
            constraints: $this->constraints,
            serialization: $this->serialization,
            valueProvider: $this->valueProvider,
            providerId: $providerId,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $metadata = $this->definition($this->controlProvider)->toArray();
        unset($metadata['providerId']);
        if ($this->controlProvider !== null) {
            $metadata['controlProvider'] = $this->controlProvider;
        }

        return $metadata;
    }
}
