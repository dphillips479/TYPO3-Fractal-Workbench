<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

interface ExportContributionProviderInterface extends SpecialistProviderInterface
{
    public function contribute(ExportRequest $request): ExportContribution;
}
