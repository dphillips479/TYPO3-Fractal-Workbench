<?php

declare(strict_types=1);

namespace Typo3Fractal\Review;

use JsonSerializable;

final readonly class ReviewPreview implements JsonSerializable
{
    private const MAX_DOCUMENT_BYTES = 2_097_152;

    public string $id;
    public string $scenario;
    public string $profile;
    public string $theme;
    public string $viewport;
    private string $document;

    public function __construct(
        string $id,
        string $scenario,
        string $profile,
        string $theme,
        string $viewport,
        string $document,
    ) {
        $this->id = ReviewDataPolicy::id($id, 'preview');
        $this->scenario = ReviewDataPolicy::id($scenario, 'scenario');
        $this->profile = ReviewDataPolicy::id($profile, 'profile');
        $this->theme = ReviewDataPolicy::id($theme, 'theme');
        $this->viewport = ReviewDataPolicy::id($viewport, 'viewport');
        if ($document === '' || strlen($document) > self::MAX_DOCUMENT_BYTES || preg_match('//u', $document) !== 1) {
            throw new ReviewException('review.preview_invalid', 'Review preview documents must be bounded UTF-8 HTML.');
        }
        if (preg_match('~(?:https?:)?//~i', $document) === 1
            || preg_match('/\b(?:password|passwd|secret|token|api[_-]?key|authorization)\s*[:=]\s*[^\s,;"\x27<>]+/i', $document) === 1
            || preg_match('/\bBearer\s+[A-Za-z0-9._~+\/-]+=*/i', $document) === 1
        ) {
            throw new ReviewException('review.preview_private', 'Review previews must be self-contained and contain no credential-like text.');
        }
        $this->document = $this->secure($document);
    }

    public function document(): string
    {
        return $this->document;
    }

    public function outputPath(string $componentId): string
    {
        return 'previews/' . str_replace([':', '.'], '-', $componentId) . '/' . $this->id . '.html';
    }

    /** @return array<string, string> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'scenario' => $this->scenario,
            'profile' => $this->profile,
            'theme' => $this->theme,
            'viewport' => $this->viewport,
            'digest' => 'sha256:' . hash('sha256', $this->document),
        ];
    }

    private function secure(string $document): string
    {
        $meta = '<meta http-equiv="Content-Security-Policy" content="default-src &#x27;self&#x27; data:; script-src &#x27;none&#x27;; style-src &#x27;self&#x27; &#x27;unsafe-inline&#x27;; connect-src &#x27;none&#x27;; frame-src &#x27;none&#x27;; object-src &#x27;none&#x27;; form-action &#x27;none&#x27;; base-uri &#x27;none&#x27;">';
        if (preg_match('/<head(?:\s[^>]*)?>/i', $document) === 1) {
            return preg_replace('/<head(?:\s[^>]*)?>/i', '$0' . $meta, $document, 1) ?? $document;
        }
        if (preg_match('/<html(?:\s[^>]*)?>/i', $document) === 1) {
            return preg_replace('/<html(?:\s[^>]*)?>/i', '$0<head><meta charset="utf-8">' . $meta . '</head>', $document, 1) ?? $document;
        }

        return '<!doctype html><html><head><meta charset="utf-8">' . $meta . '</head><body>' . $document . '</body></html>';
    }
}
