<?php

declare(strict_types=1);

use DPhillips\Typo3Fractal\Controller\FractalPreviewModuleController;
use DPhillips\Typo3Fractal\Controller\NativeContentController;
use TYPO3\CMS\Core\Information\Typo3Version;

$parentModule = (new Typo3Version())->getMajorVersion() >= 14 ? 'content' : 'web';

return [
    'web_typo3_fractal' => [
        'parent' => $parentModule,
        'access' => 'user',
        'workspaces' => 'live',
        'path' => '/module/web/typo3-fractal',
        'iconIdentifier' => 'module-typo3-fractal',
        'labels' => [
            'title' => 'LLL:EXT:typo3_fractal/Resources/Private/Language/locallang_fractal.xlf:module.title',
            'description' => 'LLL:EXT:typo3_fractal/Resources/Private/Language/locallang_fractal.xlf:module.description',
            'shortDescription' => 'LLL:EXT:typo3_fractal/Resources/Private/Language/locallang_fractal.xlf:module.shortDescription',
        ],
        'routes' => [
            '_default' => [
                'target' => FractalPreviewModuleController::class . '::handleRequest',
            ],
            'native-content' => [
                'target' => NativeContentController::class . '::handleRequest',
                'methods' => ['GET'],
            ],
            'native-catalogue' => [
                'target' => NativeContentController::class . '::catalogue',
                'methods' => ['GET'],
            ],
            'native-ticket' => [
                'target' => NativeContentController::class . '::ticket',
                'methods' => ['GET'],
            ],
            'preview' => [
                'target' => FractalPreviewModuleController::class . '::preview',
                'methods' => ['POST'],
            ],
            'export' => [
                'target' => FractalPreviewModuleController::class . '::export',
                'methods' => ['POST'],
            ],
            'documentation' => [
                'target' => FractalPreviewModuleController::class . '::documentation',
            ],
            'scenario' => [
                'target' => FractalPreviewModuleController::class . '::scenario',
                'methods' => ['GET', 'PUT'],
            ],
            'configuration-snapshot' => [
                'target' => FractalPreviewModuleController::class . '::configurationSnapshot',
                'methods' => ['GET'],
            ],
        ],
    ],
];
