<?php

declare(strict_types=1);

namespace Typo3Fractal\Onboarding;

use JsonSerializable;

final readonly class OnboardingWriteResult implements JsonSerializable
{
    /** @param non-empty-list<array{path: string, sha256: string}> $files */
    public function __construct(
        public string $proposalDigest,
        public array $files,
    ) {}

    /** @return array{schemaVersion: int, proposalDigest: string, written: true, files: non-empty-list<array{path: string, sha256: string}>} */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'proposalDigest' => $this->proposalDigest,
            'written' => true,
            'files' => $this->files,
        ];
    }

    /** @return array{schemaVersion: int, proposalDigest: string, written: true, files: non-empty-list<array{path: string, sha256: string}>} */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
