<?php

declare(strict_types=1);

use DPhillips\Typo3Fractal\Service\ComponentRootResolver;

return [
    'DPhillips\\Typo3Fractal\\Components' => [
        'templatePaths' => [
            10 => ComponentRootResolver::configuredResourceIdentifier(),
        ],
    ],
];
