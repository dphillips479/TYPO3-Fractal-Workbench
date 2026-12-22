<?php

declare(strict_types=1);

namespace Typo3Fractal\Export;

use InvalidArgumentException;

final readonly class HttpExportArtifact
{
    public function __construct(
        public string $id,
        public string $targetDirectory,
    ) {
        if (preg_match('/^export-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}$/D', $id) !== 1) {
            throw new InvalidArgumentException('HTTP export artifact IDs must use the stable generated format.');
        }
        if ($targetDirectory === '' || str_contains($targetDirectory, "\0")) {
            throw new InvalidArgumentException('HTTP export artifact targets must not be empty.');
        }
    }
}
