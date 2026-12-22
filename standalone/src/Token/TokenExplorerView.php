<?php

declare(strict_types=1);

namespace Typo3Fractal\Token;

use JsonException;

final class TokenExplorerView
{
    /** @throws JsonException */
    public function render(TokenExplorerResult $result): string
    {
        $state = $result->toArray();
        $themes = $result->themes();
        $comparisons = count($themes) >= 2
            ? (new TokenThemeComparator())->compare($result, $themes[0], $themes[1])
            : [];
        $state['comparison'] = [
            'leftTheme' => $themes[0] ?? null,
            'rightTheme' => $themes[1] ?? null,
            'entries' => $comparisons,
        ];
        $json = json_encode(
            $state,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
        );

        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Design token explorer</title><style>'
            . $this->styles()
            . '</style></head><body><header class="topbar"><div><p class="eyebrow">TYPO3 Fractal · standards-based evidence</p><h1>Design token explorer</h1></div><span class="evidence">Static usage · not exhaustive</span></header><main><section class="summary" aria-labelledby="summary-heading"><div><p class="eyebrow">Optional local sources</p><h2 id="summary-heading">Token inventory</h2></div><dl><div><dt>Tokens</dt><dd id="tokenCount">0</dd></div><div><dt>Themes</dt><dd>' . count($themes) . '</dd></div><div><dt>References</dt><dd>' . count($result->evidence()) . '</dd></div><div><dt>Diagnostics</dt><dd>' . count($result->diagnostics()) . '</dd></div></dl></section><section class="filters" aria-label="Token filters"><label>Theme<select id="themeFilter"><option value="">All themes</option></select></label><label>Group<select id="groupFilter"><option value="">All groups</option></select></label><label>Type<select id="typeFilter"><option value="">All types</option></select></label><label>Search<input id="tokenSearch" type="search" placeholder="Token ID" autocomplete="off"></label></section><div class="workspace"><section class="catalog" aria-labelledby="catalog-heading"><div class="section-heading"><div><p class="eyebrow">Source and resolution</p><h2 id="catalog-heading">Browsable tokens</h2></div><span id="visibleCount"></span></div><div id="tokenGrid" class="token-grid"></div></section><aside><section class="panel"><p class="eyebrow">Theme evidence</p><h2>Theme comparison</h2><p class="muted" id="comparisonSummary"></p><div id="comparisonGrid" class="comparison-grid"></div></section><section class="panel"><p class="eyebrow">Proven references</p><h2>Component usage</h2><p class="muted">Static matches only. Dynamic usage may exist.</p><div id="usageEvidence"></div></section><section class="panel"><p class="eyebrow">Alias and policy findings</p><h2>Diagnostics</h2><div id="tokenDiagnostics"></div></section></aside></div></main><script type="application/json" id="tokenExplorerState">' . $json . '</script><script>' . $this->script() . '</script></body></html>';
    }

