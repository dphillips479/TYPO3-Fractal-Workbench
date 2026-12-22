<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Information\Typo3Version;

$initialization = (new Typo3Version())->getMajorVersion() >= 14
    ? 'typo3/cms-frontend/prepare-tsfe-rendering'
    : 'typo3/cms-frontend/tsfe';

return [
    'frontend' => [
        'dphillips/typo3-fractal/native-content-preview' => [
            'target' => \DPhillips\Typo3Fractal\Middleware\NativeContentPreviewMiddleware::class,
            'after' => [
                'typo3/cms-frontend/page-argument-validator',
                'typo3/cms-frontend/backend-user-authentication',
                'typo3/cms-frontend/preview-simulator',
            ],
            'before' => [$initialization],
        ],
    ],
];
