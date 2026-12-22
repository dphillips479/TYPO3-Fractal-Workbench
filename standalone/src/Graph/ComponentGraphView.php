<?php

declare(strict_types=1);

namespace Typo3Fractal\Graph;

use JsonException;

final class ComponentGraphView
{
    /** @throws JsonException */
    public function render(ComponentGraph $graph): string
    {
        $state = $graph->toArray();
        $summary = $state['coverage'];
        $cards = '';
        foreach ($graph->nodes() as $node) {
            $dependencies = $graph->dependenciesOf($node->id);
            $dependants = $graph->dependantsOf($node->id);
            $impact = $graph->impactOf($node->id);
            $status = $node->lifecycle?->status ?? 'unclassified';
            $cards .= sprintf(
                '<article class="component-card" data-component="%s"><div class="component-heading"><div><p class="eyebrow">%s</p><h3>%s</h3></div><span class="status status-%s">%s</span></div><dl><div><dt>Dependencies</dt><dd>%s</dd></div><div><dt>Dependants</dt><dd>%s</dd></div><div><dt>Scenarios</dt><dd>%s</dd></div><div><dt>Change impact</dt><dd>%s</dd></div></dl></article>',
                self::escape($node->id),
                self::escape($node->id),
                self::escape($node->label),
                self::escape($status),
                self::escape($status),
                $this->identifierList($dependencies, 'None'),
                $this->identifierList($dependants, 'None'),
                $this->identifierList($node->scenarioIds, 'No scenarios'),
                $this->identifierList($impact['components'], 'No component dependants'),
            );
        }
        $edgeRows = '';
        foreach ($graph->edges() as $edge) {
            $edgeRows .= sprintf(
                '<tr><td><code>%s</code></td><td><span aria-hidden="true">→</span><span class="sr-only">depends on</span></td><td><code>%s</code></td><td><span class="edge-type">%s</span>%s</td><td>%s</td></tr>',
                self::escape($edge->source),
                self::escape($edge->target),
                self::escape($edge->type),
                $edge->crossLibrary() ? '<span class="boundary">cross-library</span>' : '',
                $this->identifierList($edge->scenarioIds, '—'),
            );
        }
        $unresolved = $this->recordsList(
            $state['unresolved'],
            static fn (array $item): string => sprintf(
                '<code>%s</code> → <code>%s</code> <span class="edge-type">%s</span>',
                self::escape($item['source']),
                self::escape($item['target']),
                self::escape($item['type']),
            ),
            'No unresolved references.',
        );
        $cycles = $this->recordsList(
            $state['cycles'],
            fn (array $cycle): string => $this->identifierList($cycle, ''),
            'No composition cycles.',
        );
        $usage = $this->recordsList(
            $state['usage']['evidence'],
            static fn (array $item): string => sprintf(
                '<strong>%s</strong> — %s <span class="evidence">%s · %s evidence</span>',
                self::escape($item['component']),
                self::escape($item['summary']),
                self::escape($item['scope']),
                self::escape($item['confidence']),
            ),
            'No optional consumer usage evidence was supplied.',
        );
        $json = json_encode(
            $state,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
        );

        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Component graph</title><style>'
            . $this->styles()
            . '</style></head><body><header class="topbar"><div><p class="eyebrow">TYPO3 Fractal · static analysis</p><h1>Component graph</h1></div><div class="qualifier"><span class="dot"></span><strong>Evidence, not exhaustive runtime usage</strong></div></header><main><section class="summary" aria-label="Graph summary">'
            . $this->metric('Components', (string)$summary['components'])
            . $this->metric('Relationships', (string)(count($state['edges'])))
            . $this->metric('Scenario covered', (string)$summary['scenarioCoveredRelationships'])
            . $this->metric('Cross-library', (string)$summary['crossLibraryRelationships'])
            . $this->metric('Unresolved', (string)count($state['unresolved']))
            . $this->metric('Cycles', (string)count($state['cycles']))
            . '</section><div class="layout"><section aria-labelledby="components-heading"><div class="section-heading"><div><p class="eyebrow">Catalogue</p><h2 id="components-heading">Components and impact</h2></div><span>' . count($state['nodes']) . ' qualified nodes</span></div><div class="component-grid">'
            . $cards
            . '</div></section><aside aria-label="Graph findings"><section class="finding"><p class="eyebrow">Coverage</p><h2>Scenario gaps</h2>'
            . $this->identifierList($summary['withoutScenarios'], 'Every component has scenario coverage.')
            . '</section><section class="finding"><p class="eyebrow">Inventory</p><h2>Unreferenced</h2>'
            . $this->identifierList($state['inventory']['unreferenced'], 'No unreferenced components.')
            . '</section><section class="finding"><p class="eyebrow">Migration</p><h2>Deprecated usage</h2>'
            . $this->identifierList($state['inventory']['deprecatedUsage'], 'No referenced deprecated components.')
            . '</section><section class="finding"><p class="eyebrow">Integrity</p><h2>Cycles</h2>' . $cycles
            . '</section><section class="finding"><p class="eyebrow">Integrity</p><h2>Unresolved</h2>' . $unresolved
            . '</section><section class="finding"><p class="eyebrow">Optional adapters</p><h2>Usage evidence</h2><p class="qualification">Static evidence is explicitly non-exhaustive.</p>' . $usage
            . '</section></aside></div><section class="relationships" aria-labelledby="relationships-heading"><div class="section-heading"><div><p class="eyebrow">Composition</p><h2 id="relationships-heading">Relationship evidence</h2></div><span>Template, scenario-only, replacement, and cross-library boundaries</span></div><div class="table-wrap"><table><thead><tr><th>Source</th><th></th><th>Target</th><th>Evidence</th><th>Scenarios</th></tr></thead><tbody>'
            . $edgeRows
            . '</tbody></table></div></section><details class="machine"><summary>Machine-readable graph schema v1</summary><pre><code>' . self::escape(json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) . '</code></pre></details></main><script type="application/json" id="componentGraphState">'
            . $json
            . '</script></body></html>';
    }

