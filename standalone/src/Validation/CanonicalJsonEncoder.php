<?php

declare(strict_types=1);

namespace Typo3Fractal\Validation;

use JsonException;

final class CanonicalJsonEncoder
{
    /**
     * @throws JsonException
     */
    public static function encode(mixed $value): string
    {
        $json = json_encode(
            $value,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        $json = preg_replace_callback(
            '/^( +)/m',
            static fn (array $matches): string => str_repeat(' ', intdiv(strlen($matches[1]), 2)),
            $json,
        );

        return $json . "\n";
    }

    private function __construct() {}
}
