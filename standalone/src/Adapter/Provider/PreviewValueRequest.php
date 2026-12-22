<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use Typo3Fractal\Component\ComponentArgument;

final readonly class PreviewValueRequest
{
    public function __construct(
        public AdapterContext $context,
        public ComponentArgument $argument,
    ) {}
}
