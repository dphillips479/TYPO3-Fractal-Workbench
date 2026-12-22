<?php

declare(strict_types=1);

namespace Typo3Fractal\Export;

use InvalidArgumentException;

final readonly class HttpExportRetention
{
    public function __construct(
        public int $maxArtifacts = 32,
        public int $maxAgeSeconds = 86400,
    ) {
        if ($maxArtifacts < 1 || $maxArtifacts > 1000) {
            throw new InvalidArgumentException('HTTP export retention must keep between 1 and 1000 artifacts.');
        }
        if ($maxAgeSeconds < 1 || $maxAgeSeconds > 31536000) {
            throw new InvalidArgumentException('HTTP export retention age must be between 1 second and 1 year.');
        }
    }
}
