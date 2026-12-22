<?php

declare(strict_types=1);

namespace Typo3Fractal\Repository;

final class ScenarioWriteDisabledException extends ScenarioRepositoryException
{
    public function __construct()
    {
        parent::__construct(
            ScenarioRepositoryErrorCode::SCENARIO_WRITE_DISABLED,
            'Scenario writes require an explicit canonical root and TYPO3_FRACTAL_SCENARIO_WRITES=1.',
        );
    }
}
