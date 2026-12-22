<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter;

use JsonSerializable;
use Typo3Fractal\Capability\CapabilityRequirement;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class AdapterBundleMetadata implements JsonSerializable
{
    public CapabilityRequirement $requirements;

    /** @param list<string> $provides */
    public function __construct(
        public string $id,
        public AdapterMetadata $metadata,
        ?CapabilityRequirement $requirements = null,
        public array $provides = [],
        public int $apiVersion = AdapterApi::CURRENT,
    ) {
        CapabilitySet::assertId($id);
        if ($apiVersion < 1) {
            throw new \InvalidArgumentException('Adapter bundle API versions must be positive.');
        }
        foreach ($provides as $capability) {
            CapabilitySet::assertId($capability);
        }
        if (count($provides) !== count(array_unique($provides))) {
            throw new \InvalidArgumentException('Adapter bundle capabilities must be unique.');
        }
        $this->requirements = $requirements ?? new CapabilityRequirement();
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'apiVersion' => $this->apiVersion,
            'metadata' => $this->metadata->toArray(),
            'requirements' => $this->requirements->toArray(),
            'provides' => $this->provides,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
