<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

interface PreviewContextProviderInterface extends SpecialistProviderInterface
{
    public function provide(PreviewContextRequest $request): PreviewContextContribution;
}
