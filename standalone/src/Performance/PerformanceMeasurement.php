<?php

declare(strict_types=1);

namespace Typo3Fractal\Performance;

use InvalidArgumentException;
use JsonSerializable;

final readonly class PerformanceMeasurement implements JsonSerializable
{
    public function __construct(
        public string $phase,
        public string $scope,
        public string $scopeId,
        public float $milliseconds,
        public bool $cached = false,
    ) {
        if (!in_array($phase, ['discovery', 'parsing', 'rendering', 'asset-resolution', 'export'], true)
            || !in_array($scope, ['workspace', 'library', 'component'], true)
            || $scopeId === '' || $milliseconds < 0 || !is_finite($milliseconds)
        ) {
            throw new InvalidArgumentException('Performance measurement scope or duration is invalid.');
        }
    }

    /** @return array{phase: string, scope: string, scopeId: string, milliseconds: float, cached: bool} */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
