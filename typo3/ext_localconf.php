<?php

declare(strict_types=1);

use DPhillips\Typo3Fractal\Classic\ClassicDependencyLoader;
use TYPO3\CMS\Fluid\ViewHelpers\Image\SrcsetViewHelper;

// Cached containers skip Configuration/Services.php. Keep Classic requests
// self-contained on TYPO3 versions without early providesPackages autoloading.
ClassicDependencyLoader::load();

if (!class_exists(SrcsetViewHelper::class)) {
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['fluid']['namespaces']['f'][] = 'DPhillips\\Typo3Fractal\\ViewHelpers';
}
