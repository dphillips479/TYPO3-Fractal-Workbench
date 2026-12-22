/* Trusted workbench code. Authored page code is never attached to the backend DOM. */
window.FractalNativeReference = async (reference, documentUrl, styleNonce, signal) => {
    'use strict';
    const gaps = new Set();
    const limits = { count: 128, bytes: 16 * 1024 * 1024, file: 2 * 1024 * 1024, svgPixels: 16 * 1024 * 1024, embedding: 32 * 1024 * 1024 };
    const base = new URL(documentUrl, location.href);
    if (base.origin !== location.origin) throw new Error('reference-origin');
    if (!/^[A-Za-z0-9+/_=-]{16,256}$/.test(styleNonce)) throw new Error('reference-style-nonce');
    let bytes = 0;
    let svgPixels = 0;
    let embedding = 0;
    const fetched = new Map();
    const mimes = {
        css: /^text\/css$/i,
        image: /^image\/(png|jpeg|gif|webp|avif|svg\+xml|x-icon|vnd\.microsoft\.icon)$/i,
        font: /^(font\/(woff2?|ttf|otf)|application\/(font-woff|x-font-ttf|vnd\.ms-fontobject))$/i,
        media: /^(audio|video)\/(mpeg|mp4|ogg|webm|wav|x-wav|flac)$/i,
    };
    const omitted = code => { gaps.add(code); return ''; };
    const reserve = value => {
        if (embedding + value.length > limits.embedding) return omitted('document-embedding-limit');
        embedding += value.length; return value;
    };
    const load = async (value, kind, relativeTo = base) => {
        if (signal?.aborted) throw new DOMException('Aborted', 'AbortError');
        let url;
        try { url = new URL(value, relativeTo); } catch { return omitted('invalid-url'); }
        url.hash = '';
        // No authored URLs ever become live frame URLs. No credentials, redirects,
        // userinfo, backend/proxy endpoints, foreign origins or unbounded responses.
        const embeddedData = url.protocol === 'data:' && ['image', 'font'].includes(kind) && url.href.length <= limits.file;
        if ((!embeddedData && (url.origin !== base.origin || !/^https?:$/.test(url.protocol))) || url.username || url.password
            || /^\/(?:typo3|_fractal|\.)(?:\/|$)/i.test(url.pathname)) return omitted('resource-origin-or-path');
        const key = kind + ':' + url.href;
        if (fetched.has(key)) return fetched.get(key);
        if (fetched.size >= limits.count) return omitted('resource-count-limit');
        const promise = (async () => {
            const timeout = new AbortController();
            const abort = () => timeout.abort();
            signal?.addEventListener('abort', abort, { once: true });
            const deadline = window.setTimeout(abort, 8000);
            try {
                let blob;
                let mime;
                if (embeddedData) {
                    // Decode bounded data resources locally. Fetching a data URL
                    // would require a wider connect-src policy and is unnecessary.
                    const match = url.href.match(/^data:([^,]*),(.*)$/s);
                    if (!match) return omitted('invalid-url');
                    const metadata = match[1].split(';');
                    mime = metadata[0].toLowerCase();
                    if (!mimes[kind]?.test(mime)) return omitted('resource-mime');
                    const data = metadata.some(value => value.toLowerCase() === 'base64')
                        ? Uint8Array.from(atob(match[2]), character => character.charCodeAt(0))
                        : new TextEncoder().encode(decodeURIComponent(match[2]));
                    bytes += data.byteLength;
                    if (data.byteLength > limits.file || bytes > limits.bytes) return omitted('resource-size-limit');
                    blob = new Blob([data], { type: mime });
                } else {
                    const response = await fetch(url, { credentials: 'omit', redirect: 'error', cache: 'no-store',
                        referrerPolicy: 'no-referrer', signal: timeout.signal, headers: { Accept: kind === 'css' ? 'text/css' : '*/*' } });
                    if (!response.ok || response.url !== url.href || response.redirected) { await response.body?.cancel(); return omitted('resource-unavailable'); }
                    mime = response.headers.get('Content-Type')?.split(';')[0].trim() || '';
                    if (!mimes[kind]?.test(mime)) { await response.body?.cancel(); return omitted('resource-mime'); }
                    if (Number(response.headers.get('Content-Length')) > limits.file) { await response.body?.cancel(); return omitted('resource-size-limit'); }
                    if (!response.body) return omitted('resource-unavailable');
                    const reader = response.body.getReader();
                    const chunks = [];
                    let size = 0;
                    while (true) {
                        const chunk = await reader.read();
                        if (chunk.done) break;
                        size += chunk.value.byteLength;
                        bytes += chunk.value.byteLength;
                        if (size > limits.file || bytes > limits.bytes) {
                            await reader.cancel();
                            return omitted('resource-size-limit');
                        }
                        chunks.push(chunk.value);
                    }
                    blob = new Blob(chunks, { type: mime });
                }
                if (kind === 'css') return { css: await blob.text(), url };
                if (mime === 'image/svg+xml') {
                    const raster = await window.FractalNativeSvg(await blob.text(), {
                        nonce: styleNonce, signal: timeout.signal,
                        maxPixels: limits.svgPixels - svgPixels, maxBytes: Math.min(limits.file, limits.bytes - bytes),
                    });
                    for (const gap of raster.gaps) gaps.add(gap);
                    bytes += raster.bytes; svgPixels += raster.pixels;
                    return raster.url;
                }
                return await new Promise((resolve, reject) => {
                    const reader = new FileReader();
                    reader.onload = () => resolve(reader.result);
                    reader.onerror = reject;
                    reader.readAsDataURL(blob);
                });
            } catch (error) {
                if (signal?.aborted) throw error;
                if (timeout.signal.aborted) return omitted('resource-timeout');
                return omitted('resource-unavailable');
            } finally {
                window.clearTimeout(deadline);
                signal?.removeEventListener('abort', abort);
            }
        })();
        fetched.set(key, promise);
        return promise;
    };
    const cssString = value => value.replace(/\\([0-9a-f]{1,6})\s?|\\([^\n\r\f])/gi,
        (_, hex, character) => hex ? String.fromCodePoint(Math.min(parseInt(hex, 16) || 0xfffd, 0x10ffff)) : character);
    const rewriteCss = async (css, relativeTo) => {
        const sheet = new CSSStyleSheet();
        // Constructed sheets cannot load @import. Report this explicitly rather
        // than letting imports escape the credentialless bounded loader.
        if (/@(?:import|\\)/i.test(css)) gaps.add('css-import-unsupported');
        sheet.replaceSync(css);
        const rewriteRules = async (rules, container) => {
            for (const [index, rule] of [...rules].entries()) {
                const fontFace = rule.type === CSSRule.FONT_FACE_RULE;
                const fontDeclarations = [];
                if (rule.style) {
                    for (const property of [...rule.style]) {
                        const priority = rule.style.getPropertyPriority(property);
                        let value = rule.style.getPropertyValue(property);
                        if (/image-set\s*\(|(?:paint|element)\s*\(/i.test(value)) {
                            if (!fontFace) rule.style.removeProperty(property);
                            gaps.add('css-resource-function-unsupported'); continue;
                        }
                        // CSSOM canonicalizes escaped function names and URLs.
                        const matches = [...value.matchAll(/url\(\s*(?:"((?:\\.|[^"\\])*)"|'((?:\\.|[^'\\])*)'|([^)]*))\s*\)/gi)];
                        for (const match of matches.reverse()) {
                            const url = cssString(match[1] ?? match[2] ?? match[3].trim());
                            let embedded = '';
                            if (/^#[a-zA-Z0-9_-]+$/.test(url)) embedded = url;
                            else {
                                const kind = rule.type === CSSRule.FONT_FACE_RULE ? 'font' : 'image';
                                embedded = reserve(await load(url, kind, relativeTo));
                            }
                            value = value.slice(0, match.index) + (embedded ? 'url("' + embedded + '")' : 'none') + value.slice(match.index + match[0].length);
                        }
                        if (fontFace) fontDeclarations.push(property + ':' + value + ';');
                        else rule.style.setProperty(property, value, priority);
                    }
                }
                // Firefox exposes font-face descriptors as read only. Replacing
                // the parsed rule works across engines and preserves descriptors.
                if (fontFace) {
                    container.deleteRule(index);
                    container.insertRule('@font-face{' + fontDeclarations.join('') + '}', index);
                } else if (rule.cssRules) await rewriteRules(rule.cssRules, rule);
            }
        };
        await rewriteRules(sheet.cssRules, sheet);
        // Prevent raw-text end tags during srcdoc serialization.
        return [...sheet.cssRules].map(rule => {
            const text = rule.cssText;
            // Future/less common at-rules may expose no CSSStyleDeclaration
            // (e.g. @property image values or counter-style symbols). No live URL
            // may survive through such a rule into the disconnected document.
            const residual = [...text.matchAll(/url\(\s*(?:"((?:\\.|[^"\\])*)"|'((?:\\.|[^'\\])*)'|([^)]*))\s*\)/gi)];
            if (residual.some(match => !/^(?:data:|#[a-zA-Z0-9_-]+$)/.test(cssString(match[1] ?? match[2] ?? match[3].trim())))
                || /image-set\s*\(/i.test(text)) {
                gaps.add('css-resource-function-unsupported'); return '';
            }
            return text;
        }).join('\n').replace(/</g, '\\3c ');
    };
    const head = document.createElement('template');
    const body = document.createElement('template');
    head.innerHTML = reference.head;
    body.innerHTML = reference.body;
    const fragments = [head.content, body.content];
    const styles = [];
    if (reference.resources.length + reference.styles.length > 512) throw new Error('reference-complexity');
    for (let index = 0; index < reference.styles.length; ++index) {
        const descriptor = reference.styles[index];
        let css = descriptor.css ?? '';
        let relativeTo = base;
        if (descriptor.url) {
            const loaded = await load(descriptor.url, 'css');
            css = loaded.css ?? ''; relativeTo = loaded.url ?? base;
        }
        if (descriptor.inline !== undefined) css = descriptor.selector + '{' + descriptor.inline + '}';
        if (embedding + css.length > limits.embedding) { gaps.add('document-embedding-limit'); continue; }
        const before = embedding;
        let rewritten = await rewriteCss(css, relativeTo);
        const plainSize = Math.max(0, rewritten.length - (embedding - before));
        if (embedding + plainSize > limits.embedding) { gaps.add('document-embedding-limit'); rewritten = ''; }
        else embedding += plainSize;
        const style = document.createElement('style');
        // A real nonce attribute can be hidden when an inert fragment is
        // serialized. Substitute this private marker only in the final string.
        style.setAttribute('data-fractal-reference-nonce', styleNonce);
        if (descriptor.media) style.media = descriptor.media;
        style.textContent = rewritten;
        const target = fragments.flatMap(fragment => [...fragment.querySelectorAll('[data-fractal-reference-style="' + index + '"]')])[0];
        if (target) target.replaceWith(style); else styles.push(style.outerHTML);
    }
    for (let index = 0; index < reference.resources.length; ++index) {
        const descriptor = reference.resources[index];
        const marker = 'data-fractal-reference-' + descriptor.attribute;
        const nodes = fragments.flatMap(fragment => [...fragment.querySelectorAll('[' + marker + '="' + index + '"]')]);
        if (!nodes.length) continue;
        let value = '';
        if (descriptor.attribute === 'srcset') {
            // Public URL candidates only. Data URLs and malformed descriptors are
            // omitted; there are no live srcset URLs in the completed frame.
            const candidates = descriptor.value.split(',');
            const results = [];
            for (const candidate of candidates) {
                const match = candidate.trim().match(/^(\S+)(?:\s+(\d+(?:\.\d+)?[wx]))?$/);
                if (!match) { gaps.add('srcset-unsupported'); continue; }
                const image = await load(match[1], 'image');
                const embedded = reserve(image);
                if (embedded) results.push(embedded + (match[2] ? ' ' + match[2] : ''));
            }
            value = results.join(', ');
        } else {
            value = await load(descriptor.value, descriptor.image ? 'image' : 'media');
        }
        for (const node of nodes) {
            node.removeAttribute(marker);
            const embedded = reserve(value);
            if (embedded) node.setAttribute(descriptor.attribute, embedded);
        }
    }
    if (reference.removedElements) gaps.add('active-or-foreign-elements-omitted');
    const attributes = values => {
        const element = document.createElement('div');
        for (const [name, value] of Object.entries(values)) element.setAttribute(name, value);
        return element.outerHTML.slice(4, element.outerHTML.indexOf('>'));
    };
    // Core's nonce is also valid in the inherited backend policy. Inline style
    // attributes were converted to nonced rules; scripts and all live requests
    // remain forbidden in this opaque, non-interactive reference.
    const policy = "default-src 'none'; script-src 'none'; style-src 'nonce-" + styleNonce
        + "'; style-src-attr 'none'; img-src data:; font-src data:; media-src data:; connect-src 'none'; frame-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none'";
    const csp = document.createElement('meta'); csp.httpEquiv = 'Content-Security-Policy'; csp.content = policy;
    const output = '<!doctype html><html' + attributes(reference.htmlAttributes) + '><head><meta charset="utf-8">'
        + csp.outerHTML + head.innerHTML + styles.join('') + '</head><body' + attributes(reference.bodyAttributes)
        + '>' + body.innerHTML + '</body></html>';
    return { document: output.replaceAll('data-fractal-reference-nonce=', 'nonce='),
        gaps: [...gaps].sort(), resourceCount: fetched.size, bytes };
};
