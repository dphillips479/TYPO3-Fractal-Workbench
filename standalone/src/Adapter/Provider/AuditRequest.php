<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;

final readonly class AuditRequest
{
    public function __construct(
        public AdapterContext $context,
        public string $componentIdentifier,
        public string $html,
    ) {
        if (trim($componentIdentifier) === '') {
            throw new InvalidArgumentException('Audit requests require a component identifier.');
        }
    }
}
