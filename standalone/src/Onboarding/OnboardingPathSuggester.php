<?php

declare(strict_types=1);

namespace Typo3Fractal\Onboarding;

use Typo3Fractal\Component\LibraryRootInspectionPolicy;
use Typo3Fractal\Component\LibraryRootInspector;

/** Suggests confined paths for interactive initialization; it never selects. */
final readonly class OnboardingPathSuggester
{
    public function __construct(private LibraryRootInspector $inspector = new LibraryRootInspector()) {}

    /** @return array{suggestedPaths: list<string>, selectedPath: null} */
    public function suggest(string $projectRoot, ?LibraryRootInspectionPolicy $policy = null): array
    {
        $report = $this->inspector->inspect($projectRoot, $policy ?? new LibraryRootInspectionPolicy());

        return ['suggestedPaths' => $report->likelyComponentRoots, 'selectedPath' => null];
    }
}
