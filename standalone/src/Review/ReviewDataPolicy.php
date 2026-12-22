<?php

declare(strict_types=1);

namespace Typo3Fractal\Review;

use Typo3Fractal\Diagnostic\PublicDiagnosticText;

final class ReviewDataPolicy
{
    /** @return array<string, mixed> */
    public static function object(array $value, string $field, int $depth = 0): array
    {
        if ($depth > 8 || count($value) > 256 || ($value !== [] && array_is_list($value))) {
            throw new ReviewException('review.data_invalid', 'Review structured data must be a bounded object.');
        }
        $result = [];
        foreach ($value as $key => $item) {
            if (!is_string($key) || preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,63}$/D', $key) !== 1) {
                throw new ReviewException('review.data_invalid', 'Review structured data contains an invalid key.');
            }
            $result[$key] = self::value($item, $field, $depth + 1);
        }
        ksort($result, SORT_STRING);

        return $result;
    }

    private static function value(mixed $value, string $field, int $depth): mixed
    {
        if ($value === null || is_bool($value) || is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new ReviewException('review.data_invalid', 'Review structured numbers must be finite.');
            }

            return $value;
        }
        if (is_string($value)) {
            if (strlen($value) > 4096 || preg_match('//u', $value) !== 1
                || PublicDiagnosticText::redact($value) !== trim($value)
            ) {
                throw new ReviewException('review.data_private', 'Review structured data must contain bounded public text only.');
            }

            return $value;
        }
        if (!is_array($value) || $depth > 8 || count($value) > 256) {
            throw new ReviewException('review.data_invalid', 'Review structured data contains an unsupported value.');
        }
        if (array_is_list($value)) {
            return array_map(static fn (mixed $item): mixed => self::value($item, $field, $depth + 1), $value);
        }

        return self::object($value, $field, $depth);
    }

    public static function id(string $value, string $field): string
    {
        if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $value) !== 1 || strlen($value) > 128) {
            throw new ReviewException('review.id_invalid', 'Review identifiers must be bounded stable IDs.');
        }

        return $value;
    }

    public static function componentId(string $value): string
    {
        if (preg_match('/^[a-z][a-z0-9_-]*:[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $value) !== 1 || strlen($value) > 160) {
            throw new ReviewException('review.component_invalid', 'Review components require qualified stable identifiers.');
        }

        return $value;
    }

    public static function label(string $value, string $field): string
    {
        if ($value === '' || strlen($value) > 160 || preg_match('/[\x00-\x1F\x7F]/', $value) === 1
            || PublicDiagnosticText::redact($value) !== trim($value)
        ) {
            throw new ReviewException('review.text_invalid', 'Review labels must be bounded public text.');
        }

        return $value;
    }

    private function __construct() {}
}
