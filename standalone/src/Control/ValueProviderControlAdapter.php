<?php

declare(strict_types=1);

namespace Typo3Fractal\Control;

use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Adapter\Provider\ControlDescriptor;
use Typo3Fractal\Adapter\Provider\InspectorControlProviderInterface;
use Typo3Fractal\Adapter\Provider\PreviewValueRequest;
use Typo3Fractal\Adapter\Provider\ProviderKind;
use Typo3Fractal\Component\ComponentArgument;
use Typo3Fractal\Value\ValueProviderRegistry;

/** Adapts one selected value provider to the inspector-control contract. */
final readonly class ValueProviderControlAdapter implements InspectorControlProviderInterface
{
    public function __construct(
        private string $providerId,
        private ValueProviderRegistry $values,
    ) {}

    public function adapterDescriptor(): AdapterDescriptor
    {
        return new AdapterDescriptor(
            id: $this->providerId,
            kind: ProviderKind::CONTROL,
            priority: -1000,
            multiple: true,
            access: AdapterDescriptor::ACCESS_INTERNAL,
            cache: AdapterDescriptor::CACHE_REQUEST,
        );
    }

    public function control(ComponentArgument $argument, AdapterContext $context): ?ControlDescriptor
    {
        $result = $this->values->values(
            $this->providerId,
            new PreviewValueRequest($context, $argument),
            new ControlDefinition(ControlType::READONLY),
        );
        if ($result->values === []) {
            return null;
        }

        return new ControlDescriptor(
            id: $this->providerId . '.choice',
            type: ControlType::SELECT,
            label: $this->label($argument->name),
            options: [
                'serialization' => 'mixed',
                'valueProvider' => $this->providerId,
            ],
        );
    }

    private function label(string $name): string
    {
        $label = preg_replace('/(?<!^)[A-Z]/', ' $0', str_replace(['_', '.', '-'], ' ', $name));

        return ucfirst(trim(is_string($label) ? $label : $name));
    }
}
