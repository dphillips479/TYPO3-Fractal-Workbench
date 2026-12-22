<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Document;

use InvalidArgumentException;
use JsonSerializable;
use Typo3Fractal\Diagnostic\Diagnostic;

final readonly class PreviewDocumentPolicy implements JsonSerializable
{
    /**
     * @param list<string> $sandboxTokens
     * @param list<string> $assetIds
     * @param list<string> $executableAssetIds
     * @param list<string> $styleSources
     * @param list<string> $scriptSources
     * @param list<string> $fontSources
     * @param list<string> $imageSources
     * @param list<string> $mediaSources
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(
        public string $mode,
        public string $originMode,
        public ?string $parentOrigin,
        public ?string $previewOrigin,
        public array $sandboxTokens,
        public array $assetIds,
        public array $executableAssetIds,
        public array $styleSources,
        public array $scriptSources,
        public array $fontSources,
        public PreviewMessagePolicy $messages,
        public array $diagnostics = [],
        public array $imageSources = [],
        public array $mediaSources = [],
    ) {
        if (in_array('allow-scripts', $sandboxTokens, true) && in_array('allow-same-origin', $sandboxTokens, true)) {
            throw new InvalidArgumentException('Preview sandbox cannot combine scripts with same-origin access.');
        }
        foreach ($diagnostics as $diagnostic) {
            if (!$diagnostic instanceof Diagnostic) {
                throw new InvalidArgumentException('Preview policy diagnostics must use the shared diagnostic model.');
            }
        }
    }

    public function sandboxAttribute(): string
    {
        return implode(' ', $this->sandboxTokens);
    }

    public function contentSecurityPolicy(string $styleNonce): string
    {
        if (preg_match('/^[A-Za-z0-9+\/_=-]{16,256}$/D', $styleNonce) !== 1) {
            throw new InvalidArgumentException('Preview style CSP nonce is invalid.');
        }
        $styleSources = [...$this->styleSources, "'nonce-" . $styleNonce . "'"];
        $scriptSources = $this->scriptSources !== [] ? $this->scriptSources : ["'none'"];
        $fontSources = $this->fontSources !== [] ? $this->fontSources : ["'none'"];
        $frameAncestor = $this->parentOrigin ?? "'self'";
        $directives = [
            "default-src 'none'",
            'base-uri ' . ($this->mode === 'interactive' && $this->previewOrigin !== null ? $this->previewOrigin : "'none'"),
            "object-src 'none'",
            "frame-ancestors " . $frameAncestor,
            "form-action 'none'",
            "navigate-to 'none'",
            "connect-src 'none'",
            "worker-src 'none'",
            "manifest-src 'none'",
            'media-src ' . implode(' ', $this->mediaSources ?: ["'none'"]),
            'img-src ' . implode(' ', $this->imageSources ?: ["'none'"]),
            'style-src ' . implode(' ', array_values(array_unique($styleSources))),
            'script-src ' . implode(' ', $scriptSources),
            'font-src ' . implode(' ', $fontSources),
            'sandbox' . ($this->sandboxTokens !== [] ? ' ' . $this->sandboxAttribute() : ''),
        ];

        return implode('; ', $directives);
    }

    public function metaContentSecurityPolicy(string $styleNonce): string
    {
        $unsupportedInMeta = ['frame-ancestors ', 'navigate-to ', 'sandbox'];
        $directives = array_filter(
            explode('; ', $this->contentSecurityPolicy($styleNonce)),
            static function (string $directive) use ($unsupportedInMeta): bool {
                foreach ($unsupportedInMeta as $prefix) {
                    if (str_starts_with($directive, $prefix)) {
                        return false;
                    }
                }

                return true;
            },
        );

        return implode('; ', $directives);
    }

    /** @return array<string, bool> */
    public function denials(): array
    {
        return [
            'topNavigation' => true,
            'popups' => true,
            'downloads' => true,
            'forms' => true,
            'storage' => true,
            'parentDom' => true,
            'undeclaredNetwork' => true,
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schemaVersion' => 1,
            'mode' => $this->mode,
            'originMode' => $this->originMode,
            'documentOrigin' => $this->previewOrigin,
            'effectiveFrameOrigin' => in_array('allow-same-origin', $this->sandboxTokens, true) ? 'document' : 'opaque',
            'sandbox' => $this->sandboxAttribute(),
            'assetIds' => $this->assetIds,
            'executableAssetIds' => $this->executableAssetIds,
            'cors' => [
                'requestOrigin' => in_array('allow-same-origin', $this->sandboxTokens, true) ? $this->previewOrigin : 'null',
                'credentials' => false,
                'moduleScriptsRequireCors' => in_array('allow-scripts', $this->sandboxTokens, true),
            ],
            'messages' => $this->messages->toArray(),
            'denials' => $this->denials(),
            'diagnostics' => array_map(static fn (Diagnostic $diagnostic): array => $diagnostic->toArray(), $this->diagnostics),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
