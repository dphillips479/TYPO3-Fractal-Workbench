<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

final class TokenPreview
{
    /** @return array{kind: string, cssValue: ?string} */
    public static function for(?string $type, mixed $value): array
    {
        if (is_object($value)) {
            $properties = get_object_vars($value);
            if ($type === 'color' && isset($properties['hex']) && is_string($properties['hex']) && preg_match('/^#[0-9A-Fa-f]{6,8}$/D', $properties['hex']) === 1) {
                return ['kind' => 'color', 'cssValue' => $properties['hex']];
            }
            if (in_array($type, ['dimension', 'duration'], true)
                && (is_int($properties['value'] ?? null) || is_float($properties['value'] ?? null))
                && is_string($properties['unit'] ?? null)
            ) {
                return ['kind' => $type, 'cssValue' => $properties['value'] . $properties['unit']];
            }
        }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return ['kind' => 'value', 'cssValue' => null];
        }
        $string = trim((string)$value);
        if ($type === 'color' && preg_match('/^(?:#[0-9A-Fa-f]{3,8}|(?:rgb|rgba|hsl|hsla|oklch|oklab)\([^;{}]+\)|[A-Za-z]+)$/D', $string) === 1) {
            return ['kind' => 'color', 'cssValue' => $string];
        }
        if (in_array($type, ['dimension', 'duration'], true) && preg_match('/^-?(?:\d+|\d*\.\d+)(?:px|rem|em|%|s|ms|vh|vw|ch|ex)?$/D', $string) === 1) {
            return ['kind' => $type, 'cssValue' => $string];
        }

        return ['kind' => 'value', 'cssValue' => null];
    }

    private function __construct() {}
}
