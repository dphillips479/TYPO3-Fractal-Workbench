<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

use JsonSerializable;

final readonly class RefreshPlan implements JsonSerializable
{
    /**
     * @param list<WatchEvent> $events
     * @param list<string> $affectedComponents
     * @param list<string> $preservedDrafts
     * @param list<string> $conflictedDrafts
     * @param list<string> $changedAssets
     */
    public function __construct(
        public array $events,
        public array $affectedComponents,
        public array $preservedDrafts,
        public array $conflictedDrafts,
        public array $changedAssets,
        public bool $rediscover,
        public bool $reloadConfiguration,
        public ?BuildStatus $buildStatus = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return array_filter([
            'schemaVersion' => 1,
            'events' => $this->events,
            'affectedComponents' => $this->affectedComponents,
            'preservedDrafts' => $this->preservedDrafts,
            'conflictedDrafts' => $this->conflictedDrafts,
            'changedAssets' => $this->changedAssets,
            'rediscover' => $this->rediscover,
            'reloadConfiguration' => $this->reloadConfiguration,
            'buildStatus' => $this->buildStatus,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
