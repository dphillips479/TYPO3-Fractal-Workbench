<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Adapter\Provider\AuditRequest;
use Typo3Fractal\Diagnostic\Diagnostic;
use Typo3Fractal\Diagnostic\DiagnosticSeverity;

final class AuditRunner
{
    /**
     * @param list<AuditAdapterRegistration> $registrations
     * @param list<AuditSuppression> $suppressions
     */
    public function run(
        AdapterContext $context,
        AuditTarget $target,
        string $html,
        array $registrations,
        array $suppressions = [],
        ?AuditExecutionPolicy $policy = null,
        ?DateTimeImmutable $now = null,
    ): AuditReport {
        if ($registrations === [] || count($registrations) > 64) {
            throw new InvalidArgumentException('Audit runs require between 1 and 64 registered adapters.');
        }
        $request = new NormalizedAuditRequest($context, $target, $html);
        $policy ??= new AuditExecutionPolicy();
        $now ??= new DateTimeImmutable('now');
        $ids = [];
        $results = [];
        $causes = [];
        foreach ($registrations as $registration) {
            if (!$registration instanceof AuditAdapterRegistration || isset($ids[$registration->id()])) {
                throw new InvalidArgumentException('Audit registrations must be typed and adapter IDs unique.');
            }
            $ids[$registration->id()] = true;
            if (!$registration->auditDescriptor->requirements->isSatisfiedBy($context->capabilities)) {
                $missing = $registration->auditDescriptor->requirements->missingFrom($context->capabilities);
                $results[] = $this->unavailable(
                    $registration,
                    $target,
                    'audit.capability_missing',
                    'The optional audit adapter is unavailable in this runtime.',
                    'Enable its declared capabilities or disable the optional adapter.',
                    $missing === [] ? null : 'Missing capabilities: ' . implode(', ', $missing) . '.',
                );
                continue;
            }
            if (!$policy->permits($registration, $target)) {
                $results[] = $this->denied($registration, $target, $policy);
                continue;
            }
            try {
                $result = $registration->adapter instanceof NormalizedScenarioAuditAdapterInterface
                    ? $registration->adapter->auditNormalized($request)
                    : $this->legacy($registration, $context, $target, $html);
                $expectedSource = $registration->transport === 'remote' ? 'remote' : 'local';
                if ($result->adapterId !== $registration->id()
                    || $result->kind !== $registration->kind
                    || $result->source !== $expectedSource
                    || $result->target->toArray() !== $target->toArray()
                ) {
                    throw new InvalidArgumentException('The audit adapter returned mismatched normalized identity.');
                }
                $results[] = (new AuditSuppressionEvaluator())->apply($result, $suppressions, $now);
            } catch (Throwable $exception) {
                $results[] = $this->unavailable(
                    $registration,
                    $target,
                    'audit.adapter_failed',
                    'The optional audit adapter failed without affecting the preview.',
                    'Inspect the trusted adapter log and rerun this audit.',
                );
                $causes[$registration->id()] = $exception;
            }
        }

        return new AuditReport($target, $results, $causes);
    }

    private function legacy(
        AuditAdapterRegistration $registration,
        AdapterContext $context,
        AuditTarget $target,
        string $html,
    ): NormalizedAuditResult {
        $legacy = $registration->adapter->audit(new AuditRequest($context, $target->componentId, $html));
        $diagnostics = $legacy->diagnostics;
        if ($legacy->status === 'unavailable' && $diagnostics === []) {
            $diagnostics[] = new Diagnostic(
                'audit.adapter_unavailable',
                DiagnosticSeverity::WARNING,
                'audit.adapter',
                'The optional audit adapter is unavailable.',
                remediation: 'Enable its declared capabilities or disable the optional adapter.',
                adapterId: $registration->id(),
            );
        }
        return new NormalizedAuditResult(
            $registration->id(),
            $registration->kind,
            $registration->transport === 'remote' ? 'remote' : 'local',
            $legacy->status,
            $target,
            diagnostics: $diagnostics,
        );
    }

    private function denied(
        AuditAdapterRegistration $registration,
        AuditTarget $target,
        AuditExecutionPolicy $policy,
    ): NormalizedAuditResult {
        if (!$policy->remoteEnabled) {
            return $this->unavailable(
                $registration,
                $target,
                'audit.remote_disabled',
                'Remote auditing is disabled by default.',
                'Use a local adapter or explicitly enable an allowlisted remote origin.',
            );
        }
        if (!in_array($registration->remoteOrigin, $policy->allowedRemoteOrigins, true)) {
            return $this->unavailable(
                $registration,
                $target,
                'audit.remote_origin_denied',
                'The remote audit origin is not allowlisted.',
                'Add the exact trusted HTTPS origin or use a local adapter.',
            );
        }
        return $this->unavailable(
            $registration,
            $target,
            'audit.private_remote_denied',
            'Private preview transmission is disabled by default.',
            'Keep the audit local or explicitly enable private remote auditing for the trusted origin.',
        );
    }

    private function unavailable(
        AuditAdapterRegistration $registration,
        AuditTarget $target,
        string $code,
        string $message,
        string $remediation,
        ?string $detail = null,
    ): NormalizedAuditResult {
        return new NormalizedAuditResult(
            $registration->id(),
            $registration->kind,
            $registration->transport === 'remote' ? 'remote' : 'local',
            'unavailable',
            $target,
            diagnostics: [new Diagnostic(
                $code,
                DiagnosticSeverity::WARNING,
                'audit.adapter',
                $message,
                $detail,
                remediation: $remediation,
                adapterId: $registration->id(),
            )],
        );
    }
}
