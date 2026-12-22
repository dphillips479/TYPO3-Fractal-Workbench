<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Uri;

final class ResourceViewHelper extends AbstractUriViewHelper
{
    protected function operation(): string
    {
        return 'resource';
    }
}
