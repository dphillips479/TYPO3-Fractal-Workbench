<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use DateTimeImmutable;
use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;
use Typo3Fractal\Scenario\ScenarioConstraints;

final readonly class AuditSuppression implements JsonSerializable
{
    public string $justification;

    public function __construct(
        public string $id,
        public string $ruleId,
        string $justification,
        public string $expiresOn,
        public ?string $componentId = null,
        public ?string $scenarioId = null,
        public ?string $profileId = null,
    ) {
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $id) !== 1
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,159}$/D', $ruleId) !== 1
            || self::date($expiresOn) === null
            || ($componentId === null && $scenarioId === null && $profileId === null)
        ) {
            throw new InvalidArgumentException('Audit suppressions require stable identity, expiry, and explicit scope.');
        }
        if ($componentId !== null && preg_match('/^[a-z][a-z0-9_-]*:[a-z][A-Za-z0-9]*(?:\.[a-z][A-Za-z0-9]*)*(?:--[a-z][A-Za-z0-9]*)?$/D', $componentId) !== 1) {
            throw new InvalidArgumentException('Audit suppression component scope is invalid.');
        }
        if ($scenarioId !== null && !ScenarioConstraints::isScenarioId($scenarioId)) {
            throw new InvalidArgumentException('Audit suppression scenario scope is invalid.');
        }
        if ($profileId !== null && preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $profileId) !== 1) {
            throw new InvalidArgumentException('Audit suppression profile scope is invalid.');
        }
        $this->justification = PublicDiagnosticText::required($justification, 'audit suppression justification');
    }

    public function applies(AuditTarget $target, AuditFinding $finding, DateTimeImmutable $now): bool
    {
        return $this->matches($target, $finding)
            && $now->format('Y-m-d') <= $this->expiresOn;
    }

    public function matches(AuditTarget $target, AuditFinding $finding): bool
    {
        return $finding->ruleId === $this->ruleId
            && ($this->componentId === null || $this->componentId === $target->componentId)
            && ($this->scenarioId === null || $this->scenarioId === $target->scenarioId)
            && ($this->profileId === null || $this->profileId === $target->profileId);
    }

    public function expired(DateTimeImmutable $now): bool
    {
        return $now->format('Y-m-d') > $this->expiresOn;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'ruleId' => $this->ruleId,
            'justification' => $this->justification,
            'expiresOn' => $this->expiresOn,
            'componentId' => $this->componentId,
            'scenarioId' => $this->scenarioId,
            'profileId' => $this->profileId,
        ];
    }

    public function jsonSerialize(): array { return $this->toArray(); }

    private static function date(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value ? $date : null;
    }
}
