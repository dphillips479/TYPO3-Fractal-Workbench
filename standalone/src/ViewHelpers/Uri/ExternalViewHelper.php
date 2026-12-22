<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Uri;

final class ExternalViewHelper extends AbstractUriViewHelper
{
    protected function operation(): string
    {
        return 'external';
    }
}
