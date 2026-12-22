<?php

declare(strict_types=1);

namespace Typo3Fractal\Export;

/**
 * Checks the selected document's static resource closure, without fetching or
 * discovering additional files. This is not an application-service emulator
 * or a JavaScript evaluator.
 *
 * @internal
 */
final class ExportResourceAudit
{
    private const MAX_DOCUMENT_DEPTH = 16;
    private const MAX_DOCUMENT_BYTES = 2_000_000;
    private const MAX_TOTAL_DOCUMENT_BYTES = 8_000_000;
    private int $documentBytes = 0;
    /** @var array<string, string> */
    private array $files = [];
    /** @var array<string, array<string, mixed>> */
    private array $assets = [];
    /** @var array<string, list<string>> */
    private array $assetIdsByPath = [];
    /** @var array<string, true> */
    private array $visited = [];

    /**
     * @param array<string, string> $documents bundle-relative HTML paths => contents
     * @param list<array{path: string, contents: string}> $files
     * @param list<array<string, mixed>> $assets
     */
    public function isSelfContained(array $documents, array $files, array $assets): bool
    {
        $this->files = $documents;
        $this->assets = [];
        $this->assetIdsByPath = [];
        $this->visited = [];
        $this->documentBytes = 0;
        foreach ($files as $file) {
            $this->files[$file['path']] = $file['contents'];
        }
        foreach ($assets as $asset) {
            $this->assets[$asset['id']] = $asset;
            foreach (['publicPath', 'outputPath'] as $field) {
                if (is_string($asset[$field] ?? null)) {
                    $this->assetIdsByPath[$asset[$field]][] = $asset['id'];
                }
            }
        }
        foreach ($documents as $path => $html) {
            if (!$this->html($html, $path)) {
                return false;
            }
        }

        return true;
    }

    private function html(string $html, string $path, int $depth = 0): bool
    {
        $length = strlen($html);
        $this->documentBytes += $length;
        if ($depth > self::MAX_DOCUMENT_DEPTH || $length > self::MAX_DOCUMENT_BYTES
            || $this->documentBytes > self::MAX_TOTAL_DOCUMENT_BYTES) {
            return false;
        }
        $html = preg_replace('/<!--.*?-->/s', '', $html);
        if ($html === null) return false;
        $rawTextPattern = '~<(script|style|textarea|title)\b((?:[^>\'"]|"[^"]*"|\'[^\']*\')*)>(.*?)</\1\s*>~is';
        if (preg_match_all($rawTextPattern, $html, $rawTexts, PREG_SET_ORDER) === false) {
            return false;
        }
        // Raw-text elements do not turn their apparent HTML strings into DOM
        // elements. Keep only their opening attributes for resource checks.
        $html = preg_replace_callback($rawTextPattern, static fn (array $match): string => '<' . $match[1] . $match[2] . '></' . $match[1] . '>', $html);
        if ($html === null) return false;
        if (preg_match_all('~<([a-z][a-z0-9:.-]*)\b((?:[^>\'"]|"[^"]*"|\'[^\']*\')*)>~i', $html, $tags, PREG_SET_ORDER) === false) {
            return false;
        }
        // A base inside inert template content is not a document base. Avoid
        // guessing its DOM placement with a bounded lexical scanner.
        if (preg_match('~<template\b~i', $html) && preg_match('~<base\b~i', $html)) return false;
        // The first base URL governs the whole document, including srcdoc
        // children. External or malformed bases are conservatively unresolved.
        foreach ($tags as $tag) {
            if (strtolower($tag[1]) !== 'base') continue;
            $attributes = $this->attributes($tag[2]);
            if ($attributes === null) return false;
            if (!isset($attributes['href'])) continue;
            $path = $this->documentBase($attributes['href'], $path);
            if ($path === null) return false;
            break;
        }
        if (preg_match_all('~<\?xml-stylesheet\b(.*?)\?>~is', $html, $instructions, PREG_SET_ORDER) === false) return false;
        foreach ($instructions as $instruction) {
            $attributes = $this->attributes($instruction[1]);
            if ($attributes === null || !isset($attributes['href']) || !$this->resource($attributes['href'], $path, $depth)) return false;
        }
        foreach ($rawTexts as $rawText) {
            $attributes = $this->attributes($rawText[2]);
            if ($attributes === null) return false;
            if (strtolower($rawText[1]) === 'style' && !$this->css($rawText[3], $path, $depth)) return false;
            if (strtolower($rawText[1]) === 'script' && !isset($attributes['src'])
                && $this->executableScript($attributes) && !$this->javascript($rawText[3], $path, $depth)) return false;
        }
        foreach ($tags as $tag) {
            $attributes = $this->attributes($tag[2]);
            if ($attributes === null || (isset($attributes['style']) && !$this->css($attributes['style'], $path, $depth))) {
                return false;
            }
            $name = strtolower($tag[1]);
            if ($name === 'iframe' && array_key_exists('srcdoc', $attributes)) {
                if (!$this->html($attributes['srcdoc'], $path, $depth + 1)) return false;
                continue; // srcdoc takes precedence over src.
            }
            if (!in_array($name, ['script', 'link', 'img', 'source', 'track', 'input', 'video', 'audio', 'iframe', 'object', 'embed', 'image', 'use'], true)
                || ($name === 'script' && !$this->executableScript($attributes))
            ) {
                continue;
            }
            if ($name === 'link' && preg_match('/(?:^|\s)(?:stylesheet|preload|modulepreload|icon|manifest)(?:\s|$)/i', $attributes['rel'] ?? '') !== 1) {
                continue;
            }
            $fields = match ($name) {
                'link', 'image', 'use' => ['href', 'xlink:href'],
                'object' => ['data'],
                'video' => ['src', 'poster'],
                default => ['src'],
            };
            foreach ($fields as $field) {
                if ($name === 'iframe' && isset($attributes[$field]) && str_starts_with(strtolower(trim($attributes[$field])), 'data:')) return false;
                if (isset($attributes[$field]) && !$this->resource($attributes[$field], $path, $depth)) {
                    return false;
                }
            }
            if (isset($attributes['srcset'])) {
                // Data URLs contain commas. Consume the URL token first, then
                // its descriptors, rather than splitting all commas blindly.
                $remaining = $attributes['srcset'];
                while (preg_match('/^[\s,]*([^\s]+)(.*)$/s', $remaining, $candidate) === 1) {
                    $url = rtrim($candidate[1], ',');
                    if (!$this->resource($url, $path, $depth)) {
                        return false;
                    }
                    $remaining = str_ends_with($candidate[1], ',') ? $candidate[2] : (explode(',', $candidate[2], 2)[1] ?? '');
                }
            }
        }

        return true;
    }

