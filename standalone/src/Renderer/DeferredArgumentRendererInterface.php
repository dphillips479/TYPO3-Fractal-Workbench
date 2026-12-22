<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use TYPO3Fluid\Fluid\Core\Component\ComponentRendererInterface;

/** @internal Converts portable inputs at the final render seam, after inventory capture. */
interface DeferredArgumentRendererInterface extends ComponentRendererInterface {}
