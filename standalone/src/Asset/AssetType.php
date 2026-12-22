<?php

declare(strict_types=1);

namespace Typo3Fractal\Asset;

final class AssetType
{
    public const STYLESHEET = 'stylesheet';
    public const CLASSIC_SCRIPT = 'script';
    public const MODULE_SCRIPT = 'module';
    public const PRELOAD = 'preload';
    public const FONT = 'font';
    public const IMAGE = 'image';
    public const MEDIA = 'media';
    public const INLINE_STYLE = 'inline-style';

    /** @return non-empty-list<string> */
    public static function all(): array
    {
        return [
            self::STYLESHEET,
            self::CLASSIC_SCRIPT,
            self::MODULE_SCRIPT,
            self::PRELOAD,
            self::FONT,
            self::IMAGE,
            self::MEDIA,
            self::INLINE_STYLE,
        ];
    }

    private function __construct() {}
}
