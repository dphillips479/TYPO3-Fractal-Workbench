<?php

declare(strict_types=1);

namespace Typo3Fractal\Review;

use JsonSerializable;

final readonly class ReviewBuildResult implements JsonSerializable
{
    /** @param list<string> $files */
    public function __construct(
        public string $targetDirectory,
        public array $files,
        public string $bundleDigest,
    ) {
        if (preg_match('/^sha256:[a-f0-9]{64}$/D', $bundleDigest) !== 1) {
            throw new ReviewException('review.bundle_invalid', 'Review bundle digests must use SHA-256.');
        }
    }

    /** @return array{schemaVersion: int, files: list<string>, bundleDigest: string} */
    public function jsonSerialize(): array
    {
        return ['schemaVersion' => 1, 'files' => $this->files, 'bundleDigest' => $this->bundleDigest];
    }
}
