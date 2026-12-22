<?php

declare(strict_types=1);

namespace Typo3Fractal\Audit;

use JsonException;

final class AuditReportView
{
    /** @throws JsonException */
    public function render(AuditReport $report): string
    {
        $state = $report->toArray();
        $json = json_encode(
            $state,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
        );
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Scenario quality evidence</title><style>' . $this->styles() . '</style></head><body><header class="topbar"><div><p class="eyebrow">TYPO3 Fractal · optional evidence</p><h1>Scenario quality report</h1></div><span class="machine" data-status="' . self::escape($report->machineStatus()) . '">' . self::escape($report->machineStatus()) . '</span></header><main><section class="target" aria-labelledby="target-heading"><div><p class="eyebrow">Deterministic readiness target</p><h2 id="target-heading">' . self::escape($report->target->componentId) . '</h2><p>' . self::escape($report->target->scenarioId) . ' · ' . self::escape($report->target->profileId) . '</p></div><div class="privacy"><strong>' . self::escape($report->target->visibility) . ' preview</strong><span>Remote transmission is denied unless trusted policy explicitly permits it.</span><code>' . self::escape($report->target->readinessUrl) . '</code></div></section><section class="controls" aria-label="Audit result filters"><label for="auditKind">Evidence kind</label><select id="auditKind"><option value="">All evidence</option><option value="accessibility">Accessibility</option><option value="visual">Visual regression</option></select><span id="visibleResults"></span></section><div class="workspace"><section class="results" aria-labelledby="results-heading"><div class="section-heading"><div><p class="eyebrow">Adapter-scoped results</p><h2 id="results-heading">Normalized evidence</h2></div><span>Outside rendering</span></div><div id="auditResults"></div></section><aside><section class="panel"><p class="eyebrow">Machine contract</p><h2>Result summary</h2><dl id="auditSummary"></dl></section><section class="panel"><p class="eyebrow">Privacy boundary</p><h2>Execution policy</h2><p>Local and imported evidence is available without sending preview HTML anywhere. Remote adapters are unavailable by default; private previews need separate explicit consent.</p></section><section class="panel"><p class="eyebrow">Recovery</p><h2>Optional feature</h2><p>Disable audit adapters to keep rendering and imported evidence files unchanged.</p></section></aside></div></main><script type="application/json" id="auditReportState">' . $json . '</script><script>' . $this->script() . '</script></body></html>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function script(): string
    {
        return <<<'JS'
        (() => {
          const state = JSON.parse(document.getElementById('auditReportState').textContent);
          const filter = document.getElementById('auditKind');
          const host = document.getElementById('auditResults');
          const make = (name, text, className = '') => { const node = document.createElement(name); node.textContent = text; if (className) node.className = className; return node; };
          function render() {
            const results = state.results.filter(result => !filter.value || result.kind === filter.value);
            host.replaceChildren();
            results.forEach(result => {
              const card = document.createElement('article'); card.className = 'result'; card.dataset.kind = result.kind; card.dataset.status = result.status;
              const head = document.createElement('header'); head.append(make('div', `${result.kind} · ${result.source}`, 'meta'), make('h3', result.adapterId), make('span', result.status, 'status'));
              const body = document.createElement('div'); body.className = 'result-body';
              const findings = document.createElement('section'); findings.append(make('h4', `Findings · ${result.findings.length}`));
              if (!result.findings.length) findings.append(make('p', 'No normalized findings.', 'muted'));
              result.findings.forEach(finding => { const row = document.createElement('div'); row.className = 'finding'; row.dataset.suppressed = String(Boolean(finding.suppressedBy)); row.append(make('strong', finding.ruleId), make('span', finding.severity), make('p', finding.message), make('small', finding.suppressedBy ? `Suppressed by ${finding.suppressedBy}` : 'Active finding')); findings.append(row); });
              const evidence = document.createElement('section'); evidence.append(make('h4', 'Evidence details'));
              result.artifacts.forEach(artifact => { const row = document.createElement('div'); row.className = 'artifact'; row.append(make('strong', artifact.kind), make('span', `${artifact.width} × ${artifact.height}`), make('code', artifact.differenceRatio === null ? artifact.id : `${(artifact.differenceRatio * 100).toFixed(2)}% difference`)); evidence.append(row); });
              result.suppressions.forEach(suppression => { const row = document.createElement('div'); row.className = 'suppression'; row.append(make('strong', suppression.id), make('span', `Expires ${suppression.expiresOn}`), make('p', suppression.justification)); evidence.append(row); });
              result.diagnostics.forEach(diagnostic => { const row = document.createElement('div'); row.className = 'diagnostic'; row.append(make('strong', diagnostic.code), make('p', diagnostic.message), make('small', diagnostic.remediation || '')); evidence.append(row); });
              if (!result.artifacts.length && !result.suppressions.length && !result.diagnostics.length) evidence.append(make('p', 'No additional metadata.', 'muted'));
              body.append(findings, evidence); card.append(head, body); host.append(card);
            });
            document.getElementById('visibleResults').textContent = `${results.length} results`;
          }
          const summary = document.getElementById('auditSummary');
          const counts = {passed: 0, failed: 0, unavailable: 0}; state.results.forEach(result => counts[result.status]++);
          Object.entries(counts).forEach(([label, count]) => { const wrapper = document.createElement('div'); wrapper.append(make('dt', label), make('dd', String(count))); summary.append(wrapper); });
          filter.addEventListener('change', render); render();
          window.Typo3FractalAuditReport = { inspect: () => ({state, visible: host.childElementCount}) };
        })();
JS;
    }

    private function styles(): string
    {
        return <<<'CSS'
        :root{color-scheme:light;--ink:#15212b;--muted:#607080;--line:#d5dee4;--surface:#fff;--wash:#f3f6f7;--accent:#087f79;--accent-soft:#e6f5f3;--warn:#a15c00;--error:#a33b34;font:14px/1.45 Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}*{box-sizing:border-box}body{margin:0;background:var(--wash);color:var(--ink)}h1,h2,h3,h4,p{margin:0}.eyebrow{text-transform:uppercase;letter-spacing:.09em;color:var(--muted);font-size:.72rem;font-weight:750}.topbar{min-height:74px;padding:15px clamp(16px,3vw,42px);display:flex;justify-content:space-between;align-items:center;gap:20px;background:var(--surface);border-bottom:1px solid var(--line)}h1{font-size:1.5rem}h2{font-size:1rem}.machine,.status{padding:6px 9px;border-radius:999px;background:var(--accent-soft);color:var(--accent);font-weight:750}.machine[data-status="failed"],.result[data-status="failed"] .status{background:#fcecea;color:var(--error)}.machine[data-status="partial"],.result[data-status="unavailable"] .status{background:#fff4df;color:var(--warn)}main{max-width:1480px;margin:auto;padding:20px clamp(12px,2.5vw,34px) 44px}.target,.controls,.results,.panel{background:var(--surface);border:1px solid var(--line);border-radius:8px}.target{display:flex;justify-content:space-between;gap:24px;padding:14px;margin-bottom:12px}.target>div>p{color:var(--muted)}.privacy{max-width:620px;display:grid;grid-template-columns:auto 1fr;gap:2px 10px;align-items:center}.privacy strong{color:var(--warn)}.privacy span{color:var(--muted);font-size:.8rem}.privacy code{grid-column:1/-1;padding:5px;background:#f0f4f5;border-radius:4px;overflow-wrap:anywhere}.controls{display:flex;align-items:center;gap:10px;padding:11px;margin-bottom:14px}.controls label{font-weight:700;color:var(--muted);font-size:.78rem}.controls select{min-height:38px;padding:6px 30px 6px 9px;border:1px solid #b8c5cf;border-radius:6px;background:#fff;color:var(--ink);font:inherit}.controls span{margin-left:auto;color:var(--muted)}.workspace{display:grid;grid-template-columns:minmax(0,1.75fr) minmax(300px,.65fr);gap:14px;align-items:start}.results,.panel{padding:13px}.section-heading{display:flex;justify-content:space-between;align-items:end;margin-bottom:10px}.section-heading>span{color:var(--muted);font-size:.8rem}.result{border:1px solid var(--line);border-radius:7px;overflow:hidden}.result+.result{margin-top:9px}.result>header{display:grid;grid-template-columns:1fr auto;align-items:center;gap:2px 12px;padding:11px;background:#f8fafb}.result>header .meta{grid-column:1;font-size:.7rem;color:var(--muted);text-transform:uppercase}.result>header h3{grid-column:1;font-size:.95rem}.result>header .status{grid-column:2;grid-row:1/3}.result-body{display:grid;grid-template-columns:1fr 1fr;gap:12px;padding:11px}.result-body h4{margin-bottom:6px;font-size:.78rem;text-transform:uppercase;color:var(--muted)}.finding,.artifact,.suppression,.diagnostic{display:grid;grid-template-columns:1fr auto;gap:2px 8px;padding:7px 0;border-top:1px solid var(--line);font-size:.8rem}.finding p,.suppression p,.diagnostic p{grid-column:1/-1}.finding small,.diagnostic small{grid-column:1/-1;color:var(--muted)}.finding[data-suppressed="true"]{opacity:.7}.finding[data-suppressed="true"] small{color:var(--accent)}.artifact code{grid-column:1/-1;overflow-wrap:anywhere}.panel{margin-bottom:10px}.panel h2{margin:2px 0 8px}.panel p{color:var(--muted);font-size:.85rem}.panel dl{display:grid;grid-template-columns:repeat(3,1fr);gap:7px;margin:0}.panel dl div{padding:8px;background:#f1f5f6;border-radius:5px}.panel dt{font-size:.68rem;text-transform:uppercase;color:var(--muted)}.panel dd{margin:0;font-size:1.15rem;font-weight:750}.muted{color:var(--muted);font-size:.8rem}@media(max-width:930px){.workspace{grid-template-columns:1fr}}@media(max-width:650px){.topbar,.target{align-items:flex-start;flex-direction:column}.privacy{display:block}.privacy>*{display:block;margin-top:5px}.result-body{grid-template-columns:1fr}.controls{align-items:flex-start;flex-direction:column}.controls select{width:100%}.controls span{margin-left:0}}@media(prefers-reduced-motion:reduce){*{scroll-behavior:auto!important}}
CSS;
    }
}
