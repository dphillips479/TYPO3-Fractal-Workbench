<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final readonly class UsageInventoryAdapterResult implements JsonSerializable
{
    public string $label;

    public function __construct(
        public string $id,
        string $label,
        public string $status,
        public int $evidenceCount,
    ) {
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $id) !== 1
            || !in_array($status, ['available', 'failed'], true)
            || $evidenceCount < 0
            || $evidenceCount > 10000
        ) {
            throw new InvalidArgumentException('Usage adapter result identity, status, or evidence count is invalid.');
        }
        $this->label = PublicDiagnosticText::required($label, 'usage adapter label');
    }

    /** @return array{id: string, label: string, status: string, evidenceCount: int, exhaustive: false} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'status' => $this->status,
            'evidenceCount' => $this->evidenceCount,
            'exhaustive' => false,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