    private function documentBase(string $base, string $from): ?string
    {
        $base = trim($base);
        if ($base === '' || str_starts_with($base, '#') || str_starts_with($base, '?')) return $from;
        if ($from === '__fractal_data_document__') return null;
        if (str_starts_with($base, '//') || str_contains($base, '\\') || preg_match('~^[a-z][a-z0-9+.-]*:~i', $base)) return null;
        $parsed = parse_url($base);
        if (!is_array($parsed)) return null;
        $relative = rawurldecode($parsed['path'] ?? '');
        if ($relative === '') return $from;
        $parts = str_starts_with($relative, '/') || dirname($from) === '.' ? [] : explode('/', dirname($from));
        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.') continue;
            if ($segment === '..') {
                if ($parts === []) return null;
                array_pop($parts);
            } else {
                $parts[] = $segment;
            }
        }
        if (str_ends_with($relative, '/') || in_array(basename($relative), ['.', '..'], true)) $parts[] = '__fractal_document_base__';
        return implode('/', $parts);
    }

    /** @return array<string, string>|null */
    private function attributes(string $html): ?array
    {
        if (preg_match_all('~(?:^|\s)([a-z][a-z0-9:.-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s\'"=<>`]+))~i', $html, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL) === false) {
            return null;
        }
        $attributes = [];
        foreach ($matches as $attribute) {
            $attributes[strtolower($attribute[1])] ??= html_entity_decode($attribute[2] ?? $attribute[3] ?? $attribute[4] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $attributes;
    }

    /** @param array<string, string> $attributes */
    private function executableScript(array $attributes): bool
    {
        return in_array(strtolower(trim($attributes['type'] ?? '')), ['', 'module', 'text/javascript', 'application/javascript', 'text/ecmascript', 'application/ecmascript'], true);
    }

    private function css(string $text, string $path, int $depth): bool
    {
        $text = preg_replace('~/\*.*?\*/~s', '', $text) ?? $text;
        if (preg_match_all('~\burl\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s)]+))\s*\)|@import\s+[\'"]([^\'"]+)[\'"]~i', $text, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL) === false) {
            return false;
        }
        foreach ($matches as $match) {
            if (!$this->resource($match[1] ?? $match[2] ?? $match[3] ?? $match[4] ?? '', $path, $depth)) {
                return false;
            }
        }

        return true;
    }

    private function javascript(string $text, string $path, int $depth): bool
    {
        $patterns = [
            '(?<![.\w$])\bimport\s*(?:\(\s*)?[\'"]([^\'"]+)[\'"]',
            '(?<![.\w$])\b(?:import|export)\s*[\w${},*\s]+?\bfrom\s*[\'"]([^\'"]+)[\'"]',
            '\bnew\s+URL\(\s*[\'"]([^\'"]+)[\'"]\s*,\s*import\.meta\.url',
        ];
        // Skip non-code strings/comments before looking for module syntax.
        // A quoted path consumed by an actual import remains part of that
        // match, while words such as "import" in data are never keywords.
        $nonCode = '(?:"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|`(?:\\\\.|[^`\\\\])*`|(?<!\\\\)//[^\r\n]*|(?<!\\\\)/\*.*?\*/)(*SKIP)(*F)';
        foreach ($patterns as $index => $pattern) {
            if (preg_match_all('~' . $nonCode . '|' . $pattern . '~s', $text, $matches) === false) {
                return false;
            }
            foreach ($matches[1] as $uri) {
                if ($index !== 2 && !str_starts_with($uri, './') && !str_starts_with($uri, '../') && !str_starts_with($uri, '/')) {
                    return false;
                }
                if (!$this->resource($uri, $path, $depth)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function resource(string $uri, string $from, int $depth): bool
    {
        $uri = trim($uri);
        if (preg_match('~^data:image/svg\+xml(?:[;,])~i', $uri)) {
            $comma = strpos($uri, ',');
            if ($comma === false || strlen($uri) > self::MAX_DOCUMENT_BYTES) return false;
            $metadata = substr($uri, 0, $comma);
            $contents = rawurldecode(substr($uri, $comma + 1));
            if (preg_match('~;base64$~i', $metadata)) $contents = base64_decode($contents, true);
            if (!is_string($contents) || preg_match('~<svg\b~i', $contents) !== 1) return false;
            // A data document has no bundle-relative base URL. Its local
            // resource references cannot safely resolve against the parent.
            return $this->html($contents, '__fractal_data_document__', $depth + 1);
        }
        if (preg_match('~^data:(?:text/html|application/xhtml\+xml|text/css|(?:application|text)/(?:java|ecma)script)(?:[;,]|$)~i', $uri)) return false;
        if ($uri === '' || str_starts_with($uri, '#') || str_starts_with(strtolower($uri), 'data:') || $uri === 'about:blank') {
            return true;
        }
        if ($from === '__fractal_data_document__') return false;
        if (str_starts_with($uri, '//') || preg_match('~^[a-z][a-z0-9+.-]*:~i', $uri) === 1 || str_contains($uri, '\\')) {
            return false;
        }
        $parsed = parse_url($uri);
        if (!is_array($parsed)) {
            return false;
        }
        $relative = rawurldecode($parsed['path'] ?? '');
        $parts = str_starts_with($relative, '/') || dirname($from) === '.' ? [] : explode('/', dirname($from));
        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                if ($parts === []) {
                    return false;
                }
                array_pop($parts);
            } else {
                $parts[] = $segment;
            }
        }
        $path = implode('/', $parts);
        if (!isset($this->files[$path])) {
            return false;
        }
        if (isset($this->visited[$path])) {
            return true;
        }
        $this->visited[$path] = true;
        foreach ($this->assetIdsByPath[$path] ?? [] as $id) {
            foreach ($this->assets[$id]['dependencies'] ?? [] as $dependency) {
                $asset = $this->assets[$dependency] ?? null;
                if ($asset === null) {
                    return false;
                }
                $target = $asset['publicPath'] ?? $asset['outputPath'] ?? null;
                if ($target === null && ($asset['type'] ?? null) === 'inline-style') {
                    if (!$this->css((string)($asset['inlineContent'] ?? ''), $from, $depth)) {
                        return false;
                    }
                    continue;
                }
                if ($target === null || !$this->resource('/' . $target, $from, $depth)) {
                    return false;
                }
            }
        }
        $contents = $this->files[$path];

        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'css' => $this->css($contents, $path, $depth),
            'js', 'mjs' => $this->javascript($contents, $path, $depth),
            'html', 'svg' => $this->html($contents, $path, $depth + 1),
            default => true,
        };
    }
}
