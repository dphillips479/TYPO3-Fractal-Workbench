<?php

declare(strict_types=1);

namespace Typo3Fractal\Accessibility;

use InvalidArgumentException;
use JsonSerializable;

final readonly class AccessibilityWorkspace implements JsonSerializable
{
    /** @param list<AccessibilityEvidence> $evidence */
    public function __construct(public array $evidence)
    {
        foreach ($evidence as $item) {
            if (!$item instanceof AccessibilityEvidence) {
                throw new InvalidArgumentException('Accessibility workspaces require typed evidence.');
            }
        }
    }

    /** @return list<AccessibilityEvidence> */
    public function filtered(string $filter = 'all'): array
    {
        if (!in_array($filter, ['all', 'failed', 'unreviewed', 'automated-only', 'manually-confirmed'], true)) {
            throw new InvalidArgumentException('Accessibility evidence filter is invalid.');
        }

        return array_values(array_filter($this->evidence, static fn (AccessibilityEvidence $item): bool => match ($filter) {
            'failed' => $item->status === 'failed',
            'unreviewed' => $item->status === 'unreviewed',
            'automated-only' => $item->qualifier === 'automated-only',
            'manually-confirmed' => $item->qualifier === 'manually-confirmed',
            default => true,
        }));
    }

    /** @return array{schemaVersion: int, limitation: string, categories: list<string>, evidence: list<array<string, string>>} */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'limitation' => 'Automated checks identify evidence, not complete accessibility or certification.',
            'categories' => AccessibilityEvidence::CATEGORIES,
            'evidence' => array_map(static fn (AccessibilityEvidence $item): array => $item->toArray(), $this->evidence),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
