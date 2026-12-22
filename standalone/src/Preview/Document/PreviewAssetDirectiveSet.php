<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Document;

use Typo3Fractal\Adapter\Provider\PreviewAssetCollection;
use Typo3Fractal\Asset\AssetType;

/** @internal */
final readonly class PreviewAssetDirectiveSet
{
    /**
     * @param list<string> $assetIds
     * @param list<string> $scriptAssetIds
     * @param list<string> $styleSources
     * @param list<string> $scriptSources
     * @param list<string> $imageSources
     * @param list<string> $mediaSources
     * @param list<string> $fontSources
     */
    private function __construct(
        public array $assetIds,
        public array $scriptAssetIds,
        public array $styleSources,
        public array $scriptSources,
        public array $fontSources,
        public array $imageSources,
        public array $mediaSources,
    ) {}

    public static function fromCollection(PreviewAssetCollection $assets, ?string $baseOrigin, ?string $parentOrigin = null): self
    {
        $assetIds = [];
        $scriptAssetIds = [];
        $styleSources = [];
        $scriptSources = [];
        $fontSources = [];
        $imageSources = [];
        $mediaSources = [];
        foreach ($assets->assets as $asset) {
            $assetIds[] = $asset->id;
            $uri = $asset->uri;
            if ($uri !== null && $parentOrigin !== null && $baseOrigin !== null && parse_url($uri, PHP_URL_HOST) !== null
                && parse_url($uri, PHP_URL_HOST) === parse_url($parentOrigin, PHP_URL_HOST)) {
                $parts = parse_url($uri);
                $uri = $baseOrigin . ($parts['path'] ?? '/')
                    . (isset($parts['query']) ? '?' . $parts['query'] : '')
                    . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
            }
            if (in_array($asset->type, [AssetType::IMAGE, AssetType::MEDIA], true)) {
                $mediaSource = str_starts_with((string)$uri, '/')
                    ? ($baseOrigin !== null ? $baseOrigin . $uri : null)
                    : $uri;
                if ($mediaSource !== null) {
                    if ($asset->type === AssetType::IMAGE) {
                        $imageSources[] = $mediaSource;
                    } else {
                        $mediaSources[] = $mediaSource;
                    }
                }
                continue;
            }
            $source = $uri !== null ? self::source($uri, $baseOrigin) : null;
            if ($asset->type === AssetType::INLINE_STYLE || $asset->type === AssetType::STYLESHEET) {
                if ($source !== null) {
                    $styleSources[] = $source;
                }
                continue;
            }
            if (in_array($asset->type, [AssetType::CLASSIC_SCRIPT, AssetType::MODULE_SCRIPT], true)) {
                $scriptAssetIds[] = $asset->id;
                if ($source !== null) {
                    $scriptSources[] = $source;
                }
                continue;
            }
            if ($asset->type === AssetType::FONT) {
                if ($source !== null) {
                    $fontSources[] = $source;
                }
                continue;
            }
            if ($asset->type === AssetType::PRELOAD && $source !== null) {
                if (is_string($asset->mimeType) && str_starts_with($asset->mimeType, 'font/')) {
                    $fontSources[] = $source;
                } elseif ($asset->mimeType === 'text/css') {
                    $styleSources[] = $source;
                } elseif (is_string($asset->mimeType) && str_contains($asset->mimeType, 'javascript')) {
                    $scriptSources[] = $source;
                }
            }
        }

        return new self(
            $assetIds,
            $scriptAssetIds,
            self::canonical($styleSources),
            self::canonical($scriptSources),
            self::canonical($fontSources),
            self::canonical($imageSources),
            self::canonical($mediaSources),
        );
    }

    private static function source(string $uri, ?string $baseOrigin): ?string
    {
        if (str_starts_with($uri, 'https://')) {
            $parts = parse_url($uri);
            if (!is_array($parts) || !isset($parts['host'])) {
                return null;
            }

            return 'https://' . strtolower((string)$parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
        }

        return $baseOrigin ?? "'self'";
    }

    /** @param list<string> $sources
     * @return list<string>
     */
    private static function canonical(array $sources): array
    {
        $sources = array_values(array_unique($sources));
        sort($sources, SORT_STRING);

        return $sources;
    }
}
