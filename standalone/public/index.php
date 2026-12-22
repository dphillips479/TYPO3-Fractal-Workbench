<?php

declare(strict_types=1);

use Typo3Fractal\Runtime\StandalonePreviewRuntime;

require dirname(__DIR__) . '/vendor/autoload.php';

StandalonePreviewRuntime::emitCurrentRequest();
