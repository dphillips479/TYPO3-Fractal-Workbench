<?php

declare(strict_types=1);

namespace Typo3Fractal\Diagnostic;

use InvalidArgumentException;
use JsonSerializable;

final readonly class Diagnostic implements JsonSerializable
{
    public const SCHEMA_VERSION = 1;

    public string $message;
    public ?string $detail;
    public ?string $remediation;
    public string $phase;
    public ?string $supportState;

    public function __construct(
        public string $code,
        public string $severity,
        public string $scope,
        string $message,
        ?string $detail = null,
        public ?DiagnosticLocation $location = null,
        ?string $remediation = null,
        public ?string $backendId = null,
        public ?string $adapterId = null,
        ?string $phase = null,
        ?string $supportState = null,
    ) {
        $this->assertStableId($code, 'code');
        $this->assertStableId($scope, 'scope');
        if (!in_array($severity, DiagnosticSeverity::all(), true)) {
            throw new InvalidArgumentException(sprintf('Unsupported diagnostic severity "%s".', $severity));
        }
        if ($backendId !== null) {
            $this->assertStableId($backendId, 'backend ID');
        }
        if ($adapterId !== null) {
            $this->assertStableId($adapterId, 'adapter ID');
        }

        $this->message = PublicDiagnosticText::required($message, 'message');
        $this->detail = PublicDiagnosticText::optional($detail);
        $this->remediation = PublicDiagnosticText::optional($remediation);
        $this->phase = $phase ?? DiagnosticPhase::infer($code, $scope);
        DiagnosticPhase::assert($this->phase);
        if ($supportState !== null) {
            ComponentSupportState::assert($supportState);
        }
        $this->supportState = $supportState;
    }

    public function isError(): bool
    {
        return $this->severity === DiagnosticSeverity::ERROR;
    }

    /**
     * @return array{
     *   schemaVersion: int,
     *   code: string,
     *   severity: string,
     *   scope: string,
     *   phase: string,
     *   supportState: ?string,
     *   message: string,
     *   detail: ?string,
     *   location: ?array{source: ?string, line: ?int, column: ?int, jsonPointer: ?string},
     *   remediation: ?string,
     *   backendId: ?string,
     *   adapterId: ?string
     * }
     */
    public function toArray(): array
    {
        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'code' => $this->code,
            'severity' => $this->severity,
            'scope' => $this->scope,
            'phase' => $this->phase,
            'supportState' => $this->supportState,
            'message' => $this->message,
            'detail' => $this->detail,
            'location' => $this->location?->toArray(),
            'remediation' => $this->remediation,
            'backendId' => $this->backendId,
            'adapterId' => $this->adapterId,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private function assertStableId(string $value, string $field): void
    {
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('Diagnostic %s must be a stable lowercase ID.', $field));
        }
    }
}