    private function metric(string $label, string $value): string
    {
        return sprintf('<div class="metric"><strong>%s</strong><span>%s</span></div>', self::escape($value), self::escape($label));
    }

    /** @param list<string> $identifiers */
    private function identifierList(array $identifiers, string $empty): string
    {
        if ($identifiers === []) {
            return '<span class="empty">' . self::escape($empty) . '</span>';
        }

        return '<ul class="identifier-list"><li>' . implode('</li><li>', array_map(
            static fn (string $identifier): string => '<code>' . self::escape($identifier) . '</code>',
            $identifiers,
        )) . '</li></ul>';
    }

    /** @param list<array<mixed>> $records */
    private function recordsList(array $records, callable $render, string $empty): string
    {
        if ($records === []) {
            return '<p class="empty">' . self::escape($empty) . '</p>';
        }

        return '<ul class="records"><li>' . implode('</li><li>', array_map($render, $records)) . '</li></ul>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function styles(): string
    {
        return <<<'CSS'
        :root{color-scheme:light;--ink:#15212b;--muted:#607080;--line:#d6dee5;--surface:#fff;--wash:#f4f7f8;--accent:#087f79;--accent-soft:#e5f5f2;--danger:#b42318;--warning:#a15c00;font:14px/1.45 Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}*{box-sizing:border-box}body{margin:0;background:var(--wash);color:var(--ink)}.topbar{min-height:76px;padding:16px clamp(16px,3vw,42px);background:var(--surface);border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:24px;position:sticky;top:0;z-index:2}h1,h2,h3,p{margin:0}h1{font-size:1.55rem;letter-spacing:-.02em}h2{font-size:1rem}h3{font-size:1rem}.eyebrow{text-transform:uppercase;letter-spacing:.09em;color:var(--muted);font-size:.72rem;font-weight:750}.qualifier{display:flex;align-items:center;gap:8px;padding:8px 12px;background:var(--accent-soft);border:1px solid #b8ded9;border-radius:8px;font-size:.82rem}.dot{width:8px;height:8px;background:var(--accent);border-radius:50%}main{max-width:1600px;margin:auto;padding:20px clamp(12px,2.5vw,34px) 48px}.summary{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px;margin-bottom:20px}.metric{background:var(--surface);border:1px solid var(--line);border-radius:8px;padding:13px}.metric strong{display:block;font-size:1.35rem}.metric span{color:var(--muted);font-size:.78rem}.layout{display:grid;grid-template-columns:minmax(0,2fr) minmax(280px,.72fr);gap:18px;align-items:start}.section-heading{display:flex;justify-content:space-between;gap:18px;align-items:end;margin-bottom:10px}.section-heading>span{color:var(--muted);font-size:.8rem}.component-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.component-card,.finding,.relationships,.machine{background:var(--surface);border:1px solid var(--line);border-radius:8px}.component-card{padding:14px;min-width:0}.component-heading{display:flex;align-items:start;justify-content:space-between;gap:12px;margin-bottom:12px}.status,.edge-type,.boundary,.evidence{display:inline-flex;align-items:center;padding:2px 6px;border-radius:999px;border:1px solid var(--line);font-size:.7rem;font-weight:700;color:var(--muted);white-space:nowrap}.status-deprecated,.status-removed{color:var(--danger);border-color:#e9aaa3;background:#fff6f5}.status-ready{color:var(--accent);border-color:#9bd2cc;background:var(--accent-soft)}dl{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:0}dl>div{min-width:0}dt{color:var(--muted);font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em}dd{margin:3px 0 0}.identifier-list,.records{list-style:none;padding:0;margin:4px 0 0;display:grid;gap:4px}.identifier-list code,.records code{overflow-wrap:anywhere}.empty,.qualification{color:var(--muted);font-size:.82rem}.finding{padding:13px;margin-bottom:10px}.finding h2{margin:2px 0 7px}.records li{padding-top:5px;border-top:1px solid var(--line)}.boundary{margin-left:5px;color:var(--warning);border-color:#ebc78f;background:#fff9ec}.evidence{display:flex;width:max-content;margin-top:4px}.relationships{margin-top:18px;padding:14px}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:720px}th,td{text-align:left;padding:9px 8px;border-top:1px solid var(--line);vertical-align:top}th{color:var(--muted);font-size:.72rem;text-transform:uppercase;letter-spacing:.05em}.machine{margin-top:12px;padding:0 14px}.machine summary{cursor:pointer;padding:13px;font-weight:700}.machine pre{max-height:420px;overflow:auto;background:#111b22;color:#e7f4f2;padding:14px;border-radius:6px;font-size:.75rem}.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}@media(max-width:980px){.summary{grid-template-columns:repeat(3,minmax(0,1fr))}.layout{grid-template-columns:1fr}.component-grid{grid-template-columns:1fr 1fr}}@media(max-width:620px){.topbar{position:static;align-items:flex-start;flex-direction:column;gap:10px}.qualifier{width:100%}main{padding-top:14px}.summary{grid-template-columns:repeat(2,minmax(0,1fr))}.component-grid{grid-template-columns:1fr}.section-heading{align-items:start;flex-direction:column;gap:4px}dl{grid-template-columns:1fr}.relationships{padding:12px}.metric{padding:10px}}@media(prefers-reduced-motion:reduce){*{scroll-behavior:auto!important}}
CSS;
    }
}
