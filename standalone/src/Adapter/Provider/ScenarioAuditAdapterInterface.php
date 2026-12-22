<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

interface ScenarioAuditAdapterInterface extends SpecialistProviderInterface
{
    public function descriptor(): AuditDescriptor;

    public function audit(AuditRequest $request): AuditResult;
}
