<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Document;

use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Asset\AssetType;

/** Restricts active documents without changing ordinary image or media responses. */
final class AssetDocumentPolicy
{
    /** @param list<string> $localOrigins */
    public static function forAssets(PreviewAssetCollection $assets, array $localOrigins): string
    {
        $sources = ['style' => [], 'img' => [], 'font' => []];
        foreach ($assets->assets as $asset) {
            $directive = match ($asset->type) {
                AssetType::STYLESHEET => 'style',
                AssetType::IMAGE => 'img',
                AssetType::FONT => 'font',
                default => null,
            };
            if ($directive === null || $asset->uri === null) {
                continue;
            }
            $parts = parse_url($asset->uri);
            if (!is_array($parts) || !isset($parts['path']) || !str_starts_with($parts['path'], '/')
                || preg_match('/[^\x21-\x7e]|[;,\'"*]/', $parts['path']) === 1) {
                continue;
            }
            $origins = $localOrigins;
            if (isset($parts['host'], $parts['scheme'])) {
                $origins = [$parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '')];
            }
            foreach ($origins as $origin) {
                $sources[$directive][] = $origin . $parts['path'];
            }
        }
        $format = static fn (array $values): string => implode(' ', array_unique($values));
        return "default-src 'none'; sandbox; script-src 'none'; object-src 'none'; base-uri 'none'; "
            . "form-action 'none'; frame-src 'none'; connect-src 'none'; "
            . "style-src 'unsafe-inline' " . $format($sources['style']) . '; '
            . 'img-src ' . ($sources['img'] !== [] ? $format($sources['img']) : "'none'") . '; '
            . 'font-src ' . ($sources['font'] !== [] ? $format($sources['font']) : "'none'");
    }
}
