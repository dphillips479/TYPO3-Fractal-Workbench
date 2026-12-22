<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Selection;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ReviewSelection implements JsonSerializable
{
    /** @param list<SelectionDimension> $dimensions @param list<AdapterChoice> $adapters */
    public function __construct(
        public array $dimensions,
        public array $adapters = [],
    ) {
        $keys = [];
        foreach ($dimensions as $dimension) {
            if (!$dimension instanceof SelectionDimension || isset($keys[$dimension->key])) {
                throw new InvalidArgumentException('Review selection dimensions must be typed and unique.');
            }
            $keys[$dimension->key] = true;
        }
        foreach ($adapters as $adapter) {
            if (!$adapter instanceof AdapterChoice) {
                throw new InvalidArgumentException('Review selection adapters must be typed.');
            }
        }
    }

    public function hasAdvancedChoices(): bool
    {
        return count(array_filter(
            $this->dimensions,
            static fn (SelectionDimension $dimension): bool => count($dimension->options) > 1,
        )) > 0;
    }

    /** @return array{dimensions: list<array<string, mixed>>, adapters: list<array<string, mixed>>, advanced: bool} */
    public function toArray(): array
    {
        return [
            'dimensions' => array_map(static fn (SelectionDimension $dimension): array => $dimension->toArray(), $this->dimensions),
            'adapters' => array_map(static fn (AdapterChoice $adapter): array => $adapter->toArray(), $this->adapters),
            'advanced' => $this->hasAdvancedChoices(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
