<?php

declare(strict_types=1);

namespace Typo3Fractal\Dashboard;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class DashboardResult implements JsonSerializable
{
    public const NOT_RUN = 'not-run';
    public const SUCCESS = 'success';
    public const WARNING = 'warning';
    public const ERROR = 'error';

    public string $summary;

    public function __construct(
        public string $operation,
        public string $status,
        public string $scope,
        string $summary,
        public ?string $digest = null,
    ) {
        if (!in_array($operation, ['validation', 'export'], true)) {
            throw new InvalidArgumentException('Dashboard result operations must be validation or export.');
        }
        if (!in_array($status, [self::NOT_RUN, self::SUCCESS, self::WARNING, self::ERROR], true)) {
            throw new InvalidArgumentException('Dashboard result status is unsupported.');
        }
        if ($scope !== 'workspace') {
            CapabilitySet::assertId($scope);
        }
        $this->summary = PublicDiagnosticText::required($summary, 'result summary');
        if (strlen($this->summary) > 320) {
            throw new InvalidArgumentException('Dashboard result summaries must not exceed 320 bytes.');
        }
        if ($digest !== null && preg_match('/^[a-f0-9]{64}$/D', $digest) !== 1) {
            throw new InvalidArgumentException('Dashboard result digests must use lowercase SHA-256.');
        }
    }

    public static function notRun(string $operation): self
    {
        return new self($operation, self::NOT_RUN, 'workspace', 'No result has been recorded in this session.');
    }

    /** @return array{operation: string, status: string, scope: string, summary: string, digest: ?string} */
    public function toArray(): array
    {
        return [
            'operation' => $this->operation,
            'status' => $this->status,
            'scope' => $this->scope,
            'summary' => $this->summary,
            'digest' => $this->digest,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
