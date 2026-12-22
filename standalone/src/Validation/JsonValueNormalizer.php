<?php

declare(strict_types=1);

namespace Typo3Fractal\Validation;

use InvalidArgumentException;
use stdClass;

final class JsonValueNormalizer
{
    public static function normalize(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $properties = get_object_vars($value);
            ksort($properties, SORT_STRING);
            $normalized = new stdClass();
            foreach ($properties as $name => $propertyValue) {
                $normalized->{$name} = self::normalize($propertyValue);
            }

            return $normalized;
        }

        if (is_array($value)) {
            if (!array_is_list($value)) {
                $properties = $value;
                ksort($properties, SORT_STRING);
                $normalized = new stdClass();
                foreach ($properties as $name => $propertyValue) {
                    $normalized->{$name} = self::normalize($propertyValue);
                }

                return $normalized;
            }

            $normalized = [];
            foreach ($value as $item) {
                $normalized[] = self::normalize($item);
            }

            return $normalized;
        }

        if ($value === null || is_string($value) || is_int($value) || is_float($value) || is_bool($value)) {
            if (is_float($value) && !is_finite($value)) {
                throw new InvalidArgumentException('JSON numbers must be finite.');
            }

            return $value;
        }

        throw new InvalidArgumentException('Values must be representable as JSON.');
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public static function normalizeObjectMap(array $values): array
    {
        ksort($values, SORT_STRING);
        foreach ($values as $name => $value) {
            $values[$name] = self::normalize($value);
        }

        return $values;
    }

    private function __construct() {}
}
