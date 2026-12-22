<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

/** Stateful, caller-scheduled watcher. It reads files only and never starts a process or network request. */
final class WatchSession
{
    /** @param list<WatchRule> $rules */
    public function __construct(
        private readonly array $rules,
        private WatchSnapshot $snapshot,
        private readonly WatchCoordinator $coordinator,
        private readonly SelfWriteGuard $selfWrites = new SelfWriteGuard(),
    ) {
        foreach ($rules as $rule) {
            if (!$rule instanceof WatchRule) {
                throw new WatchException('watch.rules_invalid', 'Watch sessions accept only watch rules.');
            }
        }
    }

    /** @param list<UnsavedState> $unsaved */
    public function poll(
        string $projectRoot,
        array $unsaved = [],
        int $now = 0,
        ?BuildStatus $buildStatus = null,
    ): RefreshPlan {
        $next = WatchSnapshot::capture($projectRoot, $this->rules);
        $events = $next->changesSince($this->snapshot);
        $plan = $this->coordinator->plan($events, $unsaved, $this->selfWrites, $now, $buildStatus);
        $this->snapshot = $next;

        return $plan;
    }

    public function recordSelfWrite(string $path, string $digest, int $expiresAt): void
    {
        $this->selfWrites->record($path, $digest, $expiresAt);
    }
}
