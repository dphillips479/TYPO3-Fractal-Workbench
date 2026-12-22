<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

final class ProviderKind
{
    public const LIBRARY = 'library';
    public const ASSET = 'asset';
    public const CONTEXT = 'context';
    public const VALUE = 'value';
    public const CONTROL = 'control';
    public const AUDIT = 'audit';
    public const EXPORT = 'export';

    /** @return non-empty-list<string> */
    public static function all(): array
    {
        return [
            self::LIBRARY,
            self::ASSET,
            self::CONTEXT,
            self::VALUE,
            self::CONTROL,
            self::AUDIT,
            self::EXPORT,
        ];
    }

    private function __construct() {}
}
