<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

/** @internal */
interface ParserAnalysisEngineInterface
{
    public function isAvailable(): bool;

    public function cacheIdentity(): string;

    /** @param array<string, string|null> $componentAliases */
    public function analyzeSource(
        string $source,
        string $relativeSource,
        array $componentAliases,
        string $cacheKey,
    ): ComponentContractAnalysis;
}