    private function script(): string
    {
        return <<<'JS'
        (() => {
          const state = JSON.parse(document.getElementById('tokenExplorerState').textContent);
          const theme = document.getElementById('themeFilter');
          const group = document.getElementById('groupFilter');
          const type = document.getElementById('typeFilter');
          const search = document.getElementById('tokenSearch');
          const grid = document.getElementById('tokenGrid');
          const valueText = value => typeof value === 'string' ? value : JSON.stringify(value);
          const addOptions = (select, values) => values.forEach(value => { const option = document.createElement('option'); option.value = value; option.textContent = value || 'Ungrouped'; select.append(option); });
          addOptions(theme, state.themes);
          addOptions(group, [...new Set(state.tokens.map(token => token.group))].sort());
          addOptions(type, [...new Set(state.tokens.map(token => token.resolvedType || 'unresolved'))].sort());
          function renderTokens() {
            const query = search.value.trim().toLocaleLowerCase();
            const tokens = state.tokens.filter(token => (!theme.value || token.theme === theme.value)
              && (!group.value || token.group === group.value)
              && (!type.value || (token.resolvedType || 'unresolved') === type.value)
              && (!query || token.id.toLocaleLowerCase().includes(query)));
            grid.replaceChildren();
            for (const token of tokens) {
              const card = document.createElement('article'); card.className = 'token'; card.dataset.status = token.status;
              const heading = document.createElement('h3'); heading.textContent = token.id;
              const meta = document.createElement('p'); meta.className = 'meta'; meta.textContent = `${token.theme} · ${token.group || 'ungrouped'} · ${token.resolvedType || 'unresolved'}`;
              const preview = document.createElement('div'); preview.className = `preview preview-${token.preview.kind}`;
              if (token.preview.kind === 'color' && token.preview.cssValue) preview.style.setProperty('--token-preview', token.preview.cssValue);
              if (token.preview.kind === 'dimension' && token.preview.cssValue) preview.style.setProperty('--token-size', token.preview.cssValue);
              const sourceLabel = document.createElement('span'); sourceLabel.textContent = 'source';
              const source = document.createElement('code'); source.textContent = valueText(token.value);
              const resolvedLabel = document.createElement('span'); resolvedLabel.textContent = token.status;
              const resolved = document.createElement('code'); resolved.textContent = valueText(token.resolvedValue);
              card.append(heading, meta, preview, sourceLabel, source, resolvedLabel, resolved);
              grid.append(card);
            }
            document.getElementById('tokenCount').textContent = state.tokens.length;
            document.getElementById('visibleCount').textContent = `${tokens.length} visible`;
          }
          const comparison = state.comparison;
          document.getElementById('comparisonSummary').textContent = comparison.entries.length ? `${comparison.leftTheme} versus ${comparison.rightTheme}` : 'Add a second theme to compare values.';
          const comparisonGrid = document.getElementById('comparisonGrid');
          comparison.entries.filter(entry => entry.status !== 'same').slice(0, 12).forEach(entry => {
            const row = document.createElement('div'); row.className = 'comparison'; row.dataset.status = entry.status;
            const name = document.createElement('strong'); name.textContent = entry.id;
            const status = document.createElement('span'); status.textContent = entry.status;
            row.append(name, status); comparisonGrid.append(row);
          });
          const usage = document.getElementById('usageEvidence');
          if (!state.evidence.length) usage.textContent = 'No exact static references supplied.';
          state.evidence.forEach(item => { const row = document.createElement('div'); row.className = 'usage'; const token = document.createElement('strong'); token.textContent = item.tokenId; const component = document.createElement('span'); component.textContent = item.component; row.append(token, component); usage.append(row); });
          const diagnostics = document.getElementById('tokenDiagnostics');
          if (!state.diagnostics.length) diagnostics.textContent = 'No alias or policy findings.';
          state.diagnostics.forEach(item => { const row = document.createElement('div'); row.className = 'diagnostic'; const message = document.createElement('strong'); message.textContent = item.message; const detail = document.createElement('span'); detail.textContent = item.detail || item.remediation; row.append(message, detail); diagnostics.append(row); });
          [theme, group, type].forEach(control => control.addEventListener('change', renderTokens)); search.addEventListener('input', renderTokens);
          renderTokens();
          window.Typo3FractalTokenExplorer = { inspect: () => ({state, visible: grid.childElementCount}) };
        })();
JS;
    }

