<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Editorial;

use InvalidArgumentException;
use JsonSerializable;

final readonly class EditorialGuidance implements JsonSerializable
{
    /** @param list<string> $recommended @param list<string> $problematic */
    public function __construct(
        public string $purpose,
        public array $recommended = [],
        public array $problematic = [],
        public ?string $contentLength = null,
        public ?string $images = null,
        public ?string $accessibility = null,
        public ?string $contentElementLabel = null,
        public bool $approvedPreviewData = false,
    ) {
        foreach ([$purpose, ...$recommended, ...$problematic, $contentLength, $images, $accessibility, $contentElementLabel] as $text) {
            if ($text === null) {
                continue;
            }
            if (trim($text) === '' || strlen($text) > 1200
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text) === 1
            ) {
                throw new InvalidArgumentException('Editorial guidance must contain bounded public text.');
            }
        }
    }

    public static function fallback(): self
    {
        return new self('No optional editorial guidance has been supplied for this component.');
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
