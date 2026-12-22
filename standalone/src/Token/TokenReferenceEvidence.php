<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class TokenReferenceEvidence implements JsonSerializable
{
    public string $summary;

    public function __construct(
        public string $component,
        public string $tokenId,
        public string $kind,
        string $summary,
    ) {
        if (preg_match('/^[a-z][a-z0-9_-]*:[a-z][A-Za-z0-9]*(?:\.[a-z][A-Za-z0-9]*)*(?:--[a-z][A-Za-z0-9]*)?$/D', $component) !== 1) {
            throw new InvalidArgumentException('Token evidence requires an alias-qualified component ID.');
        }
        TokenDefinition::assertTokenId($tokenId);
        if (!in_array($kind, ['css-custom-property', 'dtcg-alias'], true)) {
            throw new InvalidArgumentException('Token evidence kind is invalid.');
        }
        $this->summary = PublicDiagnosticText::required($summary, 'token evidence summary');
    }

    /** @return array{component: string, tokenId: string, kind: string, confidence: 'static', exhaustive: false, summary: string} */
    public function toArray(): array
    {
        return [
            'component' => $this->component,
            'tokenId' => $this->tokenId,
            'kind' => $this->kind,
            'confidence' => 'static',
            'exhaustive' => false,
            'summary' => $this->summary,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
