<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Link;

final class ActionViewHelper extends AbstractLinkViewHelper
{
    protected function operation(): string
    {
        return 'action';
    }
}
