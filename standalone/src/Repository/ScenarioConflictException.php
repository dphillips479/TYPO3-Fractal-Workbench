<?php

declare(strict_types=1);

namespace Typo3Fractal\Repository;

final class ScenarioConflictException extends ScenarioRepositoryException
{
    public function __construct(
        public readonly ScenarioReadResult $current,
        string $message = 'The scenario document changed after it was loaded.',
    ) {
        parent::__construct(ScenarioRepositoryErrorCode::SCENARIO_CONFLICT, $message);
    }
}
