<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilityRequirement;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class PreviewValueProviderDescriptor implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $outputType,
        public CapabilityRequirement $requirements = new CapabilityRequirement(),
        public string $cache = 'none',
        public bool $persistable = false,
    ) {
        CapabilitySet::assertId($id);
        if (trim($outputType) === '' || preg_match('/[\x00-\x1F\x7F]/', $outputType) === 1) {
            throw new InvalidArgumentException('Preview value output types must be non-empty safe strings.');
        }
        if (!in_array($cache, ['none', 'request', 'shared'], true)) {
            throw new InvalidArgumentException('Preview value cache metadata is unsupported.');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'outputType' => $this->outputType,
            'requirements' => $this->requirements->toArray(),
            'cache' => $this->cache,
            'persistable' => $this->persistable,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
