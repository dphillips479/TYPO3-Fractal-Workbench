<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer\Fluid43;

use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;
use TYPO3Fluid\Fluid\ViewHelpers\SlotViewHelper as CoreSlotViewHelper;

/** @internal Fluid 4.3 named-slot compatibility adapter. */
final class SlotViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function initializeArguments(): void
    {
        $this->registerArgument(
            'name',
            'string',
            'Name of the slot, can be omitted for the default slot',
            false,
            CoreSlotViewHelper::DEFAULT_SLOT,
        );
    }

    public function render(): ?string
    {
        $slot = $this->renderingContext
            ->getViewHelperVariableContainer()
            ->get(CoreSlotViewHelper::class, $this->arguments['name']);

        return is_callable($slot) ? (string) $slot() : null;
    }
}
