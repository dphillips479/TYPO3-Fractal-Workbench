<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

interface PreviewValueProviderInterface extends SpecialistProviderInterface
{
    public function descriptor(): PreviewValueProviderDescriptor;

    public function values(PreviewValueRequest $request): PreviewValueResult;
}
