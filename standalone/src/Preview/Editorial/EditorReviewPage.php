<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Editorial;

use Typo3Fractal\Preview\ComponentPreviewRenderer;
use Typo3Fractal\Preview\Localization\PreviewLabelCatalog;

final readonly class EditorReviewPage
{
    public function __construct(
        private ComponentPreviewRenderer $renderer,
        private string $developerPath,
        private string $editorPath,
        private ?string $selectedComponent = null,
        private EditorialGuidanceRepository $guidance = new EditorialGuidanceRepository(),
        private ?string $styleNonce = null,
        private PreviewLabelCatalog $labels = new PreviewLabelCatalog(),
    ) {}

    public function render(): string
    {
        $components = $this->renderer->components();
        $selected = null;
        foreach ($components as $component) {
            if ($component->identifier === $this->selectedComponent) {
                $selected = $component;
                break;
            }
        }
        $selected ??= $components[0] ?? null;
        $navigation = [];
        foreach ($components as $component) {
            $navigation[] = sprintf(
                '<a%s href="%s">%s</a>',
                $component === $selected ? ' aria-current="page"' : '',
                $this->escape($this->withComponent($component->identifier)),
                $this->escape($component->displayName),
            );
        }
        $content = '<p class="empty">' . $this->escape($this->labels->label('review.editor.empty')) . '</p>';
        if ($selected !== null) {
            $editorial = $this->guidance->forComponent($selected, new EditorialGuidance($this->labels->label('review.editor.noGuidance')));
            $variants = [];
            foreach ($components as $candidate) {
                if ($candidate->componentIdentifier() === $selected->componentIdentifier()) {
                    $variants[] = $candidate->variantDisplayName ?? $this->labels->label('review.editor.defaultVariant');
                }
            }
            $content = sprintf(
                '<article><p class="eyebrow">%s</p><h1>%s</h1>%s<p class="purpose">%s</p><section><h2>%s</h2>%s</section>%s%s%s<div class="guidance-grid">%s%s%s</div><aside><strong>%s</strong><p>%s</p></aside></article>',
                $this->escape($this->labels->label('review.editor.kicker')),
                $this->escape($selected->componentDisplayName()),
                $editorial->contentElementLabel !== null ? '<p class="content-element">' . $this->escape($this->labels->format('review.editor.contentElement', ['label' => $editorial->contentElementLabel])) . '</p>' : '',
                $this->escape($editorial->purpose),
                $this->escape($this->labels->label('review.editor.variants')),
                $this->list($variants, $this->labels->label('review.editor.noVariants')),
                $this->examples($this->labels->label('review.editor.recommended'), $editorial->recommended),
                $this->examples($this->labels->label('review.editor.problematic'), $editorial->problematic),
                $editorial->contentLength === null && $editorial->images === null && $editorial->accessibility === null ? '<p class="optional">' . $this->escape($this->labels->label('review.editor.noAdditionalGuidance')) . '</p>' : '',
                $this->guidanceCard($this->labels->label('review.editor.contentLength'), $editorial->contentLength),
                $this->guidanceCard($this->labels->label('review.editor.images'), $editorial->images),
                $this->guidanceCard($this->labels->label('review.editor.accessibility'), $editorial->accessibility),
                $this->escape($this->labels->label('review.editor.previewBoundary')),
                $editorial->approvedPreviewData
                    ? $this->escape($this->labels->label('review.editor.approvedPreviewData'))
                    : $this->escape($this->labels->label('review.editor.unapprovedPreviewData')),
            );
        }
        $nonce = $this->styleNonce === null ? '' : ' nonce="' . $this->escape($this->styleNonce) . '"';
        $title = $this->escape($this->labels->label('review.editor.title'));

        return '<!doctype html><html lang="' . $this->escape($this->labels->languageTag) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $title . '</title><style' . $nonce . '>' . $this->styles() . '</style></head><body><header><strong>TYPO3 Fractal</strong><span>' . $title . '</span><a href="' . $this->escape($this->developerPath) . '">' . $this->escape($this->labels->label('review.common.developerView')) . '</a></header><div class="boundary" role="status">' . $this->escape($this->labels->label('review.editor.boundary')) . '</div><main><nav aria-label="' . $this->escape($this->labels->label('review.editor.components')) . '">' . implode('', $navigation) . '</nav>' . $content . '</main></body></html>';
    }

    private function withComponent(string $identifier): string
    {
        $separator = str_contains($this->editorPath, '?') ? '&' : '?';

        return $this->editorPath . $separator . 'component=' . rawurlencode($identifier);
    }

    /** @param list<string> $items */
    private function list(array $items, string $empty): string
    {
        return $items === [] ? '<p class="optional">' . $this->escape($empty) . '</p>' : '<ul>' . implode('', array_map(fn (string $item): string => '<li>' . $this->escape($item) . '</li>', $items)) . '</ul>';
    }

    /** @param list<string> $items */
    private function examples(string $title, array $items): string
    {
        return $items === [] ? '' : '<section><h2>' . $this->escape($title) . '</h2>' . $this->list($items, '') . '</section>';
    }

    private function guidanceCard(string $title, ?string $value): string
    {
        return $value === null ? '' : '<section class="card"><h2>' . $this->escape($title) . '</h2><p>' . $this->escape($value) . '</p></section>';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function styles(): string
    {
        return ':root{font:16px system-ui,sans-serif;color:#17212b;background:#f5f7f8}*{box-sizing:border-box}body{margin:0}header{display:flex;gap:16px;align-items:center;padding:16px 24px;background:#fff;border-bottom:1px solid #d8dee4}header a{margin-left:auto;color:#075f58}.boundary{padding:10px 24px;color:#4b5563;background:#e8f5f2;border-bottom:1px solid #b9ddd7}main{display:grid;grid-template-columns:minmax(220px,280px) minmax(0,760px);gap:32px;padding:28px;justify-content:center}nav{display:grid;align-content:start;gap:4px}nav a{padding:10px 12px;border-radius:6px;color:#26323d;text-decoration:none}nav a[aria-current=page]{font-weight:700;color:#075f58;background:#dff3ef}article{padding:28px;border:1px solid #d8dee4;border-radius:10px;background:#fff}h1{font-size:2rem}h2{font-size:1rem;margin-top:24px}.eyebrow{font-size:.75rem;text-transform:uppercase;color:#61707d}.purpose{font-size:1.15rem;line-height:1.6}.content-element,.optional{color:#61707d}.guidance-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}.card,aside{padding:14px;border-radius:7px;background:#f5f7f8}aside{margin-top:24px;border-left:4px solid #0f766e}@media(max-width:720px){main{grid-template-columns:1fr;padding:16px}header{flex-wrap:wrap}header a{margin-left:0}}';
    }
}
