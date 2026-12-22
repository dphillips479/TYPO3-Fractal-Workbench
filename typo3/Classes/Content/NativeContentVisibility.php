<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Content;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Frontend\Aspect\PreviewAspect;

/** Uses Core preview aspects only within the authenticated frontend request. */
final readonly class NativeContentVisibility
{
    public const MODES = ['normal', 'hidden', 'scheduled', 'hidden-scheduled'];

    public function __construct(private Context $context) {}

    public static function validate(mixed $mode): string
    {
        if (!is_string($mode) || !in_array($mode, self::MODES, true)) {
            throw new \RuntimeException('native-content.invalid-visibility');
        }
        return $mode;
    }

    /** @template T
     * @param callable(): T $render
     * @return T
     */
    public function run(string $mode, callable $render): mixed
    {
        self::validate($mode);
        // PreviewSimulator precedes this middleware and supplies the genuine aspect.
        $visibility = $this->context->getAspect('visibility');
        $preview = $this->context->getAspect('frontend.preview');
        if (!$visibility instanceof VisibilityAspect || !$preview instanceof PreviewAspect) {
            throw new \RuntimeException('native-content.preview-context-unavailable');
        }
        try {
            $this->context->setAspect('visibility', new VisibilityAspect(
                $visibility->includeHiddenPages(),
                in_array($mode, ['hidden', 'hidden-scheduled'], true),
                false,
                in_array($mode, ['scheduled', 'hidden-scheduled'], true),
            ));
            $this->context->setAspect('frontend.preview', new PreviewAspect($mode !== 'normal' || $preview->isPreview()));
            return $render();
        } finally {
            $this->context->setAspect('visibility', $visibility);
            $this->context->setAspect('frontend.preview', $preview);
        }
    }
}
