<?php

declare(strict_types=1);

namespace Typo3Fractal\Asset;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class AssetProvenance implements JsonSerializable
{
    public function __construct(
        public string $providerId,
        public string $sourceType,
        public string $sourceId,
    ) {
        CapabilitySet::assertId($providerId);
        if (!in_array($sourceType, ['direct', 'manifest', 'native'], true)) {
            throw new InvalidArgumentException('Asset provenance source types are unsupported.');
        }
        $segments = explode('/', $sourceId);
        if ($sourceId === '' || strlen($sourceId) > 512 || str_contains($sourceId, "\0") || str_contains($sourceId, '\\')
            || str_starts_with($sourceId, '/') || preg_match('/^[A-Za-z]:/', $sourceId) === 1
            || array_intersect($segments, ['', '.', '..']) !== []
            || preg_match('/^[A-Za-z0-9.][A-Za-z0-9._:\/-]*$/D', $sourceId) !== 1
        ) {
            throw new InvalidArgumentException('Asset provenance source IDs must be safe logical or relative identifiers.');
        }
    }

    /** @return array{providerId: string, sourceType: string, sourceId: string} */
    public function toArray(): array
    {
        return [
            'providerId' => $this->providerId,
            'sourceType' => $this->sourceType,
            'sourceId' => $this->sourceId,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
