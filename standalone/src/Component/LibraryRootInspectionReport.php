<?php

declare(strict_types=1);

namespace Typo3Fractal\Component;

use JsonSerializable;

final readonly class LibraryRootInspectionReport implements JsonSerializable
{
    /**
     * @param list<string> $reasons
     * @param list<string> $sample
     * @param list<string> $likelyComponentRoots
     */
    public function __construct(
        public string $root,
        public int $observedTemplateFiles,
        public float $componentDensity,
        public array $reasons,
        public array $sample,
        public array $likelyComponentRoots,
        public bool $confirmed,
    ) {}

    public function requiresConfirmation(): bool
    {
        return $this->reasons !== [] && !$this->confirmed;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'root' => $this->root,
            'observedTemplateFiles' => $this->observedTemplateFiles,
            'componentDensity' => $this->componentDensity,
            'suspicious' => $this->reasons !== [],
            'confirmed' => $this->confirmed,
            'reasons' => $this->reasons,
            'sample' => $this->sample,
            'likelyComponentRoots' => $this->likelyComponentRoots,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
