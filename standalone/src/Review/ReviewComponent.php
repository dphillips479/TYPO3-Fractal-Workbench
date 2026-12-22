<?php

declare(strict_types=1);

namespace Typo3Fractal\Review;

use JsonSerializable;

final readonly class ReviewComponent implements JsonSerializable
{
    /** @var list<ReviewPreview> */
    private array $previews;
    public array $contract;
    public array $lifecycle;
    public array $quality;
    public array $provenance;

    /**
     * @param list<ReviewPreview> $previews
     * @param array<string, mixed> $contract
     * @param array<string, mixed> $lifecycle
     * @param array<string, mixed> $quality
     * @param array<string, mixed> $provenance
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $library,
        public string $summary,
        array $previews,
        array $contract = [],
        array $lifecycle = [],
        array $quality = [],
        array $provenance = [],
    ) {
        ReviewDataPolicy::componentId($id);
        ReviewDataPolicy::label($label, 'label');
        ReviewDataPolicy::id($library, 'library');
        ReviewDataPolicy::label($summary, 'summary');
        if ($previews === [] || count($previews) > 256) {
            throw new ReviewException('review.previews_invalid', 'Review components require one to 256 preview entries.');
        }
        $ids = [];
        $dimensions = [];
        foreach ($previews as $preview) {
            if (!$preview instanceof ReviewPreview || isset($ids[$preview->id])) {
                throw new ReviewException('review.previews_invalid', 'Review previews must be typed and uniquely identified.');
            }
            $dimension = implode('|', [$preview->scenario, $preview->theme, $preview->viewport]);
            if (isset($dimensions[$dimension])) {
                throw new ReviewException('review.preview_ambiguous', 'Review preview dimensions must resolve to exactly one artifact.');
            }
            $ids[$preview->id] = true;
            $dimensions[$dimension] = true;
        }
        usort($previews, static fn (ReviewPreview $a, ReviewPreview $b): int => strcmp($a->id, $b->id));
        $this->previews = array_values($previews);
        $this->contract = ReviewDataPolicy::object($contract, 'contract');
        $this->lifecycle = ReviewDataPolicy::object($lifecycle, 'lifecycle');
        $this->quality = ReviewDataPolicy::object($quality, 'quality');
        $this->provenance = ReviewDataPolicy::object($provenance, 'provenance');
    }

    /** @return list<ReviewPreview> */
    public function previews(): array
    {
        return $this->previews;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'library' => $this->library,
            'summary' => $this->summary,
            'previews' => array_map(function (ReviewPreview $preview): array {
                return [...$preview->jsonSerialize(), 'path' => $preview->outputPath($this->id)];
            }, $this->previews),
            'contract' => $this->contract,
            'lifecycle' => $this->lifecycle,
            'quality' => $this->quality,
            'provenance' => $this->provenance,
        ];
    }
}
