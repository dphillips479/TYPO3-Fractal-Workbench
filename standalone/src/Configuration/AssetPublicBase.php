<?php

declare(strict_types=1);

namespace Typo3Fractal\Configuration;

use InvalidArgumentException;

/** A canonical root-relative directory prefix, never a network origin. */
final readonly class AssetPublicBase
{
    public function __construct(public string $value = '/')
    {
        if (preg_match('~^/(?:[A-Za-z0-9_-][A-Za-z0-9._-]*/)*$~D', $value) !== 1) {
            throw new InvalidArgumentException('Asset public bases require a canonical root-relative directory path.');
        }
    }
}
