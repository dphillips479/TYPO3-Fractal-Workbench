<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\Diagnostic;

final readonly class NormalizedAuditResult implements JsonSerializable
{
    /** @var list<AuditFinding> */
    public array $findings;

    /** @var list<AuditArtifact> */
    public array $artifacts;

    /** @var list<AuditSuppression> */
    public array $suppressions;

    /** @var list<Diagnostic> */
    public array $diagnostics;

    /**
     * @param list<AuditFinding> $findings
     * @param list<AuditArtifact> $artifacts
     * @param list<AuditSuppression> $suppressions
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(
        public string $adapterId,
        public string $kind,
        public string $source,
        public string $status,
        public AuditTarget $target,
        array $findings = [],
        array $artifacts = [],
        array $suppressions = [],
        array $diagnostics = [],
    ) {
        CapabilitySet::assertId($adapterId);
        if (!in_array($kind, AuditKind::all(), true)
            || !in_array($source, ['local', 'imported', 'remote'], true)
            || !in_array($status, ['passed', 'failed', 'unavailable'], true)
        ) {
            throw new InvalidArgumentException('Normalized audit kind, source, or status is invalid.');
        }
        $this->findings = $this->typedUnique($findings, AuditFinding::class, static fn (AuditFinding $item): string => $item->id, 'findings');
        $this->artifacts = $this->typedUnique($artifacts, AuditArtifact::class, static fn (AuditArtifact $item): string => $item->kind, 'artifacts');
        $this->suppressions = $this->typedUnique($suppressions, AuditSuppression::class, static fn (AuditSuppression $item): string => $item->id, 'suppressions');
        $suppressionsById = [];
        foreach ($this->suppressions as $suppression) {
            $suppressionsById[$suppression->id] = $suppression;
        }
        $usedSuppressions = [];
        foreach ($this->findings as $finding) {
            if ($finding->suppressedBy === null) {
                continue;
            }
            $suppression = $suppressionsById[$finding->suppressedBy] ?? null;
            if (!$suppression instanceof AuditSuppression || !$suppression->matches($target, $finding)) {
                throw new InvalidArgumentException('Suppressed findings require matching in-scope suppression metadata.');
            }
            $usedSuppressions[$suppression->id] = true;
        }
        if (count($usedSuppressions) !== count($this->suppressions)) {
            throw new InvalidArgumentException('Normalized audit results cannot retain unused suppressions.');
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('Normalized audit results accept only shared diagnostics.');
            }
        }
        if ($kind === AuditKind::ACCESSIBILITY && $artifacts !== []) {
            throw new InvalidArgumentException('Accessibility audit results cannot carry visual artifacts.');
        }
        if ($kind === AuditKind::VISUAL && $this->artifacts !== []) {
            $byKind = [];
            foreach ($this->artifacts as $artifact) {
                $byKind[$artifact->kind] = $artifact;
            }
            if (!isset($byKind['baseline'], $byKind['current'])
                || ($status === 'failed' && !isset($byKind['diff']))
                || count(array_unique(array_map(static fn (AuditArtifact $artifact): string => $artifact->width . 'x' . $artifact->height, $this->artifacts))) !== 1
            ) {
                throw new InvalidArgumentException('Visual artifact sets require matching baseline/current dimensions and failed diffs.');
            }
        }
        if ($status === 'unavailable' && ($findings !== [] || $artifacts !== [] || $diagnostics === [])) {
            throw new InvalidArgumentException('Unavailable audits require diagnostics and no promoted evidence.');
        }
        if ($status === 'passed' && array_filter($this->findings, static fn (AuditFinding $finding): bool => $finding->suppressedBy === null) !== []) {
            throw new InvalidArgumentException('Passed audits cannot retain unsuppressed findings.');
        }
        $this->diagnostics = array_values($diagnostics);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'adapterId' => $this->adapterId,
            'kind' => $this->kind,
            'source' => $this->source,
            'status' => $this->status,
            'target' => $this->target->toArray(),
            'findings' => array_map(static fn (AuditFinding $item): array => $item->toArray(), $this->findings),
            'artifacts' => array_map(static fn (AuditArtifact $item): array => $item->toArray(), $this->artifacts),
            'suppressions' => array_map(static fn (AuditSuppression $item): array => $item->toArray(), $this->suppressions),
            'diagnostics' => array_map(static fn (Diagnostic $item): array => $item->toArray(), $this->diagnostics),
        ];
    }

    public function jsonSerialize(): array { return $this->toArray(); }

    /**
     * @template T of object
     * @param list<T> $items
     * @param class-string<T> $class
     * @param callable(T): string $id
     * @return list<T>
     */
    private function typedUnique(array $items, string $class, callable $id, string $label): array
    {
        $ids = [];
        foreach ($items as $item) {
            if (!$item instanceof $class || isset($ids[$id($item)])) {
                throw new InvalidArgumentException(sprintf('Normalized audit %s must be typed and unique.', $label));
            }
            $ids[$id($item)] = true;
        }
        return array_values($items);
    }
}
