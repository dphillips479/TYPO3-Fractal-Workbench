<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

interface ComponentContractAnalyzerInterface
{
    /**
     * @param array<string, string|null> $componentAliases alias => optional descriptive namespace
     */
    public function analyzeFile(
        string $templatePath,
        string $relativeSource,
        array $componentAliases = ['fr' => null],
    ): ComponentContractAnalysis;

    public function invalidate(string $templatePath): void;

    public function clearCache(): void;
}
