<?php

declare(strict_types=1);

namespace Typo3Fractal\Onboarding;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Dashboard\DashboardSnapshot;
use Typo3Fractal\Preview\ComponentPreviewRenderer;

final readonly class OnboardingWorkspace implements JsonSerializable
{
    public const SCHEMA_VERSION = 1;

    /** @var non-empty-list<OnboardingLibraryPlan> */
    public array $libraries;

    /** @var list<string> */
    public array $availableCapabilities;

    /** @var list<string> */
    public array $unavailableCapabilities;

    /** @param non-empty-list<OnboardingLibraryPlan> $libraries */
    public function __construct(
        public string $rendererId,
        array $libraries,
        array $availableCapabilities,
        array $unavailableCapabilities,
    ) {
        if ($libraries === []) {
            throw new InvalidArgumentException('Onboarding requires at least one detected library.');
        }
        foreach ($libraries as $library) {
            if (!$library instanceof OnboardingLibraryPlan) {
                throw new InvalidArgumentException('Onboarding accepts only typed library plans.');
            }
        }
        foreach ([...$availableCapabilities, ...$unavailableCapabilities] as $capability) {
            if (!is_string($capability) || preg_match('/^[a-z][a-zA-Z0-9]*(?:[._-][a-zA-Z0-9]+)*$/D', $capability) !== 1) {
                throw new InvalidArgumentException('Onboarding capability IDs must be stable public IDs.');
            }
        }
        sort($availableCapabilities, SORT_STRING);
        sort($unavailableCapabilities, SORT_STRING);
        $this->libraries = array_values($libraries);
        $this->availableCapabilities = array_values(array_unique($availableCapabilities));
        $this->unavailableCapabilities = array_values(array_unique($unavailableCapabilities));
    }

    public static function fromRenderer(
        ComponentPreviewRenderer $renderer,
        DashboardSnapshot $dashboard,
        ?OnboardingSampleVerifier $verifier = null,
        array $pathSuggestions = [],
    ): self {
        $verifier ??= new OnboardingSampleVerifier();
        $libraries = [];
        foreach ($dashboard->libraries as $library) {
            $qualified = false;
            foreach ($library->componentIdentifiers() as $identifier) {
                if (str_contains($identifier, ':')) {
                    $qualified = true;
                    break;
                }
            }
            $proposal = OnboardingProposal::minimal(
                $library->id,
                $library->alias,
                $renderer->backendId(),
                $qualified,
            );
            $libraries[] = new OnboardingLibraryPlan(
                id: $library->id,
                alias: $library->alias,
                label: $library->label,
                version: $library->version,
                componentCount: count($library->components),
                namespaceCount: count($library->namespaces),
                proposal: $proposal,
                verification: $verifier->verify($proposal, $renderer),
                suggestedPaths: $pathSuggestions[$library->id] ?? [],
            );
        }
        $available = [];
        $unavailable = [];
        foreach ($renderer->capabilities()->toArray() as $id => $enabled) {
            if ($enabled) {
                $available[] = $id;
            } else {
                $unavailable[] = $id;
            }
        }

        return new self($renderer->backendId(), $libraries, $available, $unavailable);
    }

    public function firstRun(): bool
    {
        foreach ($this->libraries as $library) {
            if ($library->verification->status === 'verified') {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'firstRun' => $this->firstRun(),
            'rendererId' => $this->rendererId,
            'availableCapabilities' => $this->availableCapabilities,
            'unavailableCapabilities' => $this->unavailableCapabilities,
            'libraries' => array_map(
                static fn (OnboardingLibraryPlan $library): array => $library->toArray(),
                $this->libraries,
            ),
            'concepts' => [
                ['id' => 'arguments', 'label' => 'Arguments', 'summary' => 'Typed values supplied to one component render.'],
                ['id' => 'scenarios', 'label' => 'Scenarios', 'summary' => 'Named, repeatable argument and slot examples stored with the project.'],
                ['id' => 'policies', 'label' => 'Policies', 'summary' => 'Optional rules for which text or nested components a slot accepts.'],
                ['id' => 'variants', 'label' => 'Variants', 'summary' => 'Related templates with an explicit --name suffix, not hidden runtime states.'],
            ],
            'checklist' => [
                'Reload discovery and confirm the sample is verified in the selected renderer.',
                'Replace the sample label with project language and add a meaningful scenario.',
                'Add only the slot policies, variants, assets, and namespaces this project needs.',
                'Run typo3-fractal validate before sharing or exporting the library.',
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
