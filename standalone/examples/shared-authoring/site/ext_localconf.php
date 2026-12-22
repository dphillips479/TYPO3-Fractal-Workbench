<?php

declare(strict_types=1);

defined('TYPO3') or die();

if ((new \TYPO3\CMS\Core\Information\Typo3Version())->getMajorVersion() < 14) {
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['fluid']['namespaces']['demo'] = [\DPhillips\SharedAuthoring\Component\SharedComponentCollection::class];
}
