<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

use TYPO3Fluid\Fluid\Core\ViewHelper\ViewHelperResolver;

/** @internal */
final class AnalyzerViewHelperResolver extends ViewHelperResolver
{
    public int $resolutionCalls = 0;

    public function resolveViewHelperClassName(string $namespaceIdentifier, string $methodIdentifier): string
    {
        ++$this->resolutionCalls;

        return AnalyzerViewHelper::class;
    }
}
