<?php

declare(strict_types=1);

namespace Typo3Fractal\Diagnostic;

use InvalidArgumentException;

final class ComponentSupportState
{
    public const CANNOT_BE_ANALYZED = 'cannot_be_analyzed';
    public const NOT_RENDERABLE_STANDALONE = 'discoverable_not_renderable_standalone';
    public const NOT_RENDERABLE_NATIVE = 'not_renderable_native_typo3';
    public const DEGRADED = 'renderable_degraded_evidence';
    public const FULLY_SUPPORTED = 'fully_supported_selected_renderer';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::CANNOT_BE_ANALYZED,
            self::NOT_RENDERABLE_STANDALONE,
            self::NOT_RENDERABLE_NATIVE,
            self::DEGRADED,
            self::FULLY_SUPPORTED,
        ];
    }

    public static function assert(string $state): void
    {
        if (!in_array($state, self::all(), true)) {
            throw new InvalidArgumentException('Component support states must use the shared taxonomy.');
        }
    }

    public static function isRenderableWith(string $state, string $backendId): bool
    {
        self::assert($state);
        if ($state === self::CANNOT_BE_ANALYZED) {
            return false;
        }
        if ($state === self::NOT_RENDERABLE_STANDALONE && $backendId === 'standalone') {
            return false;
        }
        if ($state === self::NOT_RENDERABLE_NATIVE && $backendId === 'typo3.native') {
            return false;
        }

        return true;
    }

    private function __construct() {}
}
