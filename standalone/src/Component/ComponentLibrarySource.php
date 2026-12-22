<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use InvalidArgumentException;
use JsonSerializable;

/** Immutable provenance for a library descriptor. */
final readonly class ComponentLibrarySource implements JsonSerializable
{
    public const EXPLICIT_CONFIGURATION = 'explicit.configuration';
    public const COMPOSER_METADATA = 'composer.metadata';
    public const SELECTED_ADAPTER = 'selected.adapter';
    public const TYPO3_COMPILED_CONFIGURATION = 'typo3.compiled-configuration';

    public function __construct(
        public string $type = self::EXPLICIT_CONFIGURATION,
        public string $provider = 'project',
        public ?string $reference = null,
    ) {
        foreach (['type' => $type, 'provider' => $provider] as $field => $value) {
            if (preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D', $value) !== 1) {
                throw new InvalidArgumentException(sprintf('Library source %s must be a stable public ID.', $field));
            }
        }
        if ($reference !== null && ($reference === '' || strlen($reference) > 512 || preg_match('/[\x00-\x1f\x7f]/', $reference) === 1)) {
            throw new InvalidArgumentException('Library source references must be bounded public text.');
        }
    }

    /** @return array{type: string, provider: string, reference: string|null} */
    public function toArray(): array
    {
        return ['type' => $this->type, 'provider' => $this->provider, 'reference' => $this->reference];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
