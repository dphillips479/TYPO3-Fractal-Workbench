<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class UsageEvidence implements JsonSerializable
{
    public string $scope;

    public string $summary;

    public function __construct(
        public string $providerId,
        public string $component,
        public string $kind,
        public string $evidenceId,
        string $scope,
        public string $confidence,
        string $summary,
    ) {
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $providerId) !== 1) {
            throw new InvalidArgumentException('Usage evidence provider IDs must be stable lowercase IDs.');
        }
        GraphIdentifier::assertQualified($component);
        if (!in_array($kind, ['template', 'content-block', 'configuration', 'record', 'other'], true)
            || !in_array($confidence, ['declared', 'observed', 'inferred'], true)
            || strlen($evidenceId) > 160
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]*$/D', $evidenceId) !== 1
        ) {
            throw new InvalidArgumentException('Usage evidence kind, confidence, or public evidence ID is invalid.');
        }
        $this->scope = PublicDiagnosticText::required($scope, 'usage evidence scope');
        $this->summary = PublicDiagnosticText::required($summary, 'usage evidence summary');
    }

    /** @return array{providerId: string, component: string, kind: string, evidenceId: string, scope: string, confidence: string, summary: string, exhaustive: false} */
    public function toArray(): array
    {
        return [
            'providerId' => $this->providerId,
            'component' => $this->component,
            'kind' => $this->kind,
            'evidenceId' => $this->evidenceId,
            'scope' => $this->scope,
            'confidence' => $this->confidence,
            'summary' => $this->summary,
            'exhaustive' => false,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
