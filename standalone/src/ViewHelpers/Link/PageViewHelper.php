<?php

declare(strict_types=1);

namespace Typo3Fractal\ViewHelpers\Link;

final class PageViewHelper extends AbstractLinkViewHelper
{
    protected function operation(): string
    {
        return 'page';
    }
}
