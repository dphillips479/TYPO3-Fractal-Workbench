<?php

declare(strict_types=1);

namespace Typo3Fractal\Registry;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class AdapterResolution implements JsonSerializable
{
    public const AUTOMATIC = 'automatic';
    public const EXPLICIT = 'explicit';
    public const ADDITIVE = 'additive';
    public const UNAVAILABLE = 'unavailable';

    /** @param list<string> $adapterIds @param list<AdapterResolutionProvider> $providers */
    public function __construct(
        public string $kind,
        public string $mode,
        public array $adapterIds,
        public string $explanation,
        public array $providers = [],
    ) {
        CapabilitySet::assertId($kind);
        if (!in_array($mode, [self::AUTOMATIC, self::EXPLICIT, self::ADDITIVE, self::UNAVAILABLE], true)) {
            throw new InvalidArgumentException('Adapter resolution mode is unsupported.');
        }
        foreach ($adapterIds as $adapterId) {
            CapabilitySet::assertId($adapterId);
        }
        if (count($adapterIds) !== count(array_unique($adapterIds))) {
            throw new InvalidArgumentException('Adapter resolution IDs must be unique.');
        }
        if (($mode === self::UNAVAILABLE) !== ($adapterIds === [])) {
            throw new InvalidArgumentException('Only unavailable adapter resolutions may have no selected IDs.');
        }
        if ($explanation === '' || strlen($explanation) > 500
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $explanation) === 1
        ) {
            throw new InvalidArgumentException('Adapter resolution explanations must be bounded public text.');
        }
        foreach ($providers as $provider) {
            if (!$provider instanceof AdapterResolutionProvider) {
                throw new InvalidArgumentException('Adapter resolutions accept only typed provider reports.');
            }
        }
    }

    /** @return array{kind: string, mode: string, adapterIds: list<string>, explanation: string, providers: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind,
            'mode' => $this->mode,
            'adapterIds' => $this->adapterIds,
            'explanation' => $this->explanation,
            'providers' => array_map(
                static fn (AdapterResolutionProvider $provider): array => $provider->toArray(),
                $this->providers,
            ),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
