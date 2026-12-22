<?php

declare(strict_types=1);

namespace Typo3Fractal\Review;

use JsonException;

final class ReviewAppView
{
    /** @throws JsonException */
    public function render(ReviewCatalogue $catalogue): string
    {
        $state = json_encode(
            $catalogue,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
        );

        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta http-equiv="Content-Security-Policy" content="default-src &#x27;self&#x27;; script-src &#x27;unsafe-inline&#x27;; style-src &#x27;unsafe-inline&#x27;; img-src &#x27;self&#x27; data:; frame-src &#x27;self&#x27;; connect-src &#x27;none&#x27;; object-src &#x27;none&#x27;; form-action &#x27;none&#x27;; base-uri &#x27;none&#x27;"><title>'
            . self::escape($catalogue->title)
            . '</title><style>' . $this->styles() . '</style></head><body><header class="topbar"><div><p class="eyebrow">TYPO3 Fractal · static review</p><h1>'
            . self::escape($catalogue->title)
            . '</h1></div><div class="top-actions"><span>Read-only artifact</span><a href="review-report.json" download>Download report</a></div></header><main><aside class="catalogue" aria-labelledby="catalogue-heading"><div class="catalogue-head"><div><p class="eyebrow">Exported catalogue</p><h2 id="catalogue-heading">Components</h2></div><span id="componentCount"></span></div><label for="componentSearch">Search components</label><input id="componentSearch" type="search" autocomplete="off" placeholder="Name, ID, library"><nav id="componentNavigation" aria-label="Review components"></nav></aside><section class="review" aria-live="polite"><div class="selection"><div><p class="eyebrow">Exact exported state</p><h2 id="componentHeading">Select a component</h2><p id="componentSummary"></p></div><div class="selectors"><label for="scenarioSelect">Scenario<select id="scenarioSelect"></select></label><label for="themeSelect">Theme<select id="themeSelect"></select></label><label for="viewportSelect">Viewport<select id="viewportSelect"></select></label></div><p class="selection-status" id="selectionStatus"></p></div><div class="stage"><div class="frame-shell" id="frameShell"><iframe id="reviewFrame" title="Component preview" sandbox loading="eager"></iframe></div></div><div class="facts"><section class="panel"><p class="eyebrow">Public API</p><h3>Contract</h3><dl id="contractPanel"></dl></section><section class="panel"><p class="eyebrow">Maturity</p><h3>Lifecycle</h3><dl id="lifecyclePanel"></dl></section><section class="panel"><p class="eyebrow">Optional evidence</p><h3>Quality</h3><dl id="qualityPanel"></dl></section><section class="panel"><p class="eyebrow">Reproducibility</p><h3>Provenance</h3><dl id="provenancePanel"></dl></section></div></section></main><script type="application/json" id="reviewState">'
            . $state . '</script><script>' . $this->script() . '</script></body></html>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function script(): string
    {
        return <<<'JS'
        (() => {
          'use strict';
          const state = JSON.parse(document.getElementById('reviewState').textContent);
          const navigation = document.getElementById('componentNavigation');
          const search = document.getElementById('componentSearch');
          const selects = {
            scenario: document.getElementById('scenarioSelect'),
            theme: document.getElementById('themeSelect'),
            viewport: document.getElementById('viewportSelect'),
          };
          const frame = document.getElementById('reviewFrame');
          let selected = state.components[0] || null;
          const text = (node, value) => { node.textContent = value == null ? 'Not declared' : String(value); };
          const values = (component, key) => [...new Set(component.previews.map(preview => preview[key]))].sort();
          const fill = (select, items, preferred) => {
            select.replaceChildren(...items.map(value => { const option = document.createElement('option'); option.value = value; option.textContent = value; return option; }));
            if (items.includes(preferred)) select.value = preferred;
          };
          const flatten = (value, prefix = '', output = []) => {
            if (value && typeof value === 'object' && !Array.isArray(value)) {
              Object.keys(value).sort().forEach(key => flatten(value[key], prefix ? `${prefix}.${key}` : key, output));
            } else output.push([prefix, Array.isArray(value) ? value.join(', ') : value]);
            return output;
          };
          const facts = (id, data) => {
            const host = document.getElementById(id); host.replaceChildren();
            const entries = flatten(data);
            if (!entries.length) { const row = document.createElement('div'); row.append(Object.assign(document.createElement('dt'), {textContent: 'Status'}), Object.assign(document.createElement('dd'), {textContent: 'Not supplied'})); host.append(row); return; }
            entries.forEach(([key, value]) => { const row = document.createElement('div'); const dt = document.createElement('dt'); const dd = document.createElement('dd'); text(dt, key); text(dd, value); row.append(dt, dd); host.append(row); });
          };
          function selectPreview() {
            if (!selected) return;
            const preview = selected.previews.find(item => item.scenario === selects.scenario.value && item.theme === selects.theme.value && item.viewport === selects.viewport.value);
            const status = document.getElementById('selectionStatus');
            if (!preview) { frame.removeAttribute('src'); frame.hidden = true; text(status, 'That exact scenario, theme, and viewport was not exported. No fallback is shown.'); status.dataset.status = 'unavailable'; return; }
            frame.hidden = false; frame.src = preview.path; frame.title = `${selected.label} · ${preview.scenario} · ${preview.theme} · ${preview.viewport}`;
            document.getElementById('frameShell').dataset.viewport = preview.viewport;
            text(status, `${preview.profile} · exact exported preview · ${preview.digest.slice(0, 18)}…`); status.dataset.status = 'ready';
          }
          function selectComponent(component) {
            selected = component; text(document.getElementById('componentHeading'), component.label); text(document.getElementById('componentSummary'), `${component.id} · ${component.library} · ${component.summary}`);
            fill(selects.scenario, values(component, 'scenario'), component.previews[0].scenario); fill(selects.theme, values(component, 'theme'), component.previews[0].theme); fill(selects.viewport, values(component, 'viewport'), component.previews[0].viewport);
            facts('contractPanel', component.contract); facts('lifecyclePanel', component.lifecycle); facts('qualityPanel', component.quality); facts('provenancePanel', {...state.provenance, ...component.provenance});
            navigation.querySelectorAll('button').forEach(button => { button.setAttribute('aria-current', String(button.dataset.id === component.id)); }); selectPreview();
          }
          function renderNavigation() {
            const query = search.value.trim().toLowerCase(); const matches = state.components.filter(component => `${component.label} ${component.id} ${component.library}`.toLowerCase().includes(query)); navigation.replaceChildren();
            matches.forEach(component => { const button = document.createElement('button'); button.type = 'button'; button.dataset.id = component.id; const name = document.createElement('strong'); const meta = document.createElement('span'); text(name, component.label); text(meta, `${component.library} · ${component.previews.length} previews`); button.append(name, meta); button.addEventListener('click', () => selectComponent(component)); navigation.append(button); });
            text(document.getElementById('componentCount'), `${matches.length} of ${state.componentCount}`);
          }
          search.addEventListener('input', renderNavigation); Object.values(selects).forEach(select => select.addEventListener('change', selectPreview)); renderNavigation(); if (selected) selectComponent(selected);
          window.Typo3FractalReview = {inspect: () => ({state, selected: selected?.id || null, frame: frame.getAttribute('src'), status: document.getElementById('selectionStatus').dataset.status})};
        })();
JS;
    }

    private function styles(): string
    {
        return <<<'CSS'
        :root{color-scheme:light;--ink:#15212b;--muted:#607080;--line:#d5dee4;--surface:#fff;--wash:#f3f6f7;--accent:#087f79;--accent-soft:#e6f5f3;--warn:#9a5b00;font:14px/1.45 Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}*{box-sizing:border-box}body{margin:0;background:var(--wash);color:var(--ink)}h1,h2,h3,p{margin:0}.eyebrow{text-transform:uppercase;letter-spacing:.09em;color:var(--muted);font-size:.7rem;font-weight:760}.topbar{min-height:72px;padding:14px clamp(16px,3vw,38px);display:flex;align-items:center;justify-content:space-between;gap:20px;background:var(--surface);border-bottom:1px solid var(--line)}h1{font-size:1.45rem}h2{font-size:1.05rem}.top-actions{display:flex;align-items:center;gap:12px}.top-actions span{color:var(--muted)}.top-actions a{padding:8px 11px;border-radius:6px;background:var(--accent);color:#fff;font-weight:740;text-decoration:none}main{display:grid;grid-template-columns:280px minmax(0,1fr);max-width:1600px;margin:auto;min-height:calc(100vh - 73px)}.catalogue{padding:16px 13px;border-right:1px solid var(--line);background:var(--surface)}.catalogue-head{display:flex;justify-content:space-between;align-items:end;margin-bottom:12px}.catalogue-head span{color:var(--muted);font-size:.78rem}.catalogue label{display:block;color:var(--muted);font-size:.75rem;font-weight:700;margin-bottom:4px}.catalogue input{width:100%;min-height:40px;padding:8px;border:1px solid #b7c5ce;border-radius:6px;font:inherit}.catalogue nav{display:grid;gap:5px;margin-top:10px}.catalogue button{display:grid;gap:2px;width:100%;padding:9px;text-align:left;border:1px solid transparent;border-radius:6px;background:transparent;color:inherit;font:inherit;cursor:pointer}.catalogue button:hover,.catalogue button[aria-current="true"]{background:var(--accent-soft);border-color:#b8ddd9}.catalogue button span{font-size:.72rem;color:var(--muted)}.review{min-width:0;padding:16px clamp(12px,2.2vw,28px) 42px}.selection,.stage,.panel{background:var(--surface);border:1px solid var(--line);border-radius:8px}.selection{display:grid;grid-template-columns:minmax(220px,1fr) auto;gap:12px 20px;padding:13px;margin-bottom:12px}.selection>div>p:last-child{color:var(--muted);font-size:.8rem;margin-top:3px}.selectors{display:flex;gap:8px}.selectors label{display:grid;gap:3px;color:var(--muted);font-size:.7rem;font-weight:700}.selectors select{min-width:120px;min-height:38px;padding:6px;border:1px solid #b7c5ce;border-radius:6px;background:#fff;color:var(--ink);font:inherit}.selection-status{grid-column:1/-1;padding-top:8px;border-top:1px solid var(--line);font-size:.78rem;color:var(--accent)}.selection-status[data-status="unavailable"]{color:var(--warn)}.stage{display:grid;place-items:center;min-height:420px;padding:18px;background:#e9eef0;overflow:auto}.frame-shell{width:min(100%,1200px);height:520px;transition:width .15s ease}.frame-shell[data-viewport="mobile"]{width:min(100%,390px)}.frame-shell[data-viewport="tablet"]{width:min(100%,768px)}iframe{width:100%;height:100%;border:1px solid #b4c1c9;border-radius:6px;background:#fff}.facts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-top:12px}.panel{padding:12px;min-width:0}.panel h3{font-size:.9rem;margin:2px 0 8px}.panel dl{margin:0}.panel dl div{display:grid;grid-template-columns:minmax(80px,.7fr) minmax(0,1fr);gap:8px;padding:5px 0;border-top:1px solid var(--line)}.panel dt{color:var(--muted);font-size:.72rem;overflow-wrap:anywhere}.panel dd{margin:0;font-size:.75rem;font-weight:650;overflow-wrap:anywhere}@media(max-width:1050px){main{grid-template-columns:230px minmax(0,1fr)}.facts{grid-template-columns:1fr 1fr}.selection{grid-template-columns:1fr}.selectors{flex-wrap:wrap}}@media(max-width:680px){.topbar{align-items:flex-start;flex-direction:column}.top-actions{width:100%;justify-content:space-between}main{display:block}.catalogue{border-right:0;border-bottom:1px solid var(--line)}.catalogue nav{max-height:180px;overflow:auto}.review{padding:12px}.selectors{display:grid;grid-template-columns:1fr}.selectors select{width:100%}.facts{grid-template-columns:1fr}.stage{min-height:300px;padding:8px}.frame-shell{height:430px}}@media(prefers-reduced-motion:reduce){.frame-shell{transition:none}}
CSS;
    }
}
