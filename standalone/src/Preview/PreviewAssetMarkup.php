<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview;

use Typo3Fractal\Asset\AssetType;

/** @internal */
final class PreviewAssetMarkup
{
    /**
     * @param list<array<string, mixed>> $assets
     * @param null|callable(array<string, mixed>): string $uriResolver
     */
    public static function head(
        array $assets,
        bool $scriptsPermitted = false,
        ?string $styleNonce = null,
        ?string $scriptNonce = null,
        ?callable $uriResolver = null,
    ): string {
        $markup = [];
        foreach ($assets as $asset) {
            if (($asset['inject'] ?? true) === false) {
                continue;
            }
            $type = $asset['type'] ?? null;
            if (!is_string($type)) {
                continue;
            }
            $uri = $uriResolver !== null ? $uriResolver($asset) : ($asset['uri'] ?? null);
            $attributes = self::attributes($asset);
            if ($type === AssetType::STYLESHEET && is_string($uri)) {
                $markup[] = '<link rel="stylesheet" href="' . self::escape($uri) . '"' . self::htmlAttributes($attributes) . '>';
                continue;
            }
            if ($type === AssetType::INLINE_STYLE && is_string($asset['inlineContent'] ?? null)) {
                $markup[] = '<style' . self::nonce($styleNonce) . ' data-fractal-asset="' . self::escape((string)($asset['id'] ?? '')) . '">'
                    . str_replace('</style', '<\/style', $asset['inlineContent']) . '</style>';
                continue;
            }
            if (($type === AssetType::PRELOAD || $type === AssetType::FONT) && is_string($uri)) {
                $attributes['as'] = $type === AssetType::FONT ? 'font' : self::preloadAs($asset);
                $markup[] = '<link rel="preload" href="' . self::escape($uri) . '"' . self::htmlAttributes($attributes) . '>';
                continue;
            }
            if ($scriptsPermitted && in_array($type, [AssetType::CLASSIC_SCRIPT, AssetType::MODULE_SCRIPT], true) && is_string($uri)) {
                if ($type === AssetType::MODULE_SCRIPT) {
                    $attributes['type'] = 'module';
                }
                $markup[] = '<script src="' . self::escape($uri) . '"' . self::nonce($scriptNonce)
                    . self::htmlAttributes($attributes) . '></script>';
            }
        }

        return $markup === [] ? '' : implode("\n", $markup) . "\n";
    }

    /** @param array<string, mixed> $asset
     * @return array<string, string|bool>
     */
    private static function attributes(array $asset): array
    {
        $attributes = [];
        $declared = is_array($asset['attributes'] ?? null) ? $asset['attributes'] : [];
        foreach (['async', 'defer', 'fetchpriority', 'media', 'nomodule', 'referrerpolicy'] as $name) {
            if (is_string($declared[$name] ?? null) || is_bool($declared[$name] ?? null)) {
                $attributes[$name] = $declared[$name];
            }
        }
        foreach (['integrity' => 'integrity', 'media' => 'media', 'mimeType' => 'type', 'crossOrigin' => 'crossorigin'] as $field => $name) {
            if (is_string($asset[$field] ?? null)) {
                $attributes[$name] = $asset[$field];
            }
        }

        return $attributes;
    }

    /** @param array<string, mixed> $asset */
    private static function preloadAs(array $asset): string
    {
        $mime = $asset['mimeType'] ?? null;
        if (is_string($mime) && str_starts_with($mime, 'font/')) {
            return 'font';
        }
        if ($mime === 'text/css') {
            return 'style';
        }
        if (is_string($mime) && str_contains($mime, 'javascript')) {
            return 'script';
        }

        return 'fetch';
    }

    /** @param array<string, string|bool> $attributes */
    private static function htmlAttributes(array $attributes): string
    {
        ksort($attributes, SORT_STRING);
        $markup = '';
        foreach ($attributes as $name => $value) {
            if (preg_match('/^[a-z][a-z0-9-]*$/D', $name) !== 1 || $value === false) {
                continue;
            }
            $markup .= $value === true
                ? ' ' . $name
                : ' ' . $name . '="' . self::escape($value) . '"';
        }

        return $markup;
    }

    private static function nonce(?string $nonce): string
    {
        return $nonce !== null && $nonce !== '' ? ' nonce="' . self::escape($nonce) . '"' : '';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function __construct() {}
}
