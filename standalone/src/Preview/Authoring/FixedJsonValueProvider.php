<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Authoring;

use Typo3Fractal\Adapter\AdapterDescriptor;
use Typo3Fractal\Adapter\Provider\PreviewValueProviderDescriptor;
use Typo3Fractal\Adapter\Provider\PreviewValueProviderInterface;
use Typo3Fractal\Adapter\Provider\PreviewValueRequest;
use Typo3Fractal\Adapter\Provider\PreviewValueResult;
use Typo3Fractal\Adapter\Provider\ProviderKind;
use Typo3Fractal\Capability\CapabilityRequirement;

final readonly class FixedJsonValueProvider implements PreviewValueProviderInterface
{
    private PreviewValueResult $result;

    /** @param list<mixed> $values */
    public function __construct(
        private string $id,
        array $values,
        private CapabilityRequirement $requirements = new CapabilityRequirement(),
        private string $origin = AdapterDescriptor::ACCESS_PROJECT,
    ) {
        $this->result = new PreviewValueResult($values);
    }

    public function adapterDescriptor(): AdapterDescriptor
    {
        return new AdapterDescriptor(
            id: $this->id,
            kind: ProviderKind::VALUE,
            requirements: $this->requirements,
            multiple: true,
            access: $this->origin,
            cache: AdapterDescriptor::CACHE_SHARED,
        );
    }

    public function descriptor(): PreviewValueProviderDescriptor
    {
        return new PreviewValueProviderDescriptor(
            id: $this->id,
            outputType: 'mixed',
            requirements: $this->requirements,
            cache: 'shared',
            persistable: true,
        );
    }

    public function values(PreviewValueRequest $request): PreviewValueResult
    {
        return $this->result;
    }
}
