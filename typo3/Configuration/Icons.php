<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return [
    'module-typo3-fractal' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:typo3_fractal/Resources/Public/Icons/Fractal.svg',
    ],
    'content-typo3-fractal-preview' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:typo3_fractal/Resources/Public/Icons/Fractal.svg',
    ],
];
