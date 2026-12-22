<?php

declare(strict_types=1);

namespace Typo3Fractal\Watch;

final class WatchKind
{
    public const TEMPLATE = 'template';
    public const METADATA = 'metadata';
    public const CONFIGURATION = 'configuration';
    public const ASSET = 'asset';

    public static function valid(string $kind): bool
    {
        return in_array($kind, [self::TEMPLATE, self::METADATA, self::CONFIGURATION, self::ASSET], true);
    }
}
