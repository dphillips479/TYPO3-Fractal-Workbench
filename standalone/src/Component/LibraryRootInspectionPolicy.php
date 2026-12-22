<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use InvalidArgumentException;
use JsonSerializable;

final readonly class LibraryRootInspectionPolicy implements JsonSerializable
{
    public function __construct(
        public int $maximumTemplateFiles = 500,
        public int $sampleSize = 12,
        public float $minimumComponentDensity = 0.25,
        public bool $broadRootConfirmed = false,
    ) {
        if ($maximumTemplateFiles < 1 || $maximumTemplateFiles > 100_000) {
            throw new InvalidArgumentException('The discovery template threshold must be between 1 and 100000.');
        }
        if ($sampleSize < 1 || $sampleSize > 50) {
            throw new InvalidArgumentException('The discovery sample size must be between 1 and 50.');
        }
        if ($minimumComponentDensity < 0.0 || $minimumComponentDensity > 1.0) {
            throw new InvalidArgumentException('The minimum component density must be between 0 and 1.');
        }
    }

    /** @return array{maximumTemplateFiles: int, sampleSize: int, minimumComponentDensity: float, broadRootConfirmed: bool} */
    public function toArray(): array
    {
        return [
            'maximumTemplateFiles' => $this->maximumTemplateFiles,
            'sampleSize' => $this->sampleSize,
            'minimumComponentDensity' => $this->minimumComponentDensity,
            'broadRootConfirmed' => $this->broadRootConfirmed,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
