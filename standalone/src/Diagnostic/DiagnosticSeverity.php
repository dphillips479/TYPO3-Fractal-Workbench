<?php

declare(strict_types=1);

namespace Typo3Fractal\Diagnostic;

final class DiagnosticSeverity
{
    public const INFO = 'info';
    public const WARNING = 'warning';
    public const ERROR = 'error';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::INFO, self::WARNING, self::ERROR];
    }

    private function __construct() {}
}
