<?php

declare(strict_types=1);

namespace Typo3Fractal\Profile;

use JsonException;

final class ProfileMatrixView
{
    /** @throws JsonException */
    public function render(ProfileMatrixResult $matrix): string
    {
        $state = $matrix->toArray();
        $options = '';
        foreach ($matrix->entries() as $entry) {
            $options .= sprintf(
                '<option value="%s">%s · %s</option>',
                self::escape($entry->id),
                self::escape($entry->label),
                self::escape($entry->readiness()),
            );
        }
        $json = json_encode(
            $state,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
        );

        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Scenario profile matrix</title><style>'
            . $this->styles()
            . '</style></head><body><header class="topbar"><div><p class="eyebrow">TYPO3 Fractal · presentation evidence</p><h1>Scenario profile matrix</h1></div><span class="scenario">Scenario <code>' . self::escape($matrix->scenarioId) . '</code></span></header><main><section class="controls" aria-labelledby="selection-heading"><div><p class="eyebrow">Reusable combination</p><h2 id="selection-heading">Preview selection</h2></div><label for="profileEntry">Profile combination</label><select id="profileEntry">' . $options . '</select><span class="readiness" id="profileReadiness"></span></section><div class="layout"><section class="stage" aria-labelledby="preview-heading"><div class="section-heading"><div><p class="eyebrow">Applied environment</p><h2 id="preview-heading">Capability-qualified preview</h2></div><span id="viewportSummary">Intrinsic viewport</span></div><div class="preview-shell"><article class="preview-frame" id="profilePreview"><p class="sample-kicker">Deterministic scenario arguments</p><h3 id="sampleLabel">Preview sample</h3><p id="sampleCopy">This neutral sample demonstrates content length, direction, theme, motion, locale, state, network, and media intent.</p><button type="button" id="sampleButton">Example action</button></article></div></section><aside><section class="panel"><p class="eyebrow">Intent versus application</p><h2>Environment dimensions</h2><div class="dimension-grid" id="dimensionGrid"></div></section><section class="panel"><p class="eyebrow">Capability diagnostics</p><h2 id="diagnosticHeading">Unsupported intent</h2><div id="profileDiagnostics"></div></section><section class="panel"><p class="eyebrow">Resolved context</p><h2>Scenario arguments</h2><pre id="profileArguments"></pre></section></aside></div><section class="capabilities"><p class="eyebrow">Declared integration support</p><h2>Profile capabilities</h2><ul>'
            . implode('', array_map(static fn (string $capability): string => '<li><code>' . self::escape($capability) . '</code></li>', $matrix->capabilities->ids()))
            . '</ul></section></main><script type="application/json" id="profileMatrixState">' . $json . '</script><script>' . $this->script() . '</script></body></html>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function script(): string
    {
        return <<<'JS'
        (() => {
          const state = JSON.parse(document.getElementById('profileMatrixState').textContent);
          const select = document.getElementById('profileEntry');
          const preview = document.getElementById('profilePreview');
          const dimensions = document.getElementById('dimensionGrid');
          const diagnostics = document.getElementById('profileDiagnostics');
          const readiness = document.getElementById('profileReadiness');
          const argumentsOutput = document.getElementById('profileArguments');
          const sampleLabel = document.getElementById('sampleLabel');
          const sampleCopy = document.getElementById('sampleCopy');
          const viewportSummary = document.getElementById('viewportSummary');
          const dimensionNames = ['viewport','theme','state','motion','direction','locale','textExpansion','content','network','media'];
          const copy = {
            empty: '',
            minimal: 'Short content.',
            typical: 'This neutral sample demonstrates reusable presentation profiles.',
            long: 'This deliberately expanded neutral content demonstrates how a component responds when labels and supporting copy need substantially more room than the typical scenario.',
            maximum: 'Maximum-content evidence repeats a bounded neutral phrase. Maximum-content evidence repeats a bounded neutral phrase. Maximum-content evidence repeats a bounded neutral phrase.'
          };
          function text(value) { return value === null || value === undefined ? 'not requested' : (typeof value === 'object' ? JSON.stringify(value) : String(value)); }
          function render() {
            const entry = state.entries.find(candidate => candidate.id === select.value) || state.entries[0];
            if (!entry) return;
            readiness.textContent = entry.readiness;
            readiness.dataset.readiness = entry.readiness;
            for (const name of dimensionNames) delete preview.dataset[name];
            preview.removeAttribute('dir');
            preview.removeAttribute('lang');
            preview.style.removeProperty('--profile-width');
            for (const [name, value] of Object.entries(entry.applied)) {
              if (name === 'viewport') {
                preview.dataset.viewport = value.name;
                preview.style.setProperty('--profile-width', value.width + 'px');
                viewportSummary.textContent = value.name + ' · ' + value.width + ' × ' + value.height;
                continue;
              }
              preview.dataset[name] = String(value);
              if (name === 'direction') preview.dir = value;
              if (name === 'locale') preview.lang = value;
            }
            if (!entry.applied.viewport) viewportSummary.textContent = 'Intrinsic viewport';
            dimensions.replaceChildren();
            for (const name of dimensionNames) {
              if (!(name in entry.intent)) continue;
              const item = document.createElement('div');
              item.className = 'dimension';
              const applied = name in entry.applied;
              item.dataset.applied = String(applied);
              const title = document.createElement('strong');
              title.textContent = name;
              const value = document.createElement('span');
              value.textContent = text(entry.intent[name]);
              const status = document.createElement('small');
              status.textContent = applied ? 'applied' : 'intent only';
              item.append(title, value, status);
              dimensions.append(item);
            }
            diagnostics.replaceChildren();
            if (entry.diagnostics.length === 0) {
              const empty = document.createElement('p');
              empty.className = 'empty';
              empty.textContent = 'Every requested dimension is supported.';
              diagnostics.append(empty);
            } else {
              const list = document.createElement('ul');
              for (const diagnostic of entry.diagnostics) {
                const item = document.createElement('li');
                const message = document.createElement('strong');
                message.textContent = diagnostic.message;
                const detail = document.createElement('span');
                detail.textContent = diagnostic.detail + ' ' + diagnostic.remediation;
                item.append(message, detail);
                list.append(item);
              }
              diagnostics.append(list);
            }
            argumentsOutput.textContent = JSON.stringify(entry.arguments, null, 2);
            sampleLabel.textContent = typeof entry.arguments.label === 'string' ? entry.arguments.label : 'Preview sample';
            sampleCopy.textContent = copy[entry.applied.content] ?? copy.typical;
            document.getElementById('sampleButton').disabled = entry.arguments.disabled === true;
          }
          select.addEventListener('change', render);
          render();
          window.Typo3FractalProfileMatrix = { inspect: () => ({selectedId: select.value, state}) };
        })();
JS;
    }

    private function styles(): string
    {
        return <<<'CSS'
        :root{color-scheme:light;--ink:#15212b;--muted:#607080;--line:#d6dee5;--surface:#fff;--wash:#f3f6f7;--accent:#087f79;--accent-soft:#e6f5f3;--warning:#a15c00;font:14px/1.45 Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}*{box-sizing:border-box}body{margin:0;background:var(--wash);color:var(--ink)}h1,h2,h3,p{margin:0}.eyebrow{text-transform:uppercase;letter-spacing:.09em;color:var(--muted);font-size:.72rem;font-weight:750}.topbar{min-height:74px;padding:15px clamp(16px,3vw,42px);display:flex;justify-content:space-between;align-items:center;gap:20px;background:var(--surface);border-bottom:1px solid var(--line)}h1{font-size:1.5rem}h2{font-size:1rem}.scenario{padding:7px 10px;border:1px solid var(--line);border-radius:7px}main{max-width:1500px;margin:auto;padding:20px clamp(12px,2.5vw,34px) 44px}.controls{display:grid;grid-template-columns:1fr auto minmax(230px,340px) auto;gap:12px;align-items:end;background:var(--surface);border:1px solid var(--line);border-radius:8px;padding:14px;margin-bottom:16px}.controls label{font-size:.78rem;font-weight:700;color:var(--muted)}select{min-height:40px;border:1px solid #b8c5cf;border-radius:6px;padding:7px 34px 7px 10px;background:var(--surface);color:var(--ink);font:inherit}.readiness{min-width:64px;padding:5px 8px;border:1px solid #9bd2cc;border-radius:999px;background:var(--accent-soft);color:var(--accent);font-weight:750;text-align:center}.readiness[data-readiness="partial"]{color:var(--warning);border-color:#ebc78f;background:#fff9ec}.layout{display:grid;grid-template-columns:minmax(0,1.75fr) minmax(320px,.75fr);gap:16px;align-items:start}.stage,.panel,.capabilities{background:var(--surface);border:1px solid var(--line);border-radius:8px}.stage{padding:14px}.section-heading{display:flex;justify-content:space-between;align-items:end;gap:16px;margin-bottom:10px}.section-heading>span{color:var(--muted);font-size:.8rem}.preview-shell{min-height:500px;background:#e8edef;padding:18px;overflow:auto;display:flex;align-items:flex-start;justify-content:center;border-radius:6px}.preview-frame{width:min(100%,var(--profile-width,100%));min-height:300px;padding:clamp(18px,5vw,54px);background:#fff;color:#15212b;border:1px solid #cfd9df;border-radius:8px;overflow-wrap:anywhere}.preview-frame[data-theme="dark"]{background:#172229;color:#f3f8f7}.preview-frame[data-theme="high-contrast"]{background:#000;color:#fff;border:4px solid #ff0}.preview-frame[data-motion="reduced"] *{animation:none!important;transition:none!important}.preview-frame h3{font-size:clamp(1.5rem,5vw,3.2rem);margin:10px 0}.preview-frame p{max-width:64ch}.sample-kicker{text-transform:uppercase;letter-spacing:.08em;font-size:.72rem;font-weight:750;color:var(--accent)}.preview-frame button{margin-top:22px;min-height:42px;padding:8px 14px;border:0;border-radius:6px;background:var(--accent);color:#fff;font-weight:750}.panel{padding:13px;margin-bottom:10px}.panel h2{margin:2px 0 9px}.dimension-grid{display:grid;grid-template-columns:1fr 1fr;gap:7px}.dimension{border:1px solid var(--line);border-radius:6px;padding:8px;min-width:0}.dimension strong,.dimension span,.dimension small{display:block;overflow-wrap:anywhere}.dimension strong{font-size:.72rem;text-transform:uppercase;color:var(--muted)}.dimension small{color:var(--accent);font-weight:700}.dimension[data-applied="false"]{border-color:#ebc78f;background:#fff9ec}.dimension[data-applied="false"] small{color:var(--warning)}#profileDiagnostics ul{margin:0;padding-left:18px}#profileDiagnostics li+li{margin-top:8px}#profileDiagnostics span{display:block;color:var(--muted);font-size:.8rem}pre{margin:0;padding:10px;max-height:230px;overflow:auto;background:#111b22;color:#e7f4f2;border-radius:6px;font-size:.78rem}.empty{color:var(--muted)}.capabilities{margin-top:12px;padding:13px}.capabilities ul{display:flex;flex-wrap:wrap;gap:6px;list-style:none;padding:0;margin:9px 0 0}.capabilities li{padding:4px 7px;background:var(--accent-soft);border-radius:5px}@media(max-width:900px){.controls{grid-template-columns:1fr 1fr}.layout{grid-template-columns:1fr}.preview-shell{min-height:380px}}@media(max-width:560px){.topbar{align-items:flex-start;flex-direction:column}.controls{grid-template-columns:1fr;align-items:start}.controls select{width:100%}.layout{display:block}.preview-shell{padding:10px;min-height:330px}.preview-frame{padding:20px}.dimension-grid{grid-template-columns:1fr}.section-heading{align-items:start;flex-direction:column;gap:4px}}@media(prefers-reduced-motion:reduce){*{scroll-behavior:auto!important}}
CSS;
    }
}
