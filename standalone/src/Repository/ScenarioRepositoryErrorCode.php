<?php

declare(strict_types=1);

namespace Typo3Fractal\Repository;

final class ScenarioRepositoryErrorCode
{
    public const UNKNOWN_COMPONENT = 'unknown_component';
    public const SCENARIO_NOT_FOUND = 'scenario_not_found';
    public const SCENARIO_WRITE_DISABLED = 'scenario_write_disabled';
    public const SCENARIO_FORBIDDEN = 'scenario_forbidden';
    public const SCENARIO_CONFLICT = 'scenario_conflict';
    public const SCENARIO_WRITE_FAILED = 'scenario_write_failed';

    private function __construct() {}
}
