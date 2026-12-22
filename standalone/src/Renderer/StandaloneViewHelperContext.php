<?php

declare(strict_types=1);

namespace Typo3Fractal\Renderer;

use DateTimeZone;
use InvalidArgumentException;

/** Explicit data for previewing TYPO3 templates without booting TYPO3. */
final readonly class StandaloneViewHelperContext
{
    public PreviewUrlResolver $urls;

    /** @param array<string, mixed> $configuration */
    public function __construct(public array $configuration = [])
    {
        self::validateConfiguration($configuration);
        $this->urls = new PreviewUrlResolver($configuration);
    }

    /** @param array<string, mixed> $configuration */
    public static function validateConfiguration(array $configuration): void
    {
        foreach ($configuration as $key => $value) {
            if (!in_array($key, ['baseUri', 'pageId', 'pages', 'actions', 'files', 'resources', 'translations', 'locale', 'timeZone', 'dateFormat', 'referenceTime', 'translationFiles', 'contentBlockAssets'], true)) {
                throw new InvalidArgumentException('Unknown Standalone viewHelpers setting: ' . $key);
            }
            if (in_array($key, ['baseUri', 'locale', 'timeZone', 'dateFormat'], true) && (!is_string($value) || $value === '')) {
                throw new InvalidArgumentException('Standalone viewHelpers ' . $key . ' must be a nonempty string.');
            }
            if (in_array($key, ['pages', 'actions', 'files', 'resources', 'translations'], true) && !is_array($value)) {
                throw new InvalidArgumentException('Standalone viewHelpers ' . $key . ' must be a mapping.');
            }
        }
        if (isset($configuration['pageId']) && !is_string($configuration['pageId']) && !is_int($configuration['pageId'])) {
            throw new InvalidArgumentException('Standalone viewHelpers pageId must be a fixture identifier.');
        }
        if (isset($configuration['referenceTime']) && !is_int($configuration['referenceTime'])) {
            throw new InvalidArgumentException('referenceTime must be an integer Unix timestamp.');
        }
        if (isset($configuration['translationFiles']) && (!is_array($configuration['translationFiles']) || !array_is_list($configuration['translationFiles']))) {
            throw new InvalidArgumentException('translationFiles must be an explicit catalogue list.');
        }
        new DateTimeZone($configuration['timeZone'] ?? 'UTC');
        if (isset($configuration['contentBlockAssets'])) {
            if (!is_array($configuration['contentBlockAssets'])) throw new InvalidArgumentException('Content Block assets must be a name-to-public-resource mapping.');
            foreach ($configuration['contentBlockAssets'] as $name => $path) {
                if (!is_string($name) || preg_match('~^[a-z0-9][a-z0-9_-]*/[a-z0-9][a-z0-9_-]*$~D', $name) !== 1
                    || !is_string($path) || preg_match('~^EXT:[a-z0-9_]+/Resources/Public/[A-Za-z0-9_./-]+$~D', $path) !== 1 || str_contains($path, '..')) {
                    throw new InvalidArgumentException('Content Block assets require vendor/name keys and exact EXT public-resource directory identifiers.');
                }
            }
        }
        foreach ($configuration['translations'] ?? [] as $labels) {
            if (!is_array($labels)) {
                throw new InvalidArgumentException('Translations must map languages to label mappings.');
            }
            foreach ($labels as $label) {
                if (!is_string($label)) {
                    throw new InvalidArgumentException('Translation values must be strings.');
                }
            }
        }
        foreach ($configuration['files'] ?? [] as $file) {
            self::validateFile($file);
        }
        // URL maps are checked by the same resolver used during rendering.
        new PreviewUrlResolver($configuration);
    }

    private static function validateFile(mixed $file): void
    {
        if (is_string($file)) {
            return;
        }
        if (!is_array($file) || !is_string($file['url'] ?? null)) {
            throw new InvalidArgumentException('File fixtures require a public URL or a mapping with url.');
        }
        foreach ($file as $key => $value) {
            if (!in_array($key, ['url', 'width', 'height', 'alternative', 'title', 'mimeType', 'variants', 'resourceIdentifier'], true)) {
                throw new InvalidArgumentException('Unknown file fixture field: ' . $key);
            }
            if (in_array($key, ['width', 'height'], true) && (!is_int($value) || $value < 1)) {
                throw new InvalidArgumentException('File fixture dimensions must be positive integers.');
            }
            if (in_array($key, ['alternative', 'title', 'mimeType'], true) && !is_string($value)) {
                throw new InvalidArgumentException('File fixture metadata must be strings.');
            }
        }
        if (isset($file['resourceIdentifier']) && (!is_string($file['resourceIdentifier']) || preg_match('~^EXT:[a-z0-9_]+/Resources/Public/[A-Za-z0-9_./-]+$~D', $file['resourceIdentifier']) !== 1 || str_contains($file['resourceIdentifier'], '..'))) {
            throw new InvalidArgumentException('Fixture resourceIdentifier must identify an extension public resource.');
        }
        if (isset($file['variants'])) {
            if (!is_array($file['variants'])) {
                throw new InvalidArgumentException('Image variants must be a mapping.');
            }
            foreach ($file['variants'] as $variant) {
                if (is_array($variant) && isset($variant['variants'])) {
                    throw new InvalidArgumentException('Nested image variants are unsupported.');
                }
                self::validateFile($variant);
            }
        }
    }

    /** @return array<string, mixed> */
    public function file(mixed $value, bool $reference = false): array
    {
        if ($value instanceof \stdClass) $value = get_object_vars($value);
        if (is_array($value) && array_key_exists('__fractalFile', $value)) {
            if (count($value) !== 1 || !is_string($value['__fractalFile']) || !isset($this->configuration['files'][$value['__fractalFile']])) {
                throw new InvalidArgumentException('Select a declared __fractalFile fixture identifier.');
            }
            $value = $this->configuration['files'][$value['__fractalFile']];
        }
        if (is_array($value)) {
            self::validateFile($value);
            $file = $value;
        } elseif (is_string($value) || is_int($value)) {
            $key = ($reference ? 'reference:' : '') . $value;
            $file = $this->configuration['files'][$key] ?? null;
            if ($file === null) {
                if ($reference || is_int($value) || ctype_digit($value)) {
                    throw new InvalidArgumentException('Configure renderer.viewHelpers.files for file fixture ' . $key . '.');
                }
                $file = ['url' => str_starts_with($value, 'EXT:') ? $this->urls->resource($value) : $this->urls->file($value)];
            }
        } else {
            throw new InvalidArgumentException('Standalone media requires a public URL, mapped file ID or data-only file fixture.');
        }
        $file = is_string($file) ? ['url' => $file] : $file;
        $file['url'] = $this->mediaUrl($file['url']);

        return $file;
    }

    /** @param array<string, mixed> $arguments @return array<string, mixed> */
    public function image(mixed $value, array $arguments): array
    {
        $file = $this->file($value, (bool)($arguments['treatIdAsReference'] ?? false));
        if (!in_array($arguments['crop'] ?? null, [null, false, '', []], true)) {
            throw new InvalidArgumentException('Standalone does not process crop instructions; supply prepared image variants.');
        }
        $width = $this->dimension($arguments['width'] ?? null);
        $height = $this->dimension($arguments['height'] ?? null);
        foreach (['Width' => &$width, 'Height' => &$height] as $axis => &$dimension) {
            $natural = $file[strtolower($axis)] ?? null;
            $minimum = $this->dimension($arguments['min' . $axis] ?? null);
            $maximum = $this->dimension($arguments['max' . $axis] ?? null);
            if ($minimum !== null || $maximum !== null) {
                if ($dimension === null && $natural === null) {
                    throw new InvalidArgumentException('Image bounds require fixture dimensions.');
                }
                $dimension = max($minimum ?? 1, min($maximum ?? PHP_INT_MAX, $dimension ?? $natural));
            }
        }
        unset($dimension);
        $variant = (string)($arguments['cropVariant'] ?? 'default');
        $extension = (string)($arguments['fileExtension'] ?? '');
        $descriptor = $width !== null && $height !== null ? $width . 'x' . $height : ($width !== null ? $width . 'w' : ($height !== null ? $height . 'h' : 'original'));
        $key = ($variant === 'default' ? '' : $variant . ':') . $descriptor . ($extension === '' ? '' : '.' . $extension);
        $candidate = $file['variants'][$key] ?? null;
        if ($candidate !== null) {
            $candidate = is_string($candidate) ? ['url' => $candidate] : $candidate;
            $file = [...array_diff_key($file, ['width' => true, 'height' => true, 'variants' => true]), ...$candidate];
        } elseif (($width !== null && $width !== ($file['width'] ?? null))
            || ($height !== null && $height !== ($file['height'] ?? null)) || $variant !== 'default'
            || ($extension !== '' && strtolower(pathinfo(parse_url($file['url'], PHP_URL_PATH) ?? '', PATHINFO_EXTENSION)) !== strtolower($extension))
        ) {
            throw new InvalidArgumentException('Configure a prepared image variant "' . $key . '" in renderer.viewHelpers.files.');
        }
        if ($width !== null) $file['width'] = $width;
        if ($height !== null) $file['height'] = $height;
        $file['url'] = $this->mediaUrl($file['url'], (bool)($arguments['absolute'] ?? false));

        return $file;
    }

    private function mediaUrl(string $url, bool $absolute = false): string
    {
        $url = $this->urls->safeUrl($url, $absolute);
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if ($scheme !== null && !in_array(strtolower($scheme), ['http', 'https'], true)) {
            throw new InvalidArgumentException('Media fixtures require public HTTP(S) or relative URLs.');
        }
        return $url;
    }

    private function dimension(mixed $value): ?int
    {
        if ($value === null || $value === '') return null;
        if ((!is_int($value) && !is_string($value)) || preg_match('/^[1-9][0-9]{0,5}$/D', (string)$value) !== 1) {
            throw new InvalidArgumentException('Standalone image dimensions require positive pixels; use prepared variants instead of TYPO3 processing modifiers.');
        }
        return (int)$value;
    }
}
