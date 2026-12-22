<?php

declare(strict_types=1);

namespace Typo3Fractal\Review;

use JsonSerializable;

final readonly class ReviewCatalogue implements JsonSerializable
{
    /** @var list<ReviewComponent> */
    private array $components;
    public array $provenance;

    /** @param list<ReviewComponent> $components @param array<string, mixed> $provenance */
    public function __construct(
        public string $title,
        array $components,
        array $provenance = [],
    ) {
        ReviewDataPolicy::label($title, 'title');
        if ($components === [] || count($components) > 10_000) {
            throw new ReviewException('review.catalogue_invalid', 'Review catalogues require one to 10,000 components.');
        }
        $ids = [];
        foreach ($components as $component) {
            if (!$component instanceof ReviewComponent || isset($ids[$component->id])) {
                throw new ReviewException('review.catalogue_invalid', 'Review catalogue components must be typed and uniquely identified.');
            }
            $ids[$component->id] = true;
        }
        usort($components, static fn (ReviewComponent $a, ReviewComponent $b): int => strcmp($a->id, $b->id));
        $this->components = array_values($components);
        $this->provenance = ReviewDataPolicy::object($provenance, 'provenance');
    }

    /** @return list<ReviewComponent> */
    public function components(): array
    {
        return $this->components;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'schemaVersion' => 1,
            'title' => $this->title,
            'componentCount' => count($this->components),
            'components' => array_map(static fn (ReviewComponent $component): array => $component->jsonSerialize(), $this->components),
            'provenance' => $this->provenance,
        ];
    }
}
