<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

use JsonSerializable;

final readonly class WatchFile implements JsonSerializable
{
    public function __construct(
        public string $path,
        public string $kind,
        public string $digest,
        public int $size,
    ) {
        WatchRule::assertRelative($path);
        if (!WatchKind::valid($kind) || preg_match('/^sha256:[a-f0-9]{64}$/D', $digest) !== 1 || $size < 0) {
            throw new WatchException('watch.file_invalid', 'A watched file descriptor is invalid.');
        }
    }

    /** @return array{path: string, kind: string, digest: string, size: int} */
    public function jsonSerialize(): array
    {
        return ['path' => $this->path, 'kind' => $this->kind, 'digest' => $this->digest, 'size' => $this->size];
    }
}
