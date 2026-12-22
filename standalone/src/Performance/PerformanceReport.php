<?php

declare(strict_types=1);

namespace Typo3Fractal\Performance;

use JsonSerializable;
use RuntimeException;

final readonly class PerformanceReport implements JsonSerializable
{
    /** @param list<PerformanceMeasurement> $measurements */
    public function __construct(public array $measurements)
    {
        foreach ($measurements as $measurement) {
            if (!$measurement instanceof PerformanceMeasurement) {
                throw new \InvalidArgumentException('Performance reports require typed measurements.');
            }
        }
    }

    public function humanReadable(): string
    {
        $ordered = $this->measurements;
        usort($ordered, static fn (PerformanceMeasurement $left, PerformanceMeasurement $right): int => $right->milliseconds <=> $left->milliseconds);

        return implode("\n", array_map(
            static fn (PerformanceMeasurement $item): string => sprintf(
                '%s %-16s %-32s %8.3f ms%s',
                $item->scope,
                $item->phase,
                $item->scopeId,
                $item->milliseconds,
                $item->cached ? ' cached' : '',
            ),
            $ordered,
        ));
    }

    public function assertWithinRegressionBudget(self $baseline, float $maximumRatio = 1.5): void
    {
        if ($maximumRatio < 1.0) {
            throw new \InvalidArgumentException('Performance regression ratios must be at least 1.0.');
        }
        $baselineByKey = $baseline->byKey();
        foreach ($this->byKey() as $key => $duration) {
            if (($baselineByKey[$key] ?? 0.0) > 0.0 && $duration > $baselineByKey[$key] * $maximumRatio) {
                throw new RuntimeException(sprintf('Performance regression budget exceeded for %s.', $key));
            }
        }
    }

    /** @return array{schemaVersion: int, measurementScope: string, measurements: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'measurementScope' => 'Single-process monotonic durations; compare relative CI baselines, not machines.',
            'measurements' => array_map(static fn (PerformanceMeasurement $item): array => $item->toArray(), $this->measurements),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** @return array<string, float> */
    private function byKey(): array
    {
        $result = [];
        foreach ($this->measurements as $measurement) {
            $result[$measurement->scope . ':' . $measurement->scopeId . ':' . $measurement->phase] = $measurement->milliseconds;
        }

        return $result;
    }
}
