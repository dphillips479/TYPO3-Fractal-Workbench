<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Adapter;

use Psr\Http\Message\ServerRequestInterface;
use Typo3Fractal\Adapter\Provider\AdapterContext;
use Typo3Fractal\Registry\AdapterSelection;

interface Typo3AdapterRuntimeInterface
{
    public function context(?ServerRequestInterface $request = null): AdapterContext;

    public function selection(?ServerRequestInterface $request = null): AdapterSelection;
}
