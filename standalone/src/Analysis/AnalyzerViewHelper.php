<?php

declare(strict_types=1);

namespace Typo3Fractal\Analysis;

use LogicException;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/** @internal */
final class AnalyzerViewHelper extends AbstractViewHelper
{
    public static int $renderCalls = 0;

    public function validateAdditionalArguments(array $arguments): void {}

    public function render(): never
    {
        ++self::$renderCalls;

        throw new LogicException('Analysis-only ViewHelpers must never render.');
    }
}
