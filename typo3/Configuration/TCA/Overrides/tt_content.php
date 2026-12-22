<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

$pluginType = 'typo3_fractal_preview';

ExtensionManagementUtility::addPlugin(
    [
        'label' => 'TYPO3 Fractal Preview',
        'value' => $pluginType,
        'group' => 'plugins',
        'icon' => 'content-typo3-fractal-preview',
        'description' => 'Render a TYPO3 Fractal component preview in the frontend.',
    ],
    'CType',
    'typo3_fractal',
);

$GLOBALS['TCA']['tt_content']['types'][$pluginType] = [
    'showitem' => '
        --palette--;;headers,
    ',
];
$GLOBALS['TCA']['tt_content']['ctrl']['typeicon_classes'][$pluginType] = 'content-typo3-fractal-preview';
