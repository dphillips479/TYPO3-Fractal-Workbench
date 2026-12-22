<?php

declare(strict_types=1);

namespace Typo3Fractal\Dashboard;

final readonly class DashboardPanelView
{
    public function buttonMarkup(): string
    {
        return '<button class="secondary-button dashboard-trigger" type="button" id="dashboardButton" aria-expanded="false" aria-controls="capabilityDashboard">Status</button>';
    }

    public function filterMarkup(): string
    {
        return <<<'HTML'
<div class="workspace-filters" aria-label="Workspace filters">
    <label><span>Library</span><select id="libraryFilter"><option value="workspace">All libraries</option></select></label>
    <label><span>Category</span><select id="categoryFilter"><option value="all">All categories</option></select></label>
    <label><span>Status</span><select id="lifecycleFilter"><option value="all">Any lifecycle status</option></select></label>
    <label><span>Tag</span><select id="tagFilter"><option value="all">Any tag</option></select></label>
</div>
HTML;
    }

    public function panelMarkup(): string
    {
        return <<<'HTML'
<section class="dashboard-panel" id="capabilityDashboard" role="dialog" aria-modal="true" aria-labelledby="dashboardHeading" hidden>
    <div class="dashboard-shell">
        <header class="dashboard-header">
            <div>
                <p class="dashboard-kicker">Runtime and workspace</p>
                <h2 id="dashboardHeading">What is working in this setup?</h2>
                <p class="dashboard-intro">Inspect public compatibility, component health, configured libraries, adapters, and the latest local results.</p>
            </div>
            <button class="secondary-button dashboard-close" type="button" id="dashboardCloseButton">Close</button>
        </header>

        <div class="dashboard-summary" id="dashboardHealth" aria-label="Component health"></div>

        <div class="dashboard-layout">
            <section class="dashboard-section dashboard-section-runtime" aria-labelledby="dashboardRuntimeHeading">
                <div class="dashboard-section-heading">
                    <div><p class="dashboard-kicker">Environment</p><h3 id="dashboardRuntimeHeading">Runtime compatibility</h3></div>
                    <span class="dashboard-state" id="dashboardRuntimeState"></span>
                </div>
                <dl class="dashboard-definition-list" id="dashboardVersions"></dl>
            </section>

            <section class="dashboard-section" aria-labelledby="dashboardWorkspaceHeading">
                <div class="dashboard-section-heading">
                    <div><p class="dashboard-kicker">Collections</p><h3 id="dashboardWorkspaceHeading">Libraries and namespaces</h3></div>
                    <span class="dashboard-state" id="dashboardLibraryCount"></span>
                </div>
                <div id="dashboardLibraries"></div>
            </section>

            <section class="dashboard-section" aria-labelledby="dashboardCapabilityHeading">
                <div class="dashboard-section-heading">
                    <div><p class="dashboard-kicker">Feature contract</p><h3 id="dashboardCapabilityHeading">Capabilities</h3></div>
                </div>
                <div class="dashboard-status-list" id="dashboardCapabilities"></div>
            </section>

            <section class="dashboard-section" aria-labelledby="dashboardAdapterHeading">
                <div class="dashboard-section-heading">
                    <div><p class="dashboard-kicker">Integration plan</p><h3 id="dashboardAdapterHeading">Adapters and provenance</h3></div>
                </div>
                <div class="dashboard-status-list" id="dashboardAdapters"></div>
                <div class="dashboard-status-list" id="dashboardAdapterResolution" aria-label="Adapter resolution"></div>
                <dl class="dashboard-provenance" id="dashboardProvenance"></dl>
            </section>

            <section class="dashboard-section" aria-labelledby="dashboardAssetHeading">
                <div class="dashboard-section-heading">
                    <div><p class="dashboard-kicker">Preview delivery</p><h3 id="dashboardAssetHeading">Assets and ViewHelpers</h3></div>
                    <span class="dashboard-state" id="dashboardAssetState"></span>
                </div>
                <div class="dashboard-split-list">
                    <div><h4>Resolved assets</h4><ul class="dashboard-plain-list" id="dashboardAssets"></ul></div>
                    <div><h4>ViewHelper namespaces</h4><dl class="dashboard-provenance" id="dashboardViewHelpers"></dl></div>
                </div>
            </section>

            <section class="dashboard-section" aria-labelledby="dashboardCollisionHeading">
                <div class="dashboard-section-heading">
                    <div><p class="dashboard-kicker">Composition</p><h3 id="dashboardCollisionHeading">Dependencies and collisions</h3></div>
                </div>
                <div class="dashboard-status-list" id="dashboardCollisions"></div>
            </section>
        </div>

        <section class="dashboard-actions" aria-labelledby="dashboardActionsHeading">
            <div>
                <p class="dashboard-kicker">Scoped operations</p>
                <h3 id="dashboardActionsHeading">Validate a library or export the selected component</h3>
                <p>Choose a configured library for validation. Export sends only the selected component and its current context to the configured endpoint.</p>
            </div>
            <div class="dashboard-action-controls">
                <label for="dashboardScope">Validation scope</label>
                <select id="dashboardScope"></select>
                <button class="secondary-button" type="button" id="dashboardValidateButton">Validate scope</button>
                <button class="primary-button" type="button" id="dashboardExportButton">Export selected component</button>
            </div>
            <div class="dashboard-results" id="dashboardResults" aria-live="polite"></div>
        </section>

        <details class="dashboard-json">
            <summary>Redacted JSON for CI and support</summary>
            <p>The same schema-v1 data shown above. Private paths, credentials, factories, backend users, and request state are excluded.</p>
            <pre id="dashboardJson"></pre>
        </details>
    </div>
</section>
HTML;
    }

    public function styles(): string
    {
        return <<<'CSS'
        .workspace-filters {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
            padding: 0 12px 12px;
            border-bottom: 1px solid var(--border);
        }

        .workspace-filters label {
            display: grid;
            gap: 4px;
            min-width: 0;
            color: var(--muted);
            font-size: 11px;
            font-weight: 700;
        }

        .workspace-filters select,
        .dashboard-action-controls select {
            width: 100%;
            min-height: 40px;
            padding: 0 30px 0 10px;
            border: 1px solid var(--border);
            border-radius: 6px;
            color: var(--text);
            background: var(--surface);
        }

        .component-button {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .namespace-badge {
            flex: 0 0 auto;
            padding: 2px 5px;
            border: 1px solid var(--border);
            border-radius: 4px;
            color: var(--muted);
            background: var(--surface-soft);
            font: 600 10px/1.2 ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }

        .component-button-badges {
            display: inline-flex;
            align-items: center;
            justify-content: flex-end;
            gap: 4px;
        }

        .lifecycle-badge {
            flex: 0 0 auto;
            padding: 2px 5px;
            border: 1px solid var(--border);
            border-radius: 999px;
            color: var(--muted);
            background: var(--surface-soft);
            font-size: 10px;
            font-weight: 750;
            line-height: 1.2;
            text-transform: capitalize;
        }

        .lifecycle-badge[data-status="deprecated"],
        .lifecycle-badge[data-status="removed"] {
            border-color: color-mix(in srgb, var(--danger) 55%, var(--border));
            color: var(--danger);
        }

        .dashboard-component-lifecycle {
            display: block;
            margin-top: 3px;
            color: var(--muted);
            line-height: 1.45;
        }

        .dashboard-panel {
            position: fixed;
            z-index: 30;
            inset: 0;
            overflow: auto;
            color: var(--text);
            background: var(--surface-soft);
        }

        .dashboard-panel[hidden] {
            display: none;
        }

        .dashboard-shell {
            width: min(1180px, calc(100% - 40px));
            margin: 0 auto;
            padding: 32px 0 48px;
        }

        .dashboard-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 32px;
            padding-bottom: 24px;
        }

        .dashboard-header h2 {
            max-width: 760px;
            margin: 3px 0 8px;
            font-size: clamp(24px, 3vw, 34px);
            line-height: 1.15;
            letter-spacing: -0.025em;
        }

        .dashboard-intro,
        .dashboard-actions p,
        .dashboard-json p {
            max-width: 720px;
            margin: 0;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.55;
        }

        .dashboard-kicker {
            margin: 0;
            color: var(--accent-text);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        .dashboard-close {
            min-width: 80px;
            min-height: 44px;
        }

        .dashboard-summary {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            border: 1px solid var(--border);
            border-radius: 10px;
            background: var(--surface);
            box-shadow: var(--shadow);
        }

        .dashboard-metric {
            min-width: 0;
            padding: 18px 20px;
        }

        .dashboard-metric + .dashboard-metric {
            border-left: 1px solid var(--border);
        }

        .dashboard-metric strong,
        .dashboard-metric span {
            display: block;
        }

        .dashboard-metric strong {
            font-size: 24px;
            line-height: 1.1;
        }

        .dashboard-metric span {
            margin-top: 5px;
            color: var(--muted);
            font-size: 12px;
        }

        .dashboard-layout {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
            margin-top: 16px;
        }

        .dashboard-section,
        .dashboard-actions,
        .dashboard-json {
            min-width: 0;
            padding: 20px;
            border: 1px solid var(--border);
            border-radius: 10px;
            background: var(--surface);
        }

        .dashboard-section-heading {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 16px;
        }

        .dashboard-section h3,
        .dashboard-actions h3 {
            margin: 3px 0 0;
            font-size: 18px;
            line-height: 1.25;
        }

        .dashboard-section h4 {
            margin: 0 0 8px;
            font-size: 13px;
        }

        .dashboard-state,
        .dashboard-status {
            display: inline-flex;
            align-items: center;
            min-height: 24px;
            padding: 3px 7px;
            border-radius: 5px;
            color: var(--muted);
            background: var(--surface-strong);
            font-size: 11px;
            font-weight: 700;
        }

        .dashboard-status[data-state="available"],
        .dashboard-status[data-state="valid"],
        .dashboard-status[data-state="success"] {
            color: var(--accent-text);
            background: var(--accent-soft);
        }

        .dashboard-status[data-state="unavailable"],
        .dashboard-status[data-state="invalid"],
        .dashboard-status[data-state="error"] {
            color: var(--danger);
            background: color-mix(in srgb, var(--danger) 10%, transparent);
        }

        .dashboard-definition-list,
        .dashboard-provenance {
            display: grid;
            grid-template-columns: minmax(110px, auto) minmax(0, 1fr);
            gap: 8px 16px;
            margin: 0;
        }

        .dashboard-definition-list dt,
        .dashboard-provenance dt {
            color: var(--muted);
        }

        .dashboard-definition-list dd,
        .dashboard-provenance dd {
            min-width: 0;
            margin: 0;
            overflow-wrap: anywhere;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }

        .dashboard-library + .dashboard-library,
        .dashboard-status-item + .dashboard-status-item {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid var(--border);
        }

        .dashboard-library summary {
            display: flex;
            align-items: center;
            gap: 8px;
            min-height: 36px;
            cursor: pointer;
        }

        .dashboard-library-name {
            flex: 1 1 auto;
            font-weight: 750;
        }

        .dashboard-library-body {
            padding: 8px 0 4px 20px;
        }

        .dashboard-library-body p {
            margin: 0 0 8px;
            color: var(--muted);
        }

        .dashboard-plain-list {
            margin: 0;
            padding-left: 18px;
        }

        .dashboard-plain-list li + li {
            margin-top: 5px;
        }

        .dashboard-status-item {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 4px 12px;
            align-items: start;
        }

        .dashboard-status-item strong {
            overflow-wrap: anywhere;
        }

        .dashboard-status-item p {
            grid-column: 1 / -1;
            margin: 0;
            color: var(--muted);
            line-height: 1.45;
        }

        .dashboard-split-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .dashboard-actions {
            display: grid;
            grid-template-columns: minmax(240px, 1fr) minmax(320px, 1fr);
            gap: 16px 32px;
            margin-top: 16px;
        }

        .dashboard-action-controls {
            display: grid;
            grid-template-columns: minmax(120px, 1fr) auto auto;
            gap: 8px;
            align-items: end;
        }

        .dashboard-action-controls label {
            grid-column: 1 / -1;
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
        }

        .dashboard-action-controls button {
            min-height: 44px;
            white-space: nowrap;
        }

        .dashboard-results {
            grid-column: 1 / -1;
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .dashboard-result {
            padding: 12px;
            border: 1px solid var(--border);
            border-radius: 7px;
            background: var(--surface-soft);
        }

        .dashboard-result strong,
        .dashboard-result span {
            display: block;
        }

        .dashboard-result span {
            margin-top: 4px;
            color: var(--muted);
            line-height: 1.45;
        }

        .dashboard-json {
            margin-top: 16px;
        }

        .dashboard-json summary {
            min-height: 32px;
            font-weight: 750;
            cursor: pointer;
        }

        .dashboard-json pre {
            max-height: 420px;
            margin: 16px 0 0;
            padding: 16px;
            overflow: auto;
            border-radius: 7px;
            color: var(--text);
            background: var(--surface-strong);
            font: 12px/1.55 ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }

        @media (max-width: 760px) {
            .dashboard-shell {
                width: min(100% - 24px, 640px);
                padding: 16px 0 32px;
            }

            .dashboard-header,
            .dashboard-actions {
                grid-template-columns: 1fr;
            }

            .dashboard-header {
                gap: 16px;
            }

            .dashboard-close {
                align-self: flex-start;
            }

            .dashboard-summary,
            .dashboard-layout,
            .dashboard-results,
            .dashboard-split-list {
                grid-template-columns: 1fr;
            }

            .dashboard-metric + .dashboard-metric {
                border-top: 1px solid var(--border);
                border-left: 0;
            }

            .dashboard-action-controls {
                grid-template-columns: 1fr;
            }

            .workspace-filters {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 420px) {
            .dashboard-section,
            .dashboard-actions,
            .dashboard-json {
                padding: 16px;
            }

            .dashboard-definition-list,
            .dashboard-provenance {
                grid-template-columns: 1fr;
                gap: 3px;
            }

            .dashboard-definition-list dd,
            .dashboard-provenance dd {
                margin-bottom: 8px;
            }
        }
CSS;
    }

    public function script(): string
    {
        return <<<'JS'
            const dashboardData = state.dashboard;
            const dashboardPanel = document.getElementById('capabilityDashboard');
            const dashboardButton = document.getElementById('dashboardButton');
            const dashboardCloseButton = document.getElementById('dashboardCloseButton');
            const dashboardScope = document.getElementById('dashboardScope');
            const dashboardResults = document.getElementById('dashboardResults');
            const dashboardJson = document.getElementById('dashboardJson');
            const dashboardValidateButton = document.getElementById('dashboardValidateButton');
            const dashboardExportButton = document.getElementById('dashboardExportButton');
            const libraryFilter = document.getElementById('libraryFilter');
            const categoryFilter = document.getElementById('categoryFilter');
            const lifecycleFilter = document.getElementById('lifecycleFilter');
            const tagFilter = document.getElementById('tagFilter');
            let dashboardReturnFocus = null;
            let dashboardSession = 0;
            dashboardExportButton.disabled = !dashboardData.runtime.exportAvailable || !state.exportPath || !currentIdentifier;
            if (dashboardExportButton.disabled) {
                dashboardExportButton.title = uiLabel('dashboard.exportUnavailable');
            }

            function dashboardElement(tagName, className = '', text = '') {
                const element = document.createElement(tagName);
                if (className) element.className = className;
                if (text !== '') element.textContent = text;
                return element;
            }

            function dashboardStatus(text, stateName) {
                const statusElement = dashboardElement('span', 'dashboard-status', text);
                statusElement.dataset.state = stateName;
                return statusElement;
            }

            function appendDefinition(list, term, description) {
                list.append(
                    dashboardElement('dt', '', term),
                    dashboardElement('dd', '', String(description))
                );
            }

            function titleCase(value) {
                return String(value)
                    .replace(/([a-z])([A-Z])/g, '$1 $2')
                    .replace(/[._-]+/g, ' ')
                    .replace(/^./, (character) => character.toUpperCase());
            }

            function renderDashboardHealth() {
                const container = document.getElementById('dashboardHealth');
                clearElement(container);
                for (const [key, label] of Object.entries({
                    total: 'Total components',
                    valid: 'Valid',
                    degraded: 'Degraded',
                    invalid: 'Invalid'
                })) {
                    const metric = dashboardElement('div', 'dashboard-metric');
                    metric.dataset.health = key;
                    metric.append(
                        dashboardElement('strong', '', String(dashboardData.health[key])),
                        dashboardElement('span', '', label)
                    );
                    container.append(metric);
                }
            }

            function renderDashboardVersions() {
                const list = document.getElementById('dashboardVersions');
                clearElement(list);
                for (const [name, label] of Object.entries({fractal: 'Fractal', php: 'PHP', fluid: 'Fluid', typo3: 'TYPO3'})) {
                    appendDefinition(list, label, dashboardData.versions[name]);
                }
                appendDefinition(list, 'Renderer', dashboardData.runtime.renderer);
                appendDefinition(list, 'Security mode', dashboardData.runtime.securityMode);
                const runtimeState = document.getElementById('dashboardRuntimeState');
                runtimeState.textContent = dashboardData.runtime.securityMode === 'interactive'
                    ? 'Interactive development mode'
                    : 'Static default mode';
            }

            function renderDashboardLibraries() {
                const container = document.getElementById('dashboardLibraries');
                clearElement(container);
                document.getElementById('dashboardLibraryCount').textContent = dashboardData.workspace.libraries.length === 1
                    ? '1 library'
                    : dashboardData.workspace.libraries.length + ' libraries';
                for (const library of dashboardData.workspace.libraries) {
                    const details = dashboardElement('details', 'dashboard-library');
                    const summary = dashboardElement('summary');
                    summary.append(
                        dashboardElement('span', 'namespace-badge', library.alias),
                        dashboardElement('span', 'dashboard-library-name', library.label),
                        dashboardStatus(String(library.health.total), library.health.invalid > 0 ? 'invalid' : 'valid')
                    );
                    const body = dashboardElement('div', 'dashboard-library-body');
                    body.append(dashboardElement(
                        'p',
                        '',
                        (library.version ? 'Version ' + library.version + '. ' : '')
                            + library.health.valid + ' valid, '
                            + library.health.degraded + ' degraded, '
                            + library.health.invalid + ' invalid.'
                    ));
                    const components = dashboardElement('ul', 'dashboard-plain-list');
                    for (const component of library.components) {
                        const item = dashboardElement('li');
                        const label = component.label + ' (' + component.status + ', ' + titleCase(component.supportState) + ')';
                        item.append(document.createTextNode(label));
                        if (component.dependencies.length > 0) {
                            item.append(document.createTextNode(' depends on ' + component.dependencies.join(', ')));
                        }
                        if (component.lifecycle) {
                            const lifecycle = component.lifecycle;
                            const details = [
                                'lifecycle ' + lifecycle.status,
                                lifecycle.owner ? 'owner ' + lifecycle.owner : '',
                                'accessibility ' + lifecycle.accessibility,
                                lifecycle.replacement ? 'replacement ' + lifecycle.replacement : '',
                                lifecycle.themes.length ? 'themes ' + lifecycle.themes.join(', ') : '',
                                lifecycle.viewports.length ? 'viewports ' + lifecycle.viewports.join(', ') : '',
                                lifecycle.tags.length ? 'tags ' + lifecycle.tags.join(', ') : ''
                            ].filter(Boolean).join(' · ');
                            item.append(dashboardElement('small', 'dashboard-component-lifecycle', details));
                        }
                        components.append(item);
                    }
                    if (library.components.length === 0) {
                        components.append(dashboardElement('li', '', 'No valid components are currently available.'));
                    }
                    body.append(components);
                    details.append(summary, body);
                    container.append(details);
                }
            }

            function renderDashboardCapabilities() {
                const container = document.getElementById('dashboardCapabilities');
                clearElement(container);
                for (const capability of dashboardData.capabilities) {
                    const item = dashboardElement('div', 'dashboard-status-item');
                    item.append(
                        dashboardElement('strong', '', titleCase(capability.id)),
                        dashboardStatus(capability.available ? 'Available' : 'Unavailable', capability.available ? 'available' : 'unavailable')
                    );
                    if (capability.remediation) item.append(dashboardElement('p', '', capability.remediation));
                    container.append(item);
                }
            }

            function renderDashboardAdapters() {
                const container = document.getElementById('dashboardAdapters');
                clearElement(container);
                const adapters = [
                    ...dashboardData.adapters.active.map((adapter) => ({...adapter, available: true})),
                    ...dashboardData.adapters.unavailable.map((adapter) => ({...adapter, available: false}))
                ];
                if (adapters.length === 0) {
                    container.append(dashboardElement('p', '', 'Convention mode is active; no adapter package is selected.'));
                }
                for (const adapter of adapters) {
                    const item = dashboardElement('div', 'dashboard-status-item');
                    item.append(
                        dashboardElement('strong', '', adapter.id),
                        dashboardStatus(adapter.available ? 'Active' : 'Unavailable', adapter.available ? 'available' : 'unavailable')
                    );
                    const detail = adapter.available
                        ? [adapter.kind, adapter.package].filter(Boolean).join(' · ')
                        : adapter.remediation;
                    if (detail) item.append(dashboardElement('p', '', detail));
                    container.append(item);
                }
                const resolution = document.getElementById('dashboardAdapterResolution');
                clearElement(resolution);
                for (const kind of dashboardData.adapters.resolution || []) {
                    const item = dashboardElement('details', 'dashboard-library');
                    const summary = dashboardElement('summary');
                    summary.append(
                        dashboardElement('strong', '', titleCase(kind.kind)),
                        dashboardStatus(titleCase(kind.mode), kind.mode === 'unavailable' ? 'unavailable' : 'available')
                    );
                    const providers = dashboardElement('div', 'dashboard-library-body');
                    providers.append(dashboardElement('p', '', kind.explanation));
                    for (const provider of kind.providers || []) {
                        const service = provider.serviceId ? ' · service ' + provider.serviceId : '';
                        const missing = provider.capabilities.missing.length > 0
                            ? ' · missing ' + provider.capabilities.missing.join(', ')
                            : '';
                        providers.append(dashboardElement(
                            'p',
                            '',
                            provider.provider + ' · ' + provider.source.origin + ' · ' + provider.source.package
                                + ' · API ' + provider.apiVersion + service + missing
                        ));
                    }
                    item.append(summary, providers);
                    resolution.append(item);
                }
                if ((dashboardData.adapters.resolution || []).length === 0) {
                    resolution.append(dashboardElement('p', '', 'No adapter kinds required resolution.'));
                }
                const provenance = document.getElementById('dashboardProvenance');
                clearElement(provenance);
                for (const [pointer, source] of Object.entries(dashboardData.adapters.configurationProvenance)) {
                    appendDefinition(provenance, pointer || '/', source);
                }
                if (Object.keys(dashboardData.adapters.configurationProvenance).length === 0) {
                    appendDefinition(provenance, 'Configuration', 'No adapter override is configured.');
                }
            }

            function renderDashboardAssets() {
                const assets = document.getElementById('dashboardAssets');
                clearElement(assets);
                document.getElementById('dashboardAssetState').textContent = dashboardData.assets.count === 1
                    ? '1 resolved asset'
                    : dashboardData.assets.count + ' resolved assets';
                for (const asset of dashboardData.assets.items) {
                    assets.append(dashboardElement(
                        'li',
                        '',
                        asset.id + ' · ' + asset.type + (asset.providerId ? ' · ' + asset.providerId : '')
                    ));
                }
                if (dashboardData.assets.items.length === 0) {
                    assets.append(dashboardElement('li', '', 'No adapter-declared assets.'));
                }
                const namespaces = document.getElementById('dashboardViewHelpers');
                clearElement(namespaces);
                for (const [alias, namespace] of Object.entries(dashboardData.viewHelpers)) {
                    appendDefinition(namespaces, alias, namespace);
                }
            }

            function renderDashboardCollisions() {
                const container = document.getElementById('dashboardCollisions');
                clearElement(container);
                if (dashboardData.workspace.collisions.length === 0) {
                    const item = dashboardElement('div', 'dashboard-status-item');
                    item.append(
                        dashboardElement('strong', '', 'No ambiguous local IDs'),
                        dashboardStatus('Qualified', 'available'),
                        dashboardElement('p', '', 'Every visible component is unambiguous in its configured library scope.')
                    );
                    container.append(item);
                    return;
                }
                for (const collision of dashboardData.workspace.collisions) {
                    const item = dashboardElement('div', 'dashboard-status-item');
                    item.append(
                        dashboardElement('strong', '', collision.identifier),
                        dashboardStatus(collision.libraries.length + ' libraries', 'unavailable'),
                        dashboardElement('p', '', collision.message + ' ' + collision.remediation)
                    );
                    container.append(item);
                }
            }

            function renderDashboardResults() {
                clearElement(dashboardResults);
                for (const operation of ['validation', 'export']) {
                    const result = dashboardData.lastResults[operation];
                    const item = dashboardElement('div', 'dashboard-result');
                    item.dataset.operation = operation;
                    item.dataset.status = result.status;
                    item.append(
                        dashboardElement('strong', '', titleCase(operation) + ' · ' + titleCase(result.status)),
                        dashboardElement('span', '', result.summary)
                    );
                    dashboardResults.append(item);
                }
                dashboardJson.textContent = JSON.stringify(dashboardData, null, 2);
            }

            function populateDashboardFilters() {
                for (const library of dashboardData.workspace.libraries) {
                    const option = document.createElement('option');
                    option.value = library.id;
                    option.textContent = library.label + ' (' + library.alias + ')';
                    libraryFilter.append(option);
                }
                for (const scope of dashboardData.workspace.scopes) {
                    const option = document.createElement('option');
                    option.value = scope.id;
                    option.textContent = scope.label + ' · ' + scope.componentCount;
                    dashboardScope.append(option);
                }
                const categories = Array.from(new Set(state.components.map((component) => component.structure.key))).sort();
                for (const category of categories) {
                    const option = document.createElement('option');
                    option.value = category;
                    option.textContent = titleCase(category);
                    categoryFilter.append(option);
                }
                const statuses = Array.from(new Set(state.components.map((component) => component.lifecycle ? component.lifecycle.status : 'unclassified'))).sort();
                for (const statusName of statuses) {
                    const option = document.createElement('option');
                    option.value = statusName;
                    option.textContent = statusName === 'unclassified' ? 'No lifecycle metadata' : titleCase(statusName);
                    lifecycleFilter.append(option);
                }
                const tags = Array.from(new Set(state.components.flatMap((component) => component.lifecycle ? component.lifecycle.tags : []))).sort();
                for (const tag of tags) {
                    const option = document.createElement('option');
                    option.value = tag;
                    option.textContent = tag;
                    tagFilter.append(option);
                }
            }

            function openDashboard() {
                dashboardSession += 1;
                dashboardReturnFocus = document.activeElement;
                dashboardPanel.hidden = false;
                dashboardButton.setAttribute('aria-expanded', 'true');
                document.querySelector('.shell').inert = true;
                document.querySelector('.topbar').inert = true;
                dashboardCloseButton.focus();
            }

            function closeDashboard() {
                dashboardPanel.hidden = true;
                document.querySelector('.shell').inert = false;
                document.querySelector('.topbar').inert = false;
                dashboardButton.setAttribute('aria-expanded', 'false');
                if (dashboardReturnFocus instanceof HTMLElement) dashboardReturnFocus.focus();
            }

            function dashboardScopeHealth(scopeId) {
                if (scopeId === 'workspace') return dashboardData.health;
                const library = dashboardData.workspace.libraries.find((candidate) => candidate.id === scopeId);
                return library ? library.health : {valid: 0, degraded: 0, invalid: 1, total: 0};
            }

            function recordDashboardResult(operation, statusName, scopeId, summary) {
                dashboardData.lastResults[operation] = {
                    operation,
                    status: statusName,
                    scope: scopeId,
                    summary,
                    digest: null
                };
                renderDashboardResults();
            }

            async function dispatchDashboardAction(action) {
                const scopeId = dashboardScope.value;
                if (action === 'validation') {
                    const health = dashboardScopeHealth(scopeId);
                    const statusName = health.invalid > 0 ? 'error' : (health.degraded > 0 ? 'warning' : 'success');
                    const summary = health.invalid > 0
                        ? health.invalid + ' invalid component(s) require correction in this scope.'
                        : (health.degraded > 0
                            ? health.degraded + ' degraded component(s) remain usable with reduced fidelity.'
                            : health.valid + ' component(s) passed the recorded validation state.');
                    recordDashboardResult('validation', statusName, scopeId, summary);
                    return;
                }
                if (!dashboardData.runtime.exportAvailable || !state.exportPath || !currentIdentifier) {
                    recordDashboardResult('export', 'error', scopeId, 'Component export is unavailable in this runtime.');
                    return;
                }
                const restoreExportFocus = document.activeElement === dashboardExportButton;
                const exportDashboardSession = dashboardSession;
                if (restoreExportFocus) dashboardCloseButton.focus();
                dashboardExportButton.disabled = true;
                try {
                    const exported = await exportPreview();
                    if (!exported) throw new Error(uiLabel('export.requestFailed'));
                    recordDashboardResult(
                        'export',
                        'success',
                        currentIdentifier,
                        uiLabel('dashboard.exportAccepted', { component: currentIdentifier })
                    );
                } catch (error) {
                    const message = error instanceof Error ? error.message : String(error);
                    setStatus(uiLabel('status.error'), true);
                    recordDashboardResult(
                        'export',
                        'error',
                        currentIdentifier,
                        uiLabel('dashboard.exportFailed', { message })
                    );
                } finally {
                    dashboardExportButton.disabled = !dashboardData.runtime.exportAvailable || !state.exportPath || !currentIdentifier;
                    if (!dashboardPanel.hidden
                        && dashboardSession === exportDashboardSession
                        && !dashboardExportButton.disabled
                        && restoreExportFocus
                        && document.activeElement === dashboardCloseButton
                    ) {
                        dashboardExportButton.focus();
                    }
                }
            }

            dashboardButton.addEventListener('click', openDashboard);
            dashboardCloseButton.addEventListener('click', closeDashboard);
            dashboardPanel.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    closeDashboard();
                    event.preventDefault();
                    return;
                }
                if (event.key !== 'Tab') return;
                const focusable = Array.from(dashboardPanel.querySelectorAll('button:not([disabled]), select:not([disabled]), summary, [href], [tabindex]:not([tabindex="-1"])'))
                    .filter((element) => !element.hidden && element.getClientRects().length > 0);
                if (focusable.length === 0) return;
                const first = focusable[0];
                const last = focusable[focusable.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    last.focus();
                    event.preventDefault();
                } else if (!event.shiftKey && document.activeElement === last) {
                    first.focus();
                    event.preventDefault();
                }
            });
            libraryFilter.addEventListener('change', () => {
                activeLibraryFilter = libraryFilter.value;
                dashboardScope.value = activeLibraryFilter;
                const contextLibrary = document.getElementById('review-selection-library');
                if (contextLibrary) contextLibrary.value = activeLibraryFilter;
                updateReviewLinks();
                renderComponentList(0);
            });
            categoryFilter.addEventListener('change', () => {
                activeCategoryFilter = categoryFilter.value;
                renderComponentList(0);
            });
            lifecycleFilter.addEventListener('change', () => {
                activeLifecycleFilter = lifecycleFilter.value;
                renderComponentList(0);
            });
            tagFilter.addEventListener('change', () => {
                activeTagFilter = tagFilter.value;
                renderComponentList(0);
            });
            dashboardScope.addEventListener('change', () => {
                activeLibraryFilter = dashboardScope.value;
                libraryFilter.value = activeLibraryFilter;
                const contextLibrary = document.getElementById('review-selection-library');
                if (contextLibrary) contextLibrary.value = activeLibraryFilter;
                updateReviewLinks();
                renderComponentList(0);
            });
            dashboardValidateButton.addEventListener('click', () => {
                dispatchDashboardAction('validation');
            });
            dashboardExportButton.addEventListener('click', () => {
                dispatchDashboardAction('export');
            });

            renderDashboardHealth();
            renderDashboardVersions();
            renderDashboardLibraries();
            renderDashboardCapabilities();
            renderDashboardAdapters();
            renderDashboardAssets();
            renderDashboardCollisions();
            populateDashboardFilters();
            libraryFilter.value = activeLibraryFilter;
            dashboardScope.value = activeLibraryFilter;
            renderDashboardResults();

            window.Typo3FractalDashboard = Object.freeze({
                open: openDashboard,
                close: closeDashboard,
                snapshot: () => JSON.parse(JSON.stringify(dashboardData))
            });
JS;
    }

    public function __construct() {}
}
