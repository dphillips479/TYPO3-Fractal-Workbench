<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;
use Typo3Fractal\Capability\CapabilitySet;

final readonly class ExportRequest
{
    /** @param list<string> $componentIdentifiers */
    public function __construct(
        public AdapterContext $context,
        public string $profile,
        public array $componentIdentifiers,
    ) {
        CapabilitySet::assertId($profile);
        foreach ($componentIdentifiers as $identifier) {
            if (!is_string($identifier) || trim($identifier) === '' || preg_match('/[\x00-\x1F\x7F]/', $identifier) === 1) {
                throw new InvalidArgumentException('Export component identifiers must be safe non-empty strings.');
            }
        }
        if (count($componentIdentifiers) !== count(array_unique($componentIdentifiers))) {
            throw new InvalidArgumentException('Export component identifiers must not contain duplicates.');
        }
    }
}
