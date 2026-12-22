<?php

declare(strict_types=1);

use DPhillips\Typo3Fractal\Classic\ClassicDependencyLoader;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

// Core loads this file before Services.yaml; ext_localconf alone is too late
// when a Classic installation compiles its dependency-injection container.
return static function (ContainerConfigurator $container): void {
    ClassicDependencyLoader::load();
};
