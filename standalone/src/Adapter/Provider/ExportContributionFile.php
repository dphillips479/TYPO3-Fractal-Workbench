<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;

final readonly class ExportContributionFile
{
    public function __construct(public string $relativePath, public string $contents)
    {
        $segments = explode('/', $relativePath);
        if ($relativePath === '' || str_contains($relativePath, "\0") || str_contains($relativePath, '\\')
            || str_starts_with($relativePath, '/') || preg_match('/^[A-Za-z]:/', $relativePath) === 1
            || in_array('..', $segments, true) || in_array('.', $segments, true)
        ) {
            throw new InvalidArgumentException('Export contribution files require normalized confined relative paths.');
        }
    }
}
