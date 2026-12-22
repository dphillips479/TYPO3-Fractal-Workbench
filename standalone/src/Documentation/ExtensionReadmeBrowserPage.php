<?php

declare(strict_types=1);

namespace Typo3Fractal\Documentation;

use Typo3Fractal\Documentation\ExtensionReadmeDocument;

final readonly class ExtensionReadmeBrowserPage
{
    /**
     * @param list<ExtensionReadmeDocument> $documents
     */
    public function __construct(
        private array $documents,
        private string $previewPath = '',
        private ?string $scriptNonce = null,
        private ?string $styleNonce = null,
    ) {}

    public function render(): string
    {
        $search = $this->renderSearch();
        $navigation = $this->renderNavigation();
        $articles = $this->renderArticles();
        $script = $this->renderScript();
        $previewLink = $this->previewPath !== ''
            ? sprintf('<a class="secondary-button" href="%s">Preview</a>', $this->escapeAttribute($this->previewPath))
            : '';

        $html = <<<'HTML'
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TYPO3 Fractal Documentation</title>
    <style{{ styleNonce }}>
        :root {
            color-scheme: light;
            --surface: #ffffff;
            --surface-soft: #f7f8fa;
            --surface-strong: #eef1f4;
            --border: #d8dde3;
            --text: #18212b;
            --muted: #5d6875;
            --accent: #0f766e;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            color: var(--text);
            background: var(--surface-soft);
            font-size: 14px;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            min-height: 58px;
            padding: 0 20px;
            border-bottom: 1px solid var(--border);
            background: var(--surface);
        }

        .brand strong,
        .brand span {
            display: block;
        }

        .brand strong {
            font-size: 17px;
            font-weight: 700;
        }

        .brand span {
            margin-top: 2px;
            color: var(--muted);
            font-size: 13px;
        }

        .secondary-button {
            display: inline-flex;
            align-items: center;
            min-height: 34px;
            padding: 0 12px;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: var(--surface);
            color: var(--text);
            text-decoration: none;
            font-weight: 700;
        }

        .secondary-button:hover {
            background: var(--surface-strong);
        }

        .shell {
            display: grid;
            grid-template-columns: minmax(220px, 280px) minmax(0, 1fr);
            min-height: calc(100vh - 58px);
        }

        .sidebar {
            min-width: 0;
            border-right: 1px solid var(--border);
            background: var(--surface);
        }

        .panel-header {
            min-height: 50px;
            padding: 17px 16px 0;
            border-bottom: 1px solid var(--border);
        }

        .panel-header h2 {
            margin: 0;
            color: var(--muted);
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .readme-search {
            display: grid;
            gap: 6px;
            padding: 12px 12px 0;
        }

        .readme-search label {
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .readme-search input {
            width: 100%;
            min-height: 36px;
            padding: 7px 10px;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: var(--surface);
            color: var(--text);
            font: inherit;
        }

        .readme-search input:focus {
            border-color: var(--accent);
            outline: 2px solid rgba(15, 118, 110, 0.18);
            outline-offset: 1px;
        }

        .readme-list {
            display: grid;
            gap: 6px;
            padding: 12px;
        }

        .readme-link {
            display: block;
            padding: 8px 10px;
            border-radius: 6px;
            color: var(--text);
            text-decoration: none;
        }

        .readme-link:hover {
            background: var(--surface-soft);
            color: var(--accent);
        }

        .content {
            min-width: 0;
            padding: 18px;
        }

        article {
            margin: 0 0 18px;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: var(--surface);
        }

        article header {
            padding: 16px 18px;
            border-bottom: 1px solid var(--border);
        }

        article h2 {
            margin: 0;
            font-size: 18px;
        }

        article p {
            margin: 6px 0 0;
            color: var(--muted);
        }

        .readme-body {
            padding: 18px;
            line-height: 1.58;
        }

        .readme-body > :first-child {
            margin-top: 0;
        }

        .readme-body > :last-child {
            margin-bottom: 0;
        }

        .readme-body h1,
        .readme-body h2,
        .readme-body h3,
        .readme-body h4,
        .readme-body h5,
        .readme-body h6 {
            margin: 1.35em 0 0.45em;
            line-height: 1.2;
        }

        .readme-body h1 {
            font-size: 24px;
        }

        .readme-body h2 {
            font-size: 20px;
        }

        .readme-body h3 {
            font-size: 17px;
        }

        .readme-body p,
        .readme-body ul,
        .readme-body ol {
            margin: 0 0 1em;
        }

        .readme-body ul,
        .readme-body ol {
            padding-left: 22px;
        }

        .readme-body a {
            color: var(--accent);
            font-weight: 700;
        }

        .readme-body .doc-ref {
            color: var(--muted);
            text-decoration: underline dotted;
            text-underline-offset: 0.18em;
        }

        .readme-body a.doc-ref--available {
            color: var(--accent);
            text-decoration-style: solid;
        }

        .readme-body code {
            padding: 2px 5px;
            border-radius: 4px;
            background: var(--surface-strong);
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace;
            font-size: 0.92em;
        }

        .readme-body img {
            display: block;
            max-width: 100%;
            height: auto;
            margin: 12px 0;
            border: 1px solid var(--border);
            border-radius: 6px;
        }

        .code-block {
            position: relative;
            margin: 0 0 1em;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: #111827;
        }

        .code-language {
            position: absolute;
            top: 8px;
            right: 10px;
            color: #a7f3d0;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
        }

        pre {
            margin: 0;
            overflow: auto;
            padding: 18px;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .readme-body .code-block pre {
            padding-top: 30px;
            color: #e5e7eb;
            white-space: pre;
        }

        .readme-body .code-block code {
            padding: 0;
            background: transparent;
            color: inherit;
            font-size: 13px;
        }

        .empty-state,
        .notice {
            padding: 18px;
            color: var(--muted);
        }

        .readme-empty-results {
            padding: 12px;
            color: var(--muted);
        }

        [hidden] {
            display: none !important;
        }

        @media (max-width: 860px) {
            .shell {
                grid-template-columns: 1fr;
            }

            .sidebar {
                border-right: 0;
                border-bottom: 1px solid var(--border);
            }
        }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="brand">
            <strong>Extension Documentation</strong>
            <span>{{ count }}</span>
        </div>
        {{ previewLink }}
    </header>
    <main class="shell">
        <nav class="sidebar" aria-label="README files">
            <div class="panel-header">
                <h2>README Files</h2>
            </div>
            {{ search }}
            <div class="readme-list" id="readmeList">{{ navigation }}</div>
            <div class="readme-empty-results" data-readme-empty hidden>No matching README files.</div>
        </nav>
        <section class="content" id="documentationBrowser" aria-label="Extension documentation">
            {{ articles }}
        </section>
    </main>
    {{ script }}
</body>
</html>
HTML;

        return str_replace(
            ['{{ styleNonce }}', '{{ count }}', '{{ previewLink }}', '{{ search }}', '{{ navigation }}', '{{ articles }}', '{{ script }}'],
            [
                $this->nonceAttribute($this->styleNonce ?? $this->scriptNonce),
                $this->documentCountLabel(),
                $previewLink,
                $search,
                $navigation,
                $articles,
                $script,
            ],
            $html,
        );
    }

    private function renderSearch(): string
    {
        if ($this->documents === []) {
            return '';
        }

        return '<div class="readme-search"><label for="readmeSearch">Search</label><input id="readmeSearch" type="search" placeholder="Filter README files" autocomplete="off" spellcheck="false"></div>';
    }

    private function renderNavigation(): string
    {
        if ($this->documents === []) {
            return '<div class="empty-state">No README files found.</div>';
        }

        $links = [];
        foreach ($this->documents as $document) {
            $links[] = sprintf(
                '<a class="readme-link" data-readme-link data-readme-search="%s" href="#%s"><strong>%s</strong><br><small>%s</small></a>',
                $this->escapeAttribute($this->searchText($document)),
                $this->escapeAttribute($this->documentId($document)),
                $this->escape($document->title),
                $this->escape($document->relativePath),
            );
        }

        return implode('', $links);
    }

    private function renderArticles(): string
    {
        if ($this->documents === []) {
            return '<div class="empty-state">No custom extension README files were found next to this extension.</div>';
        }

        $articles = [];
        foreach ($this->documents as $document) {
            $notice = $document->truncated ? '<div class="notice">This README was truncated for backend display.</div>' : '';
            $articles[] = sprintf(
                '<article id="%s" data-readme-article data-readme-search="%s"><header><h2>%s</h2><p><code>%s</code> · %s</p></header>%s<div class="readme-body">%s</div></article>',
                $this->escapeAttribute($this->documentId($document)),
                $this->escapeAttribute($this->searchText($document)),
                $this->escape($document->title),
                $this->escape($document->extensionKey),
                $this->escape($document->relativePath),
                $notice,
                $this->renderReadme($document),
            );
        }

        return implode('', $articles);
    }

    private function renderReadme(ExtensionReadmeDocument $document): string
    {
        $html = (new MarkdownRenderer())->render($document->contents);
        $html = preg_replace_callback(
            '/<img\b[^>]*\bsrc="([^"]*)"[^>]*\balt="([^"]*)"[^>]*\/?\s*>/isu',
            function (array $match): string {
                $url = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($this->isDirectlyRenderableImage($url)) {
                    return $match[0];
                }

                $alt = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return sprintf(
                    '<span class="doc-ref doc-ref--image" title="%s">%s</span>',
                    $this->escapeAttribute('Package image reference: ' . $url),
                    $this->escape($alt !== '' ? $alt : $url),
                );
            },
            $html,
        );
        if (!is_string($html)) {
            return '';
        }
        $html = preg_replace_callback(
            '/<a\b[^>]*\bhref="([^"]*)"[^>]*>(.*?)<\/a>/isu',
            function (array $match) use ($document): string {
                $url = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (preg_match('~^https://~i', $url) === 1) {
                    return sprintf(
                        '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                        $this->escapeAttribute($url),
                        $match[2],
                    );
                }

                $target = $this->documentForReference($document, $url);
                if ($target instanceof ExtensionReadmeDocument) {
                    return sprintf(
                        '<a class="doc-ref doc-ref--available" href="#%s" title="%s">%s</a>',
                        $this->escapeAttribute($this->documentId($target)),
                        $this->escapeAttribute('Open ' . $target->relativePath . ' in this documentation browser'),
                        $match[2],
                    );
                }

                return sprintf(
                    '<span class="doc-ref" title="%s">%s</span>',
                    $this->escapeAttribute('Package reference: ' . $url),
                    $match[2],
                );
            },
            $html,
        );

        return is_string($html) ? $html : '';
    }

    private function isDirectlyRenderableImage(string $url): bool
    {
        return preg_match('~^https://~i', $url) === 1
            || preg_match('~^data:image/(?:png|gif|jpeg|webp);~i', $url) === 1;
    }

    private function documentForReference(ExtensionReadmeDocument $source, string $url): ?ExtensionReadmeDocument
    {
        if ($url === ''
            || str_starts_with($url, '#')
            || str_starts_with($url, '/')
            || str_starts_with($url, '\\')
            || preg_match('/^[a-z][a-z0-9+.-]*:/i', $url) === 1
        ) {
            return null;
        }
        $path = preg_split('/[?#]/', rawurldecode($url), 2)[0] ?? '';
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')) {
            return null;
        }
        $segments = [];
        $base = dirname($source->relativePath);
        foreach (explode('/', ($base === '.' ? '' : $base . '/') . $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                if ($segments === []) {
                    return null;
                }
                array_pop($segments);
                continue;
            }
            $segments[] = $segment;
        }
        $resolved = implode('/', $segments);
        foreach ($this->documents as $candidate) {
            if ($candidate->relativePath === $resolved) {
                return $candidate;
            }
        }

        return null;
    }

    private function renderScript(): string
    {
        if ($this->documents === []) {
            return '';
        }

        $nonce = $this->nonceAttribute($this->scriptNonce);

        return <<<HTML
<script{$nonce}>
(() => {
    const search = document.getElementById('readmeSearch');
    if (!search) {
        return;
    }

    const entries = Array.from(document.querySelectorAll('[data-readme-search]'));
    const emptyResults = document.querySelector('[data-readme-empty]');

    const applyFilter = () => {
        const query = search.value.trim().toLowerCase();
        let visibleArticles = 0;

        for (const entry of entries) {
            const searchable = (entry.getAttribute('data-readme-search') || '').toLowerCase();
            const visible = query === '' || searchable.includes(query);
            entry.hidden = !visible;

            if (visible && entry.hasAttribute('data-readme-article')) {
                visibleArticles += 1;
            }
        }

        if (emptyResults) {
            emptyResults.hidden = visibleArticles !== 0;
        }
    };

    search.addEventListener('input', applyFilter);
    applyFilter();
})();
</script>
HTML;
    }

    private function documentId(ExtensionReadmeDocument $document): string
    {
        return 'readme-' . preg_replace('/[^a-z0-9_-]+/i', '-', $document->extensionKey);
    }

    private function documentCountLabel(): string
    {
        $count = count($this->documents);

        return $count === 1 ? '1 README available' : $count . ' READMEs available';
    }

    private function searchText(ExtensionReadmeDocument $document): string
    {
        return implode(' ', [
            $document->extensionKey,
            $document->title,
            $document->relativePath,
            $document->contents,
        ]);
    }

    private function nonceAttribute(?string $nonce): string
    {
        if ($nonce === null || $nonce === '') {
            return '';
        }

        return sprintf(' nonce="%s"', $this->escapeAttribute($nonce));
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function escapeAttribute(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
