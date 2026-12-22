<?php

declare(strict_types=1);

namespace Typo3Fractal\Validation;

final class JsonPointer
{
    public static function append(string $pointer, string|int $segment): string
    {
        $encoded = str_replace(['~', '/'], ['~0', '~1'], (string) $segment);

        return $pointer . '/' . $encoded;
    }

    private function __construct() {}
}
