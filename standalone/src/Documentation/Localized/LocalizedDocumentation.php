<?php

declare(strict_types=1);

namespace Typo3Fractal\Documentation\Localized;

use JsonSerializable;
use Typo3Fractal\Diagnostic\Diagnostic;

final readonly class LocalizedDocumentation implements JsonSerializable
{
    /** @param list<string> $availableLocales @param list<Diagnostic> $diagnostics */
    public function __construct(
        public string $requestedLocale,
        public string $effectiveLocale,
        public array $availableLocales,
        public ?string $content,
        public ?string $relativePath,
        public bool $fallbackUsed,
        public array $diagnostics = [],
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'requested' => $this->requestedLocale,
            'effective' => $this->effectiveLocale,
            'available' => $this->availableLocales,
            'fallbackUsed' => $this->fallbackUsed,
            'diagnostics' => array_map(static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(), $this->diagnostics),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
