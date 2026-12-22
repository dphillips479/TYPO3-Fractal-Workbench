<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

final readonly class UnsavedState
{
    public function __construct(
        public string $component,
        public string $baseDigest,
        public string $draftDigest,
    ) {
        if (preg_match('/^[a-z][a-z0-9_-]*:[a-z0-9][a-z0-9_.-]{0,254}$/D', $component) !== 1
            || preg_match('/^sha256:[a-f0-9]{64}$/D', $baseDigest) !== 1
            || preg_match('/^sha256:[a-f0-9]{64}$/D', $draftDigest) !== 1
            || hash_equals($baseDigest, $draftDigest)
        ) {
            throw new WatchException('watch.unsaved_state_invalid', 'Unsaved state requires a qualified component and distinct valid digests.');
        }
    }
}
