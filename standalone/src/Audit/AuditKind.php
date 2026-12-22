<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

final class AuditKind
{
    public const ACCESSIBILITY = 'accessibility';
    public const VISUAL = 'visual';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::ACCESSIBILITY, self::VISUAL];
    }

    private function __construct() {}
}
