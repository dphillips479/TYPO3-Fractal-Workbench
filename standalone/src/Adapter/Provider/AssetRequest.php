<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;

final readonly class AssetRequest
{
    /** @param list<string> $entrypoints */
    public function __construct(
        public AdapterContext $context,
        public array $entrypoints,
        public bool $interactive = false,
    ) {
        foreach ($entrypoints as $entrypoint) {
            if (!is_string($entrypoint) || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/D', $entrypoint) !== 1) {
                throw new InvalidArgumentException('Asset entrypoints must be safe stable IDs.');
            }
        }
        if (count($entrypoints) !== count(array_unique($entrypoints))) {
            throw new InvalidArgumentException('Asset entrypoints must not contain duplicates.');
        }
    }
}
