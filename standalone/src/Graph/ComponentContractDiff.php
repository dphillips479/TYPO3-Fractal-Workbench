<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ComponentContractDiff implements JsonSerializable
{
    /** @var list<ComponentContractChange> */
    private array $changes;

    /** @param list<ComponentContractChange> $changes */
    public function __construct(public string $from, public string $to, array $changes)
    {
        foreach ($changes as $change) {
            if (!$change instanceof ComponentContractChange) {
                throw new InvalidArgumentException('Component contract diffs accept only typed changes.');
            }
        }
        usort($changes, static fn (ComponentContractChange $left, ComponentContractChange $right): int => strcmp(
            implode('|', [$left->component, $left->path, $left->kind]),
            implode('|', [$right->component, $right->path, $right->kind]),
        ));
        $this->changes = array_values($changes);
    }

    /** @return list<ComponentContractChange> */
    public function changes(): array
    {
        return $this->changes;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $summary = ['breaking' => 0, 'non-breaking' => 0, 'advisory' => 0];
        foreach ($this->changes as $change) {
            ++$summary[$change->severity];
        }

        return [
            'schemaVersion' => 1,
            'from' => $this->from,
            'to' => $this->to,
            'summary' => $summary,
            'changes' => array_map(static fn (ComponentContractChange $item): array => $item->toArray(), $this->changes),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
