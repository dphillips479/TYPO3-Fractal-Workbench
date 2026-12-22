<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Classic;

use TYPO3\CMS\Core\Core\Environment;

/** Loads the prepared TER dependency closure before cold DI and on warm requests. */
final class ClassicDependencyLoader
{
    public static function load(): void
    {
        if (Environment::isComposerMode()) {
            return;
        }
        $autoload = dirname(__DIR__, 2) . '/Resources/Private/Php/ComposerVendor/autoload.php';
        if (!is_file($autoload)) {
            throw new \RuntimeException('TYPO3 Fractal Classic installation requires the prepared TER release archive, including Resources/Private/Php/ComposerVendor/autoload.php. A source archive is not installable in Classic mode.', 1794888001);
        }
        require_once $autoload;
    }
}
