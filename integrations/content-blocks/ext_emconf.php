<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'TYPO3 Fractal Content Blocks',
    'description' => 'Synthetic, non-persistent Content Area preview values.',
    'category' => 'services',
    'author' => 'Daniel Phillips',
    'author_email' => 'contact@dphillips.org',
    'state' => 'stable',
    'version' => '1.2.0',
    'constraints' => ['depends' => ['typo3' => '13.4.0-14.4.99', 'php' => '8.2.0-8.5.99', 'typo3_fractal' => '1.2.0-1.99.99'], 'conflicts' => [], 'suggests' => ['content_blocks' => '1.0.0-99.99.99']],
];
