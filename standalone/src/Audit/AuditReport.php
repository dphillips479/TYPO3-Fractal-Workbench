<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use InvalidArgumentException;
use JsonSerializable;
use Throwable;

final readonly class AuditReport implements JsonSerializable
{
    /** @var list<NormalizedAuditResult> */
    private array $results;

    /** @var array<string, Throwable> */
    private array $trustedCauses;

    /**
     * @param list<NormalizedAuditResult> $results
     * @param array<string, Throwable> $trustedCauses
     */
    public function __construct(public AuditTarget $target, array $results, array $trustedCauses = [])
    {
        if ($results === [] || count($results) > 64) {
            throw new InvalidArgumentException('Audit reports require between 1 and 64 adapter results.');
        }
        $ids = [];
        foreach ($results as $result) {
            if (!$result instanceof NormalizedAuditResult
                || isset($ids[$result->adapterId])
                || $result->target->toArray() !== $target->toArray()
            ) {
                throw new InvalidArgumentException('Audit report results must be typed, unique, and target-identical.');
            }
            $ids[$result->adapterId] = true;
        }
        foreach ($trustedCauses as $adapterId => $cause) {
            if (!isset($ids[$adapterId]) || !$cause instanceof Throwable) {
                throw new InvalidArgumentException('Trusted audit causes must belong to report adapters.');
            }
        }
        usort($results, static fn (NormalizedAuditResult $left, NormalizedAuditResult $right): int => strcmp($left->adapterId, $right->adapterId));
        $this->results = array_values($results);
        $this->trustedCauses = $trustedCauses;
    }

    /** @return list<NormalizedAuditResult> */
    public function results(): array { return $this->results; }

    public function trustedCause(string $adapterId): ?Throwable { return $this->trustedCauses[$adapterId] ?? null; }

    public function machineStatus(): string
    {
        $statuses = array_map(static fn (NormalizedAuditResult $result): string => $result->status, $this->results);
        return in_array('failed', $statuses, true) ? 'failed' : (in_array('unavailable', $statuses, true) ? 'partial' : 'passed');
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'machineStatus' => $this->machineStatus(),
            'target' => $this->target->toArray(),
            'results' => array_map(static fn (NormalizedAuditResult $result): array => $result->toArray(), $this->results),
        ];
    }

    public function jsonSerialize(): array { return $this->toArray(); }
}
