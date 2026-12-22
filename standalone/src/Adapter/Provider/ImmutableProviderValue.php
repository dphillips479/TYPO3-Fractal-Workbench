<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;

/** @internal */
final class ImmutableProviderValue
{
    public static function copy(mixed $value): mixed
    {
        if (is_array($value)) {
            $copy = [];
            foreach ($value as $key => $item) {
                if (!is_int($key) && !is_string($key)) {
                    throw new InvalidArgumentException('Provider data keys must be strings or integers.');
                }
                $copy[$key] = self::copy($item);
            }

            return $copy;
        }
        if ($value === null || is_string($value) || is_int($value) || is_bool($value)) {
            return $value;
        }
        if (is_float($value) && is_finite($value)) {
            return $value;
        }

        throw new InvalidArgumentException('Provider data must contain only immutable JSON scalar and array values.');
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public static function copyMap(array $values): array
    {
        $copy = [];
        foreach ($values as $name => $value) {
            if (!is_string($name)) {
                throw new InvalidArgumentException('Provider data maps require string keys.');
            }
            $copy[$name] = self::copy($value);
        }
        ksort($copy, SORT_STRING);

        return $copy;
    }

    private function __construct() {}
}
