<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use JsonSerializable;

final readonly class StandaloneConfigurationResolution implements JsonSerializable
{
    public function __construct(
        public ResolvedFractalConfiguration $resolved,
        public ?FractalConfigurationSnapshot $snapshot = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'resolved' => $this->resolved->toArray(),
            'snapshot' => $this->snapshot?->toArray(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
