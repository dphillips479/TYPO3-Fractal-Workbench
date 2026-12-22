<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

use JsonSerializable;

final readonly class WatchEvent implements JsonSerializable
{
    public const ADDED = 'added';
    public const CHANGED = 'changed';
    public const REMOVED = 'removed';
    public const RENAMED = 'renamed';

    public function __construct(
        public string $type,
        public string $path,
        public string $kind,
        public ?string $digest = null,
        public ?string $previousPath = null,
    ) {
        if (!in_array($type, [self::ADDED, self::CHANGED, self::REMOVED, self::RENAMED], true)) {
            throw new WatchException('watch.event_invalid', 'A watch event type is invalid.');
        }
        WatchRule::assertRelative($path);
        if (!WatchKind::valid($kind)) {
            throw new WatchException('watch.event_invalid', 'A watch event kind is invalid.');
        }
        if ($digest !== null && preg_match('/^sha256:[a-f0-9]{64}$/D', $digest) !== 1) {
            throw new WatchException('watch.event_invalid', 'A watch event digest is invalid.');
        }
        if ($type === self::RENAMED) {
            if ($previousPath === null) {
                throw new WatchException('watch.event_invalid', 'Rename events require a previous path.');
            }
            WatchRule::assertRelative($previousPath);
        } elseif ($previousPath !== null) {
            throw new WatchException('watch.event_invalid', 'Only rename events accept a previous path.');
        }
    }

    /** @return array<string, string|null> */
    public function jsonSerialize(): array
    {
        return array_filter([
            'type' => $this->type,
            'path' => $this->path,
            'previousPath' => $this->previousPath,
            'kind' => $this->kind,
            'digest' => $this->digest,
        ], static fn (?string $value): bool => $value !== null);
    }
}
