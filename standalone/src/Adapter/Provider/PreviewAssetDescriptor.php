<?php

declare(strict_types=1);

namespace Typo3Fractal\Adapter\Provider;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Asset\AssetProvenance;
use Typo3Fractal\Asset\AssetType;
use Typo3Fractal\Capability\CapabilitySet;
use Typo3Fractal\Configuration\ProjectPath;

final readonly class PreviewAssetDescriptor implements JsonSerializable
{
    public string $type;

    /** @var array<string, string|bool> */
    public array $attributes;

    /** @var list<string> */
    public array $dependencies;

    /** @param array<string, string|bool> $attributes */
    public function __construct(
        public string $id,
        string $type,
        public ?string $uri,
        public ?string $integrity = null,
        array $attributes = [],
        public ?string $media = null,
        public ?string $mimeType = null,
        public ?string $crossOrigin = null,
        array $dependencies = [],
        public int $order = 0,
        public ?string $inlineContent = null,
        public ?AssetProvenance $provenance = null,
        public ?ProjectPath $localSource = null,
        public bool $inject = true,
    ) {
        CapabilitySet::assertId($id);
        $type = $type === 'style' ? AssetType::STYLESHEET : $type;
        if (!in_array($type, AssetType::all(), true)) {
            throw new InvalidArgumentException('Preview asset types are unsupported.');
        }
        if (in_array($type, [AssetType::IMAGE, AssetType::MEDIA], true)
            && ($uri === null || !$this->isCanonicalMediaUri($uri))
        ) {
            throw new InvalidArgumentException('Preview media require a canonical root-relative or HTTPS file URL.');
        }
        $this->type = $type;
        if ($type === AssetType::INLINE_STYLE) {
            if ($uri !== null || $inlineContent === null || trim($inlineContent) === '' || strlen($inlineContent) > 65_536
                || stripos($inlineContent, '</style') !== false || str_contains($inlineContent, "\0")
            ) {
                throw new InvalidArgumentException('Inline styles require bounded content and no URI.');
            }
        } elseif ($uri === null || !$this->isSafeUri($uri)) {
            throw new InvalidArgumentException('Preview asset URIs must use safe public locations.');
        } elseif ($inlineContent !== null) {
            throw new InvalidArgumentException('Only inline-style assets may carry inline content.');
        }
        if ($integrity !== null && preg_match('/^(?:sha256|sha384|sha512)-[A-Za-z0-9+\/=]+$/D', $integrity) !== 1) {
            throw new InvalidArgumentException('Preview asset integrity must use a supported SRI digest.');
        }
        if ($type === AssetType::INLINE_STYLE && $integrity !== null) {
            throw new InvalidArgumentException('Inline styles cannot carry external integrity metadata.');
        }
        if ($media !== null && ($media === '' || preg_match('/[\x00-\x1F\x7F<>]/', $media) === 1)) {
            throw new InvalidArgumentException('Preview asset media must be a safe media query.');
        }
        if ($mimeType !== null && preg_match('~^[a-z0-9][a-z0-9.+-]*/[a-z0-9][a-z0-9.+-]*$~D', $mimeType) !== 1) {
            throw new InvalidArgumentException('Preview asset MIME types must be valid media types.');
        }
        if ($crossOrigin !== null && !in_array($crossOrigin, ['anonymous', 'use-credentials'], true)) {
            throw new InvalidArgumentException('Preview asset cross-origin metadata is unsupported.');
        }
        if ($order < -1000 || $order > 1000) {
            throw new InvalidArgumentException('Preview asset order must be between -1000 and 1000.');
        }
        foreach ($dependencies as $dependency) {
            CapabilitySet::assertId($dependency);
        }
        if (count($dependencies) !== count(array_unique($dependencies)) || in_array($id, $dependencies, true)) {
            throw new InvalidArgumentException('Preview asset dependencies must be unique and cannot reference themselves.');
        }
        $this->dependencies = array_values($dependencies);
        foreach ($attributes as $name => $value) {
            if (!is_string($name) || !in_array($name, ['async', 'defer', 'fetchpriority', 'media', 'nomodule', 'referrerpolicy'], true)
                || (!is_string($value) && !is_bool($value))
                || (is_string($value) && preg_match('/[\x00-\x1F\x7F<>]/', $value) === 1)
            ) {
                throw new InvalidArgumentException('Preview asset attributes must use the safe allowlist.');
            }
            if (in_array($name, ['async', 'defer', 'nomodule'], true) && !is_bool($value)) {
                throw new InvalidArgumentException('Boolean preview asset attributes require boolean values.');
            }
            if ($name === 'fetchpriority' && (!is_string($value) || !in_array($value, ['high', 'low', 'auto'], true))) {
                throw new InvalidArgumentException('Preview asset fetch priority is unsupported.');
            }
            if ($name === 'referrerpolicy' && (!is_string($value) || !in_array($value, [
                'no-referrer', 'no-referrer-when-downgrade', 'origin', 'origin-when-cross-origin',
                'same-origin', 'strict-origin', 'strict-origin-when-cross-origin', 'unsafe-url',
            ], true))) {
                throw new InvalidArgumentException('Preview asset referrer policy is unsupported.');
            }
            if ($name === 'media' && (!is_string($value) || $value === '' || preg_match('/[\x00-\x1F\x7F<>]/', $value) === 1)) {
                throw new InvalidArgumentException('Preview asset media attributes must be safe media queries.');
            }
        }
        ksort($attributes, SORT_STRING);
        $this->attributes = $attributes;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'id' => $this->id,
            'type' => $this->type,
            'uri' => $this->uri,
            'integrity' => $this->integrity,
            'media' => $this->media,
            'mimeType' => $this->mimeType,
            'crossOrigin' => $this->crossOrigin,
            'dependencies' => $this->dependencies,
            'order' => $this->order,
            'attributes' => $this->attributes,
            'inlineContent' => $this->inlineContent,
            'localSource' => $this->localSource?->relative,
            ...($this->inject ? [] : ['inject' => false]),
            'provenance' => $this->provenance?->toArray(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private function isCanonicalMediaUri(string $uri): bool
    {
        // CSP sources cannot contain whitespace/list separators. Directory or
        // wildcard sources would grant more than the declared fixture file.
        if (preg_match('/[^\x21-\x7E]|[;,?\#*]/', $uri) === 1
            || str_ends_with($uri, '/') || preg_match('/%(?![a-fA-F0-9]{2})/', $uri) === 1
        ) {
            return false;
        }
        $parts = parse_url($uri);
        if (!is_array($parts) || !isset($parts['path'])) {
            return false;
        }
        if (str_starts_with($uri, 'https://')) {
            if (!isset($parts['host']) || preg_match('/^[a-zA-Z0-9.-]+$/D', $parts['host']) !== 1) {
                return false;
            }
        } elseif (!str_starts_with($uri, '/') || str_starts_with($uri, '//')) {
            return false;
        }
        $segments = explode('/', rawurldecode($parts['path']));

        return !in_array('.', $segments, true) && !in_array('..', $segments, true);
    }

    private function isSafeUri(string $uri): bool
    {
        if ($uri === '' || str_starts_with($uri, '//') || str_contains($uri, '\\')
            || preg_match('/[\x00-\x1F\x7F<>"\']/', $uri) === 1
            || preg_match('~^(?:javascript|data|file):~i', $uri) === 1
        ) {
            return false;
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $uri) === 1) {
            $parts = parse_url($uri);

            return str_starts_with(strtolower($uri), 'https://')
                && is_array($parts)
                && isset($parts['host'])
                && !isset($parts['user'])
                && !isset($parts['pass'])
                && $this->isSafePath($parts['path'] ?? '/');
        }
        $path = preg_split('/[?#]/', $uri, 2)[0] ?? $uri;

        return $this->isSafePath($path);
    }

    private function isSafePath(string $path): bool
    {
        $path = ltrim($path, '/');
        $decoded = rawurldecode($path);

        return $path !== ''
            && !str_contains($decoded, "\0")
            && !in_array('..', explode('/', $decoded), true);
    }
}
