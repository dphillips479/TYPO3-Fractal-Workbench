<?php

declare(strict_types=1);

namespace Typo3Fractal\Asset;

use InvalidArgumentException;

/** Exact trusted package identities for manifests that retain Composer install prefixes. */
final readonly class AssetEntryPrefixes
{
    /** @param array<string,string> $prefixes EXT:key/ => lexical manifest source prefix */
    public function __construct(public array $prefixes = [])
    {
        if (count($prefixes) > 128) throw new InvalidArgumentException('Asset entry prefixes exceed the package limit.');
        foreach ($prefixes as $extension => $source) {
            if (!is_string($extension) || preg_match('~^EXT:[a-z0-9_-]+/$~D', $extension) !== 1
                || !is_string($source) || strlen($source) > 512 || preg_match('~^(?:[A-Za-z0-9_-][A-Za-z0-9._-]*/)+$~D', $source) !== 1
                || str_contains($source, '..')) {
                throw new InvalidArgumentException('Asset entry prefixes must map EXT:key/ to exact relative manifest directory prefixes without traversal.');
            }
        }
    }

    /** @param array<string,list<string>> $bindings @return array<string,list<string>> */
    public function bind(array $bindings): array
    {
        $result = $bindings;
        foreach ($this->prefixes as $extension => $sourcePrefix) {
            foreach ($bindings as $source => $entries) {
                if (!str_starts_with((string)$source, $sourcePrefix)) continue;
                $alias = $extension . substr((string)$source, strlen($sourcePrefix));
                $result[$alias] = array_values(array_unique([...($result[$alias] ?? []), ...$entries]));
            }
        }
        return $result;
    }
}
