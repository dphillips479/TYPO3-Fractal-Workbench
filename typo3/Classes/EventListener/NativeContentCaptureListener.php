<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\EventListener;

use DPhillips\Typo3Fractal\Content\NativeContentCapture;
use DPhillips\Typo3Fractal\Content\NativeContentComposition;
use DPhillips\Typo3Fractal\Content\NativeContentRendererDefinition;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Event\AfterTemplatesHaveBeenDeterminedEvent;
use TYPO3\CMS\Frontend\ContentObject\Event\AfterStdWrapFunctionsExecutedEvent;

final readonly class NativeContentCaptureListener
{
    #[AsEventListener(identifier: 'typo3-fractal/native-content-observation')]
    public function addObservation(AfterTemplatesHaveBeenDeterminedEvent $event): void
    {
        $capture = $event->getRequest()?->getAttribute(NativeContentCapture::ATTRIBUTE);
        if (!$capture instanceof NativeContentCapture) {
            return;
        }
        // The public include-tree event is the supported injection point. An
        // unknown stdWrap property causes observation, without replacing the
        // site's tt_content CASE, original processors, wrappers or plugins.
        $rows = $event->getTemplateRows();
        $rows[] = [
            'uid' => -1739462841, 'pid' => 0, 'title' => 'Fractal native content observation',
            'root' => 0, 'clear' => 0, 'include_static_file' => '', 'basedOn' => '',
            'includeStaticAfterBasedOn' => 0, 'static_file_mode' => 0, 'constants' => '',
            'config' => "tt_content.stdWrap._fractalObserve = 1\n"
                . NativeContentComposition::configuration($capture->composition, $capture->recordId),
        ];
        $event->setTemplateRows($rows);
    }

    #[AsEventListener(identifier: 'typo3-fractal/native-content-capture')]
    public function capture(AfterStdWrapFunctionsExecutedEvent $event): void
    {
        if (($event->getConfiguration()['_fractalObserve'] ?? null) !== '1') {
            return;
        }
        $renderer = $event->getContentObjectRenderer();
        $request = $renderer->getRequest();
        $capture = $request->getAttribute(NativeContentCapture::ATTRIBUTE);
        if (!$capture instanceof NativeContentCapture || $renderer->getCurrentTable() !== 'tt_content') {
            return;
        }
        $setup = $request->getAttribute('frontend.typoscript')?->getSetupArray() ?? [];
        $branches = [];
        foreach ($setup['tt_content.'] ?? [] as $name => $value) {
            if (!str_ends_with((string)$name, '.') && is_string($value)) {
                $branches[(string)$name] = $value;
            }
        }
        $capture->renderer['root'] = $setup['tt_content'] ?? null;
        $capture->renderer['branches'] = $branches;
        $uid = (int)($renderer->data['_LOCALIZED_UID'] ?? $renderer->data['uid'] ?? 0);
        if ($uid === $capture->recordId) {
            $type = (string)($renderer->data['CType'] ?? '');
            $capture->renderer['selectedType'] = $type;
            $capture->renderer['selectedPlugin'] = (string)($renderer->data['list_type'] ?? '');
            $capture->renderer = array_replace($capture->renderer, NativeContentRendererDefinition::inspect($setup, $type, $capture->renderer['selectedPlugin']));
            // Never add markers to HTML: older supported Cores may persist
            // stdWrap fragments even with frontend cache disabled. Observing
            // original bytes also preserves collection side effects exactly once.
            $capture->fragments[] = (string)$event->getContent();
        }
    }
}
