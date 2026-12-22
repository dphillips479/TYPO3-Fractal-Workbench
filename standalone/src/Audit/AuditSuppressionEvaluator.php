<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use DateTimeImmutable;
use InvalidArgumentException;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final class AuditSuppressionEvaluator
{
    /** @param list<AuditSuppression> $suppressions */
    public function apply(NormalizedAuditResult $result, array $suppressions, DateTimeImmutable $now): NormalizedAuditResult
    {
        $byId = [];
        foreach ($suppressions as $suppression) {
            if (!$suppression instanceof AuditSuppression || isset($byId[$suppression->id])) {
                throw new InvalidArgumentException('Audit suppressions must be typed and unique.');
            }
            $byId[$suppression->id] = $suppression;
        }
        ksort($byId, SORT_STRING);
        $findings = [];
        $applied = [];
        $diagnostics = $result->diagnostics;
        foreach ($result->findings as $finding) {
            $baseFinding = $finding->suppressedBy === null
                ? $finding
                : new AuditFinding($finding->id, $finding->ruleId, $finding->severity, $finding->message, $finding->selector);
            $selected = null;
            foreach ($byId as $suppression) {
                if (!$suppression->matches($result->target, $baseFinding)) {
                    continue;
                }
                if ($suppression->expired($now)) {
                    $diagnostics[] = new Diagnostic(
                        'audit.suppression_expired',
                        DiagnosticSeverity::WARNING,
                        'audit.suppression',
                        'An audit suppression has expired.',
                        sprintf('Suppression %s no longer applies to rule %s.', $suppression->id, $finding->ruleId),
                        remediation: 'Remove the suppression or add a newly justified bounded expiry.',
                    );
                    continue;
                }
                $selected = $suppression;
                break;
            }
            if ($selected instanceof AuditSuppression) {
                $findings[] = $baseFinding->suppress($selected->id);
                $applied[$selected->id] = $selected;
            } else {
                $findings[] = $baseFinding;
            }
        }
        $unsuppressed = array_filter($findings, static fn (AuditFinding $finding): bool => $finding->suppressedBy === null);
        $status = $result->status;
        if ($status !== 'unavailable' && $result->findings !== []) {
            $status = $unsuppressed === [] ? 'passed' : 'failed';
        }

        return new NormalizedAuditResult(
            $result->adapterId,
            $result->kind,
            $result->source,
            $status,
            $result->target,
            $findings,
            $result->artifacts,
            array_values($applied),
            $diagnostics,
        );
    }
}
