<?php

declare(strict_types=1);

namespace Typo3Fractal\Performance;

final class PerformanceProfiler
{
    /** @var list<PerformanceMeasurement> */
    private array $measurements = [];

    public function measure(string $phase, string $scope, string $scopeId, callable $operation, bool $cached = false): mixed
    {
        $start = hrtime(true);
        try {
            return $operation();
        } finally {
            $this->measurements[] = new PerformanceMeasurement(
                $phase,
                $scope,
                $scopeId,
                (hrtime(true) - $start) / 1_000_000,
                $cached,
            );
        }
    }

    public function report(): PerformanceReport
    {
        return new PerformanceReport($this->measurements);
    }
}
