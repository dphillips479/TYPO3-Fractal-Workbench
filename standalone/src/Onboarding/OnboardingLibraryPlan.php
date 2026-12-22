<?php

declare(strict_types=1);

namespace Typo3Fractal\Onboarding;

use InvalidArgumentException;
use JsonSerializable;

final readonly class OnboardingLibraryPlan implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $alias,
        public string $label,
        public ?string $version,
        public int $componentCount,
        public int $namespaceCount,
        public OnboardingProposal $proposal,
        public OnboardingVerification $verification,
        public array $suggestedPaths = [],
        public ?string $selectedPath = null,
    ) {
        if ($proposal->libraryId !== $id || $proposal->libraryAlias !== $alias) {
            throw new InvalidArgumentException('Onboarding library plans require a matching proposal.');
        }
        foreach ($suggestedPaths as $path) {
            if (!is_string($path) || $path === '' || str_contains($path, "\0")) {
                throw new InvalidArgumentException('Onboarding path suggestions must be bounded non-empty paths.');
            }
        }
        if ($selectedPath !== null) {
            throw new InvalidArgumentException('Discovery suggestions are never selected without a separate confirmation.');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'alias' => $this->alias,
            'label' => $this->label,
            'version' => $this->version,
            'componentCount' => $this->componentCount,
            'namespaceCount' => $this->namespaceCount,
            'proposal' => $this->proposal->toArray(),
            'verification' => $this->verification->toArray(),
            'suggestedPaths' => array_values($this->suggestedPaths),
            'selectedPath' => null,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
