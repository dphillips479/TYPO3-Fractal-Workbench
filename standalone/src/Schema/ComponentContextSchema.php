<?php

declare(strict_types=1);

namespace Typo3Fractal\Schema;

use Typo3Fractal\Component\ComponentDefinition;

final readonly class ComponentContextSchema
{
    /**
     * @param list<ComponentControl> $controls
     */
    public function __construct(
        public string $componentIdentifier,
        public string $displayName,
        public array $controls,
    ) {}

    /**
     * @param list<ComponentControl> $controls
     */
    public static function forComponent(ComponentDefinition $component, array $controls): self
    {
        return new self($component->identifier, $component->displayName, $controls);
    }

    /**
     * @return array<string, ComponentControl>
     */
    public function argumentControls(): array
    {
        return $this->controlsBySource(ComponentControl::SOURCE_ARGUMENT);
    }

    /**
     * @return array<string, ComponentControl>
     */
    public function slotControls(): array
    {
        return $this->controlsBySource(ComponentControl::SOURCE_SLOT);
    }

    /**
     * @return array{
     *     component: array{identifier: string, displayName: string},
     *     context: array{arguments: array<string, mixed>, slots: array<string, mixed>},
     *     controls: array{arguments: array<string, array<string, mixed>>, slots: array<string, array<string, mixed>>}
     * }
     */
    public function toArray(): array
    {
        return [
            'component' => [
                'identifier' => $this->componentIdentifier,
                'displayName' => $this->displayName,
            ],
            'context' => [
                'arguments' => $this->defaultValuesForSource(ComponentControl::SOURCE_ARGUMENT),
                'slots' => $this->defaultValuesForSource(ComponentControl::SOURCE_SLOT),
            ],
            'controls' => [
                'arguments' => $this->controlArraysForSource(ComponentControl::SOURCE_ARGUMENT),
                'slots' => $this->controlArraysForSource(ComponentControl::SOURCE_SLOT),
            ],
        ];
    }

    /**
     * @return array<string, ComponentControl>
     */
    private function controlsBySource(string $source): array
    {
        $controls = [];
        foreach ($this->controls as $control) {
            if ($control->source === $source) {
                $controls[$control->name] = $control;
            }
        }

        return $controls;
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultValuesForSource(string $source): array
    {
        $defaults = [];
        foreach ($this->controlsBySource($source) as $control) {
            if ($source === ComponentControl::SOURCE_SLOT || $control->defaultValue !== null) {
                $defaults[$control->name] = $control->defaultValue;
            }
        }

        return $defaults;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function controlArraysForSource(string $source): array
    {
        $controls = [];
        foreach ($this->controlsBySource($source) as $name => $control) {
            $controls[$name] = $control->toArray();
        }

        return $controls;
    }
}
