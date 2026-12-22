<?php

declare(strict_types=1);

namespace Typo3Fractal\Performance;

final readonly class IncrementalResultCache
{
    public function __construct(private string $directory) {}

    /** @return array{value: mixed, cached: bool} */
    public function remember(string $key, callable $compute): array
    {
        if (preg_match('/^sha256:([0-9a-f]{64})$/D', $key, $matches) !== 1) {
            throw new \InvalidArgumentException('Incremental cache keys must be sha256 digests.');
        }
        if (!is_dir($this->directory) && !mkdir($this->directory, 0770, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Could not create the incremental cache directory.');
        }
        $path = rtrim($this->directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $matches[1] . '.json';
        if (is_file($path) && !is_link($path)) {
            return ['value' => json_decode((string)file_get_contents($path), true, 64, JSON_THROW_ON_ERROR), 'cached' => true];
        }
        $value = $compute();
        $encoded = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $temporary = $path . '.tmp-' . bin2hex(random_bytes(6));
        file_put_contents($temporary, $encoded, LOCK_EX);
        if (!rename($temporary, $path)) {
            @unlink($temporary);
            throw new \RuntimeException('Could not atomically promote the incremental cache entry.');
        }

        return ['value' => $value, 'cached' => false];
    }
}
