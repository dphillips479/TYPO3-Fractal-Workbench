<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use Typo3Fractal\Adapter\Provider\ScenarioAuditAdapterInterface;

interface NormalizedScenarioAuditAdapterInterface extends ScenarioAuditAdapterInterface
{
    public function auditNormalized(NormalizedAuditRequest $request): NormalizedAuditResult;
}
