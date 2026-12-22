<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

final readonly class WatchCoordinator
{
    public function __construct(private WatchDependencyIndex $index)
    {
    }

    /**
     * @param list<WatchEvent> $events
     * @param list<UnsavedState> $unsaved
     */
    public function plan(
        array $events,
        array $unsaved = [],
        ?SelfWriteGuard $guard = null,
        int $now = 0,
        ?BuildStatus $buildStatus = null,
    ): RefreshPlan {
        $accepted = [];
        $affected = [];
        $assets = [];
        $rediscover = false;
        $reload = false;
        $guard?->purgeExpired($now);
        foreach ($events as $event) {
            if (!$event instanceof WatchEvent) {
                throw new WatchException('watch.events_invalid', 'Watch coordination accepts only watch events.');
            }
            if ($guard?->consumes($event, $now)) {
                continue;
            }
            $accepted[] = $event;
            foreach ([$event->path, ...($event->previousPath !== null ? [$event->previousPath] : [])] as $path) {
                foreach ($this->index->affected($path) as $component) {
                    $affected[$component] = true;
                }
            }
            if (in_array($event->type, [WatchEvent::ADDED, WatchEvent::REMOVED, WatchEvent::RENAMED], true)
                && in_array($event->kind, [WatchKind::TEMPLATE, WatchKind::METADATA], true)
            ) {
                $rediscover = true;
            }
            if ($event->kind === WatchKind::CONFIGURATION) {
                $reload = true;
                $rediscover = true;
            }
            if ($event->kind === WatchKind::ASSET) {
                $assets[$event->path] = true;
            }
        }
        foreach ($buildStatus?->changedAssets ?? [] as $asset) {
            $assets[$asset] = true;
        }
        $preserved = [];
        $conflicted = [];
        foreach ($unsaved as $state) {
            if (!$state instanceof UnsavedState) {
                throw new WatchException('watch.unsaved_states_invalid', 'Watch coordination accepts only unsaved states.');
            }
            $preserved[$state->component] = true;
            if (isset($affected[$state->component])) {
                $conflicted[$state->component] = true;
            }
        }
        $sort = static function (array $values): array {
            $values = array_keys($values);
            sort($values, SORT_STRING);

            return $values;
        };

        return new RefreshPlan(
            $accepted,
            $sort($affected),
            $sort($preserved),
            $sort($conflicted),
            $sort($assets),
            $rediscover,
            $reload,
            $buildStatus,
        );
    }
}
