<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use InvalidArgumentException;

final class GraphIdentifier
{
    public static function assertQualified(string $identifier): void
    {
        if (strlen($identifier) > 180
            || preg_match('/^[a-z][a-z0-9]*:[a-z][A-Za-z0-9]*(?:[._-]+[A-Za-z0-9]+)*$/D', $identifier) !== 1
        ) {
            throw new InvalidArgumentException('Graph component identifiers must be alias-qualified stable IDs.');
        }
    }

    public static function qualify(string $libraryAlias, string $identifier): string
    {
        $qualified = str_contains($identifier, ':') ? $identifier : $libraryAlias . ':' . $identifier;
        self::assertQualified($qualified);

        return $qualified;
    }

    public static function alias(string $qualifiedIdentifier): string
    {
        self::assertQualified($qualifiedIdentifier);

        return explode(':', $qualifiedIdentifier, 2)[0];
    }

    private function __construct() {}
}
