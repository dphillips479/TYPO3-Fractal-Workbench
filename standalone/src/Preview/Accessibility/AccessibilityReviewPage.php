<?php

declare(strict_types=1);

namespace Typo3Fractal\Preview\Accessibility;

use Typo3Fractal\Accessibility\AccessibilityEvidence;
use Typo3Fractal\Accessibility\AccessibilityWorkspace;
use Typo3Fractal\Preview\Localization\PreviewLabelCatalog;

final readonly class AccessibilityReviewPage
{
    public function __construct(
        private AccessibilityWorkspace $workspace,
        private string $developerPath,
        private string $workspacePath,
        private string $filter = 'all',
        private ?string $styleNonce = null,
        private PreviewLabelCatalog $labels = new PreviewLabelCatalog(),
    ) {}

    public function render(): string
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $filters = [];
        foreach ([
            'all' => 'review.accessibility.filter.all',
            'failed' => 'review.accessibility.filter.failed',
            'unreviewed' => 'review.accessibility.filter.unreviewed',
            'automated-only' => 'review.accessibility.filter.automatedOnly',
            'manually-confirmed' => 'review.accessibility.filter.manuallyConfirmed',
        ] as $id => $labelKey) {
            $filters[] = sprintf('<a%s href="%s">%s</a>', $id === $this->filter ? ' aria-current="page"' : '', $escape($this->filterPath($id)), $escape($this->labels->label($labelKey)));
        }
        $filtered = $this->workspace->filtered($this->filter);
        $byCategory = array_fill_keys(AccessibilityEvidence::CATEGORIES, []);
        foreach ($filtered as $evidence) {
            $byCategory[$evidence->category][] = $evidence;
        }
        $groups = [];
        if ($this->workspace->evidence === []) {
            $groups[] = '<section class="workspace-empty" aria-labelledby="accessibilityEmptyHeading"><h2 id="accessibilityEmptyHeading">' . $escape($this->labels->label('review.accessibility.empty.title')) . '</h2><p>' . $escape($this->labels->label('review.accessibility.empty.guidance')) . '</p></section>';
        } elseif ($filtered === []) {
            $groups[] = '<section class="workspace-empty"><p>' . $escape($this->labels->label('review.accessibility.empty.filter')) . '</p></section>';
        } else {
            foreach ($byCategory as $category => $items) {
                $cards = [];
                foreach ($items as $item) {
                    $categoryLabel = $this->categoryLabel($item->category);
                    $cards[] = sprintf(
                        '<article data-source="%s" data-status="%s"><div class="badges"><span>%s</span><span>%s</span><span>%s</span></div><h3>%s</h3><p class="technical-id"><span>%s</span> <code>%s</code></p><p>%s</p><dl><dt>%s</dt><dd>%s %s</dd><dt>%s</dt><dd>%s</dd><dt>%s</dt><dd>%s · %s · %s</dd><dt>%s</dt><dd>%s</dd></dl></article>',
                        $escape($item->source), $escape($item->status), $escape($item->source), $escape($item->status), $escape($item->qualifier),
                        $escape($this->labels->format('review.accessibility.evidenceTitle', ['category' => $categoryLabel])),
                        $escape($this->labels->label('review.accessibility.technicalId')), $escape($item->id),
                        $escape($item->observation),
                        $escape($this->labels->label('review.accessibility.tool')), $escape($item->tool), $escape($item->toolVersion),
                        $escape($this->labels->label('review.accessibility.browser')), $escape($item->browser),
                        $escape($this->labels->label('review.accessibility.exactTuple')), $escape($item->component), $escape($item->scenario), $escape($item->profile),
                        $escape($this->labels->label('review.accessibility.timestamp')), $escape($item->timestamp),
                    );
                }
                $groups[] = '<section><h2>' . $escape($this->categoryLabel($category)) . '</h2>' . ($cards === [] ? '<p class="empty">' . $escape($this->labels->label('review.accessibility.empty.category')) . '</p>' : '<div class="cards">' . implode('', $cards) . '</div>') . '</section>';
            }
        }
        $nonce = $this->styleNonce === null ? '' : ' nonce="' . $escape($this->styleNonce) . '"';
        $title = $escape($this->labels->label('review.accessibility.title'));

        return '<!doctype html><html lang="' . $escape($this->labels->languageTag) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $title . '</title><style' . $nonce . '>' . $this->styles() . '</style></head><body><header><strong>TYPO3 Fractal</strong><h1>' . $title . '</h1><a href="' . $escape($this->developerPath) . '">' . $escape($this->labels->label('review.common.developerView')) . '</a></header><aside class="limit" role="note"><strong>' . $escape($this->labels->label('review.accessibility.limitationTitle')) . '</strong> ' . $escape($this->labels->label('review.accessibility.limitationBody')) . '</aside><nav class="filters" aria-label="' . $escape($this->labels->label('review.accessibility.filters')) . '">' . implode('', $filters) . '</nav><main>' . implode('', $groups) . '</main></body></html>';
    }

    private function categoryLabel(string $category): string
    {
        $suffix = $category === 'screen-reader' ? 'screenReader' : $category;

        return ucwords($this->labels->label('review.accessibility.category.' . $suffix));
    }

    private function filterPath(string $filter): string
    {
        $separator = str_contains($this->workspacePath, '?') ? '&' : '?';

        return $this->workspacePath . $separator . 'filter=' . rawurlencode($filter);
    }

    private function styles(): string
    {
        return ':root{font:15px system-ui,sans-serif;color:#17212b;background:#f5f7f8}*{box-sizing:border-box}body{margin:0}header{display:flex;gap:16px;align-items:center;padding:16px 24px;background:#fff;border-bottom:1px solid #d8dee4}header h1{margin:0;font-size:1rem;font-weight:400}header a{margin-left:auto;color:#075f58}.limit{padding:14px 24px;background:#fff7db;border-bottom:1px solid #ecd98e}.filters{display:flex;gap:8px;overflow:auto;padding:16px 24px}.filters a{padding:9px 12px;border:1px solid #cfd7de;border-radius:6px;color:#26323d;text-decoration:none;white-space:nowrap}.filters a[aria-current=page]{color:#fff;background:#0f766e}main{display:grid;gap:24px;padding:0 24px 32px}h2{text-transform:capitalize}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px}article{padding:16px;border:1px solid #d8dee4;border-radius:8px;background:#fff}.badges{display:flex;gap:6px;flex-wrap:wrap}.badges span{padding:3px 6px;border-radius:4px;background:#e7f4f1;font-size:.75rem}.technical-id{color:#61707d;font-size:.82rem}.technical-id code{word-break:break-word}.workspace-empty{max-width:720px;padding:24px;border:1px solid #d8dee4;border-radius:8px;background:#fff}.workspace-empty h2{margin-top:0;text-transform:none}.workspace-empty p:last-child{margin-bottom:0}dl{display:grid;grid-template-columns:max-content 1fr;gap:4px 9px;font-size:.85rem}dt{font-weight:700}dd{margin:0}.empty{color:#61707d}@media(max-width:560px){header{flex-wrap:wrap}header a{margin-left:0}dl{grid-template-columns:1fr}}@media(prefers-reduced-motion:reduce){*{scroll-behavior:auto!important}}';
    }
}
