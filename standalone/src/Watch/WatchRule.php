<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

use JsonSerializable;

final readonly class WatchRule implements JsonSerializable
{
    /** @param list<string> $suffixes */
    public function __construct(
        public string $root,
        public string $kind,
        public array $suffixes = [],
    ) {
        if (!WatchKind::valid($kind)) {
            throw new WatchException('watch.kind_invalid', 'A watch rule uses an unsupported kind.');
        }
        self::assertRelative($root);
        if ($suffixes === [] && $kind !== WatchKind::ASSET) {
            throw new WatchException('watch.suffixes_required', 'Non-asset watch rules require explicit suffixes.');
        }
        foreach ($suffixes as $suffix) {
            if (!is_string($suffix) || $suffix === '' || str_contains($suffix, '/') || strlen($suffix) > 64) {
                throw new WatchException('watch.suffix_invalid', 'A watch rule suffix is invalid.');
            }
        }
    }

    public function accepts(string $relativePath): bool
    {
        if ($relativePath !== $this->root && !str_starts_with($relativePath, $this->root . '/')) {
            return false;
        }
        if ($this->suffixes === []) {
            return true;
        }
        foreach ($this->suffixes as $suffix) {
            if (str_ends_with($relativePath, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{root: string, kind: string, suffixes: list<string>} */
    public function jsonSerialize(): array
    {
        return ['root' => $this->root, 'kind' => $this->kind, 'suffixes' => $this->suffixes];
    }

    public static function assertRelative(string $path): void
    {
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, '\\')
            || preg_match('#(?:^|/)\.\.(?:/|$)#D', $path) === 1
            || preg_match('/[\x00-\x1F\x7F]/', $path) === 1
            || strlen($path) > 4096
        ) {
            throw new WatchException('watch.path_invalid', 'Watch paths must be normalized project-relative paths.');
        }
    }
}
