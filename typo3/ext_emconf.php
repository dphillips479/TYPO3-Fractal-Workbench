<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'TYPO3 Fractal',
    'description' => 'Backend workbench and read-only frontend preview for Fluid component libraries.',
    'category' => 'module',
    'author' => 'Daniel Phillips',
    'author_email' => 'contact@dphillips.org',
    'author_company' => 'dphillips',
    'state' => 'beta',
    'version' => '1.2.0',
    'uploadfolder' => 0,
    'clearCacheOnLoad' => 0,
    'createDirs' => '',
    'constraints' => [
        'depends' => [
            'php' => '8.2.0-8.5.99',
            'typo3' => '13.4.0-14.4.99',
            'backend' => '13.4.0-14.4.99',
            'fluid' => '13.4.0-14.4.99',
            'frontend' => '13.4.0-14.4.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