    private function styles(): string
    {
        return <<<'CSS'
        :root{color-scheme:light;--ink:#15212b;--muted:#61717d;--line:#d5dee4;--surface:#fff;--wash:#f3f6f7;--accent:#087f79;--accent-soft:#e6f5f3;--warn:#a15c00;--error:#a33b34;font:14px/1.45 Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}*{box-sizing:border-box}body{margin:0;background:var(--wash);color:var(--ink)}h1,h2,h3,p{margin:0}.eyebrow{text-transform:uppercase;letter-spacing:.09em;color:var(--muted);font-size:.72rem;font-weight:750}.topbar{min-height:74px;padding:15px clamp(16px,3vw,42px);display:flex;justify-content:space-between;align-items:center;gap:20px;background:var(--surface);border-bottom:1px solid var(--line)}h1{font-size:1.5rem}h2{font-size:1rem}.evidence{padding:7px 10px;border:1px solid #9bd2cc;border-radius:999px;background:var(--accent-soft);color:var(--accent);font-size:.8rem;font-weight:750}main{max-width:1500px;margin:auto;padding:20px clamp(12px,2.5vw,34px) 44px}.summary,.filters,.catalog,.panel{background:var(--surface);border:1px solid var(--line);border-radius:8px}.summary{display:flex;justify-content:space-between;gap:22px;padding:14px;margin-bottom:12px}.summary dl{display:flex;gap:24px;margin:0}.summary dl div{min-width:64px}.summary dt{font-size:.72rem;color:var(--muted);text-transform:uppercase}.summary dd{font-size:1.15rem;font-weight:750;margin:0}.filters{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;padding:12px;margin-bottom:14px}.filters label{font-size:.75rem;color:var(--muted);font-weight:700}.filters select,.filters input{display:block;width:100%;min-height:40px;margin-top:4px;padding:7px 10px;border:1px solid #b8c5cf;border-radius:6px;background:#fff;color:var(--ink);font:inherit}.workspace{display:grid;grid-template-columns:minmax(0,1.7fr) minmax(310px,.7fr);gap:14px;align-items:start}.catalog,.panel{padding:13px}.section-heading{display:flex;justify-content:space-between;align-items:end;margin-bottom:10px}.section-heading>span,.muted{color:var(--muted);font-size:.8rem}.token-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}.token{min-width:0;padding:11px;border:1px solid var(--line);border-radius:7px}.token[data-status="missing"],.token[data-status="cycle"]{border-color:#e1aaa5}.token h3{font-size:.88rem;overflow-wrap:anywhere}.meta{color:var(--muted);font-size:.72rem;overflow-wrap:anywhere}.token>span{display:block;margin-top:7px;color:var(--muted);font-size:.68rem;text-transform:uppercase}.token code{display:block;padding:5px;background:#f1f5f6;border-radius:4px;white-space:pre-wrap;overflow-wrap:anywhere;font-size:.75rem}.preview{height:34px;margin:8px 0;border-radius:5px;background:linear-gradient(135deg,#eef3f4,#dbe5e8)}.preview-color{background:linear-gradient(90deg,var(--token-preview),var(--token-preview))}.preview-dimension:after{content:"";display:block;width:min(100%,var(--token-size));height:100%;background:var(--accent);border-radius:4px}.panel{margin-bottom:10px}.panel h2{margin:2px 0 8px}.comparison,.usage,.diagnostic{display:flex;justify-content:space-between;gap:9px;padding:7px 0;border-top:1px solid var(--line);font-size:.78rem}.comparison strong,.usage strong,.diagnostic strong{overflow-wrap:anywhere}.comparison span,.usage span,.diagnostic span{color:var(--muted);text-align:right;overflow-wrap:anywhere}.comparison[data-status^="missing"] span{color:var(--warn)}.diagnostic{display:block}.diagnostic span{display:block;text-align:left}.panel>.muted{margin-bottom:7px}@media(max-width:1000px){.workspace{grid-template-columns:1fr}.token-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:650px){.topbar,.summary{align-items:flex-start;flex-direction:column}.summary dl{width:100%;display:grid;grid-template-columns:1fr 1fr;gap:10px}.filters{grid-template-columns:1fr 1fr}.token-grid{grid-template-columns:1fr}}@media(max-width:420px){.filters{grid-template-columns:1fr}.evidence{white-space:normal}}@media(prefers-reduced-motion:reduce){*{scroll-behavior:auto!important}}
CSS;
    }
}
