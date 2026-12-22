<?php

declare(strict_types=1);

namespace Typo3Fractal\Dashboard;

use JsonSerializable;
use Typo3Fractal\Asset\AssetType;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class DashboardAsset implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $type,
        public ?string $providerId = null,
        public string $state = 'resolved',
    ) {
        CapabilitySet::assertId($id);
        if (!in_array($type, AssetType::all(), true)) {
            throw new \InvalidArgumentException('Dashboard asset types must use the canonical asset contract.');
        }
        if ($providerId !== null) {
            CapabilitySet::assertId($providerId);
        }
        if (!in_array($state, ['resolved', 'unavailable', 'error'], true)) {
            throw new \InvalidArgumentException('Dashboard asset state is unsupported.');
        }
    }

    /** @return array{id: string, type: string, providerId: ?string, state: string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'providerId' => $this->providerId,
            'state' => $this->state,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
