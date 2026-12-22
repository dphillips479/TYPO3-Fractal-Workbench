<?php

declare(strict_types=1);

namespace DPhillips\Typo3Fractal\Content;

final readonly class NativeContentComposition
{
    public const RECORD_PAGE_TYPE = 1739462841;

    public static function validate(mixed $mode): string
    {
        if (!is_string($mode) || !in_array($mode, ['page', 'record'], true)) {
            throw new \RuntimeException('native-content.invalid-composition');
        }
        return $mode;
    }

    public static function pageType(string $mode): int
    {
        return self::validate($mode) === 'record' ? self::RECORD_PAGE_TYPE : 0;
    }

    public static function configuration(string $mode, int $recordId): string
    {
        self::validate($mode);
        if ($mode === 'page') {
            return '';
        }
        if ($recordId <= 0) {
            throw new \RuntimeException('native-content.invalid-id');
        }
        // A real PAGE/RECORDS request, parsed by Core after the site's own setup.
        // The original tt_content and global config remain unchanged. The wrapper
        // is deliberately different from the site's page-body composition.
        return "fractalNativeRecordPage >\nfractalNativeRecordPage = PAGE\n"
            . 'fractalNativeRecordPage.typeNum = ' . self::RECORD_PAGE_TYPE . "\n"
            . "fractalNativeRecordPage.includeCSS < page.includeCSS\n"
            . "fractalNativeRecordPage.includeCSSLibs < page.includeCSSLibs\n"
            . "fractalNativeRecordPage.includeJS < page.includeJS\n"
            . "fractalNativeRecordPage.includeJSFooter < page.includeJSFooter\n"
            . "fractalNativeRecordPage.10 = RECORDS\n"
            . "fractalNativeRecordPage.10.tables = tt_content\n"
            . 'fractalNativeRecordPage.10.source = ' . $recordId . "\n"
            . "fractalNativeRecordPage.10.conf.tt_content =< tt_content\n"
            . 'fractalNativeRecordPage.10.wrap = <main id="fractal-native-record">|</main>' . "\n";
    }
}
