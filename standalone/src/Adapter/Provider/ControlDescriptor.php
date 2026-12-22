<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;
final readonly class ControlDescriptor implements JsonSerializable
{
    public string $label;

    /** @var array<string, mixed> */
    public array $options;

    /** @param array<string, mixed> $options */
    public function __construct(
        public string $id,
        public string $type,
        string $label,
        array $options = [],
    ) {
        CapabilitySet::assertId($id);
        CapabilitySet::assertId($type);
        $this->label = PublicDiagnosticText::required($label, 'control label');
        foreach ($options as $name => $value) {
            if (!is_string($name) || preg_match('/^[a-z][a-zA-Z0-9._-]*$/D', $name) !== 1) {
                throw new InvalidArgumentException('Control option keys must be stable identifiers.');
            }
            ImmutableProviderValue::copy($value);
        }
        $this->options = ImmutableProviderValue::copyMap($options);
    }

    /** @return array{id: string, type: string, label: string, options: array<string, mixed>} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'label' => $this->label,
            'options' => $this->options,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
