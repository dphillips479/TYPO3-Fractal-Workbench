(() => {
    'use strict';
    const state = JSON.parse(document.getElementById('native-state').textContent);
    const el = id => document.getElementById(id);
    const label = (key, values = {}) => Object.entries(values).reduce(
        (text, [name, value]) => text.replaceAll('{' + name + '}', String(value)), state.labels[key]);
    const failure = (key, values = {}) => Object.assign(new Error(key), { nativeMessage: label(key, values) });
    const mimeType = value => /^[a-z0-9!#$&^_.+-]+\/[a-z0-9!#$&^_.+-]+$/i.test(value?.split(';')[0]?.trim() || '')
        ? value.split(';')[0].trim().toLowerCase() : label('native.response.unknownType');
    const types = state.catalogue.types;
    let pending = null;
    let generation = 0;
    el('summary').textContent = label('native.summary', { types: types.length, records: state.catalogue.recordCount })
        + ' · ' + label('native.variants', { count: state.catalogue.variantCount });
    for (const type of types) {
        const option = document.createElement('option');
        option.value = type.type;
        option.textContent = type.type + ' · ' + label('native.records', { count: type.records.length })
            + (type.registered ? '' : ' · ' + label('native.notRegistered'));
        el('contentType').append(option);
    }
    const currentType = () => types.find(type => type.type === el('contentType').value);
    const currentVariant = () => currentType()?.variants.find(variant => variant.plugin === el('contentVariant').value);
    function reset() {
        generation++;
        pending?.abort(); pending = null;
        el('source').textContent = ''; el('renderer').textContent = '';
        el('reference').removeAttribute('srcdoc'); el('reference').hidden = true;
        el('referenceStatus').textContent = ''; el('resources').textContent = '';
        el('frontend').hidden = true; el('frontend').removeAttribute('href');
        el('status').textContent = label('native.ready'); el('status').dataset.error = 'false';
        el('inspect').disabled = !el('contentRecord').value;
    }
    function chooseVariant() {
        reset();
        const variant = currentVariant();
        el('contentRecord').replaceChildren();
        for (const record of variant?.records || []) {
            const option = document.createElement('option');
            option.value = String(record.uid);
            option.textContent = '#' + record.uid + ' · ' + (record.title || currentType().type)
                + ' · ' + record.pageId + ' / ' + record.language
                + (record.hidden ? ' · ' + label('native.hidden') : '')
                + (record.timeState !== 'active' ? ' · ' + label('native.' + record.timeState) : '');
            el('contentRecord').append(option);
        }
        const counts = variant?.counts ?? {};
        el('coverage').textContent = label('native.coverage', { visible: counts.visible ?? 0,
            hidden: counts.hidden ?? 0, scheduled: counts.scheduled ?? 0, both: counts.hiddenScheduled ?? 0 });
        el('empty').hidden = Boolean(variant?.records.length);
        el('contentRecord').disabled = !variant?.records.length;
        el('inspect').disabled = !variant?.records.length;
    }
    function chooseType() {
        el('contentVariant').replaceChildren();
        for (const variant of currentType()?.variants || []) {
            const option = document.createElement('option'); option.value = variant.plugin;
            option.textContent = (variant.plugin || label('native.noPlugin'))
                + ' · ' + label('native.records', { count: variant.records.length })
                + (variant.registered ? '' : ' · ' + label('native.notRegistered'));
            el('contentVariant').append(option);
        }
        chooseVariant();
    }
    el('contentType').addEventListener('change', chooseType);
    el('contentVariant').addEventListener('change', chooseVariant);
    for (const id of ['contentRecord', 'visibility', 'composition']) el(id).addEventListener('change', reset);
    el('inspect').addEventListener('click', async () => {
        reset();
        const ownGeneration = generation;
        const controller = new AbortController(); pending = controller;
        el('inspect').disabled = true; el('status').textContent = label('native.loading');
        const get = (url, options = {}) => fetch(url, { credentials: 'same-origin', redirect: 'error', cache: 'no-store',
            signal: controller.signal, ...options });
        try {
            const ticketUrl = new URL(state.ticketUrl, location.href);
            ticketUrl.searchParams.set('record', el('contentRecord').value);
            ticketUrl.searchParams.set('visibility', el('visibility').value);
            ticketUrl.searchParams.set('composition', el('composition').value);
            const issued = await get(ticketUrl);
            if (!issued.ok) throw failure('native.response.ticket', { status: issued.status });
            const ticket = await issued.json().catch(() => { throw failure('native.response.ticket', { status: issued.status }); });
            if (typeof ticket.url !== 'string' || !ticket.url || typeof ticket.originalUrl !== 'string' || !ticket.originalUrl
                || typeof ticket.ticket !== 'string' || !ticket.ticket) throw failure('native.response.ticket', { status: issued.status });
            const frontend = new URL(ticket.url, location.href);
            const original = new URL(ticket.originalUrl, location.href);
            if (frontend.origin !== location.origin || original.origin !== location.origin) throw new Error('origin');
            if (generation !== ownGeneration) return;
            original.hash = 'c' + el('contentRecord').value;
            el('frontend').href = original.href; el('frontend').hidden = false;
            // Even a response escaping the observation middleware must never
            // forward backend credentials through a redirect. Manual redirects
            // are observable as opaque redirects without following Location.
            const response = await get(frontend, { redirect: 'manual', headers: { 'X-Fractal-Native-Preview': ticket.ticket } });
            if (response.type === 'opaqueredirect') throw failure('native.response.redirectUnknown');
            const type = mimeType(response.headers.get('Content-Type'));
            const native = response.headers.get('X-Fractal-Native-Capture') === '2';
            const payload = type === 'application/json' ? await response.json().catch(() => null) : null;
            if (!response.ok) {
                const outcomes = ['redirect', 'denied', 'http-error', 'non-html', 'render-error', 'early-response', 'reference-unavailable'];
                const known = native && Number.isInteger(payload?.frontendStatus) && payload.frontendStatus >= 100 && payload.frontendStatus <= 599
                    && outcomes.includes(payload?.outcome);
                throw failure('native.response.' + (known ? payload.outcome : [401, 403].includes(response.status) ? 'denied' : 'http-error'), {
                    status: known ? payload.frontendStatus : response.status,
                    type: known ? mimeType(payload.frontendContentType) : type,
                });
            }
            if (!native || !payload || !Array.isArray(payload.fragments) || !payload.reference || !payload.composition || !payload.visibility) {
                throw failure('native.response.contract', { status: response.status, type });
            }
            const capture = payload;
            if (generation !== ownGeneration) return;
            el('source').textContent = capture.fragments.join('\n\n');
            el('renderer').textContent = JSON.stringify({ renderer: capture.renderer, diagnostics: capture.diagnostics,
                visibility: capture.visibility, composition: capture.composition, portability: capture.portability }, null, 2);
            const missingRenderer = capture.diagnostics.includes('native-content.renderer-not-configured');
            const emptyOutput = capture.diagnostics.includes('native-content.empty-output');
            el('status').textContent = label(missingRenderer ? 'native.noRenderer' : emptyOutput ? 'native.emptyOutput'
                : capture.fragments.length ? 'native.observed' : 'native.unobserved', { count: capture.fragments.length });
            el('status').dataset.error = String(missingRenderer || emptyOutput);
            el('referenceStatus').textContent = label('native.referenceLoading');
            const reference = await window.FractalNativeReference(capture.reference, capture.documentUrl, state.styleNonce, controller.signal);
            if (generation !== ownGeneration) return;
            el('reference').srcdoc = reference.document; el('reference').hidden = false;
            el('referenceStatus').textContent = label('native.referenceMode') + ' · '
                + label('native.composition.' + capture.composition.mode) + ' · '
                + label('native.visibility.' + capture.visibility.mode);
            el('resources').textContent = reference.gaps.length
                ? label('native.resourceGaps', { gaps: reference.gaps.map(code => label('native.gap.' + code)).join('; ') })
                : label('native.resourcesReady', { count: reference.resourceCount });
        } catch (error) {
            if (error.name !== 'AbortError' && generation === ownGeneration) {
                el('status').textContent = error.nativeMessage || label('native.failed');
                el('status').dataset.error = 'true';
                el('referenceStatus').textContent = label('native.referenceUnavailable');
            }
        } finally {
            if (generation === ownGeneration) { pending = null; el('inspect').disabled = !el('contentRecord').value; }
        }
    });
    chooseType();
})();
