/* Static SVG images only: no authored SVG is attached to the backend DOM. */
window.FractalNativeSvg = async (source, options) => {
    'use strict';
    const { nonce, signal, maxPixels, maxBytes } = options;
    const gaps = new Set();
    const omitted = code => ({ url: '', gaps: [...gaps.add(code)], bytes: 0, pixels: 0 });
    if (/<!DOCTYPE|<!ENTITY|<\?xml-stylesheet/i.test(source)) return omitted('svg-content-omitted');
    // SVG DOMParser documents can activate style parsing and handler checks even
    // without insertion. Rename EVERY element/attribute before parsing XML, so
    // the parser sees only generic XML, never an SVG/script/style/handler node.
    const originalNames = new Map();
    const inertName = name => {
        const encoded = 'n' + [...name].map(character => character.charCodeAt(0).toString(16).padStart(2, '0')).join('');
        originalNames.set(encoded, name); return encoded;
    };
    const originalName = name => originalNames.get(name) || '';
    const inertMarkup = value => {
        let result = ''; let position = 0; let count = 0;
        while (position < value.length) {
            const start = value.indexOf('<', position);
            if (start < 0) { result += value.slice(position); break; }
            result += value.slice(position, start);
            if (value.startsWith('<!--', start) || value.startsWith('<![CDATA[', start)) {
                const terminator = value.startsWith('<!--', start) ? '-->' : ']]>';
                const end = value.indexOf(terminator, start + 3);
                if (end < 0) throw new Error('svg-invalid');
                result += value.slice(start, end + terminator.length); position = end + terminator.length; continue;
            }
            if (value.startsWith('<?', start)) {
                const end = value.indexOf('?>', start + 2);
                if (end < 0 || !/^<\?xml\s/.test(value.slice(start)) || value.slice(0, start).trim()) throw new Error('svg-invalid');
                position = end + 2; continue;
            }
            let end = start + 1; let quote = '';
            for (; end < value.length; ++end) {
                const character = value[end];
                if (quote) { if (character === quote) quote = ''; }
                else if (character === '"' || character === "'") quote = character;
                else if (character === '>') break;
            }
            if (end === value.length) throw new Error('svg-invalid');
            const closing = value[start + 1] === '/';
            const tag = value.slice(start + (closing ? 2 : 1), end);
            const name = tag.match(/^([A-Za-z_][A-Za-z0-9_.:-]*)/);
            if (!name) throw new Error('svg-invalid');
            let tail = tag.slice(name[0].length);
            if (closing) {
                if (tail.trim()) throw new Error('svg-invalid');
                result += '</' + inertName(name[0]) + '>';
            } else {
                if (++count > 10000) throw new Error('svg-raster-limit');
                result += '<' + inertName(name[0]);
                while (tail.trim() && tail.trim() !== '/') {
                    if (!/^\s/.test(tail)) throw new Error('svg-invalid');
                    tail = tail.trimStart();
                    const attribute = tail.match(/^([A-Za-z_][A-Za-z0-9_.:-]*)\s*=\s*("[^"]*"|'[^']*')/);
                    if (!attribute) throw new Error('svg-invalid');
                    result += ' ' + inertName(attribute[1]) + '=' + attribute[2];
                    tail = tail.slice(attribute[0].length);
                }
                result += tail.trim() === '/' ? '/>' : '>';
            }
            position = end + 1;
        }
        return result;
    };
    let input;
    try { input = new DOMParser().parseFromString(inertMarkup(source), 'application/xml'); }
    catch (error) { return omitted(error.message === 'svg-raster-limit' ? error.message : 'svg-invalid'); }
    if (input.querySelector('parsererror') || originalName(input.documentElement.tagName).split(':').pop()?.toLowerCase() !== 'svg') return omitted('svg-invalid');
    if (input.querySelectorAll('*').length > 10000) return omitted('svg-raster-limit');
    const namespace = 'http://www.w3.org/2000/svg';
    // Output also stays generic XML until serialization. Only the data image
    // receives the SVG namespace, after all executable/resource content is gone.
    const output = document.implementation.createDocument(null, 'svg', null);
    const names = new Map('svg g path rect circle ellipse line polyline polygon text tspan textPath defs linearGradient radialGradient stop clipPath mask pattern marker symbol title desc use style'.split(' ').map(name => [name.toLowerCase(), name]));
    const attributes = new Map('viewBox preserveAspectRatio gradientUnits gradientTransform spreadMethod clipPathUnits maskUnits maskContentUnits patternUnits patternContentUnits patternTransform pathLength textLength lengthAdjust markerWidth markerHeight markerUnits refX refY'.split(' ').map(name => [name.toLowerCase(), name]));
    const paint = new Set('fill fill-opacity fill-rule stroke stroke-width stroke-linecap stroke-linejoin stroke-miterlimit stroke-dasharray stroke-dashoffset stroke-opacity opacity color stop-color stop-opacity flood-color flood-opacity lighting-color clip-rule clip-path mask marker-start marker-mid marker-end transform transform-origin vector-effect paint-order shape-rendering text-rendering font-family font-size font-weight font-style font-stretch font-variant text-anchor dominant-baseline alignment-baseline letter-spacing word-spacing text-decoration writing-mode direction unicode-bidi display visibility overflow'.split(' '));
    const functions = new Set('url var calc min max clamp rgb rgba hsl hsla hwb lab lch oklab oklch color color-mix light-dark matrix matrix3d translate translatex translatey translate3d scale scalex scaley rotate skew skewx skewy path circle ellipse inset polygon rect xywh'.split(' '));
    const decode = value => value.replace(/\\\r?\n/g, '').replace(/\\([0-9a-f]{1,6})\s?|\\([^\n\r\f])/gi,
        (_, hex, character) => hex ? String.fromCodePoint(Math.min(parseInt(hex, 16) || 0xfffd, 0x10ffff)) : character);
    const localReference = value => /^#[a-zA-Z0-9_.:-]+$/.test(value);
    const safeValue = value => {
        const decoded = decode(value).replace(/\/\*[\s\S]*?\*\//g, '');
        if (/(?:https?:|data:|javascript:|file:|blob:|\/\/)/i.test(decoded)) return false;
        const urls = [...decoded.matchAll(/url\(\s*(?:"([^"]*)"|'([^']*)'|([^)]*))\s*\)/gi)];
        if (urls.some(match => !localReference((match[1] ?? match[2] ?? match[3]).trim()))) return false;
        return [...decoded.matchAll(/([a-z-]+)\s*\(/gi)].every(match => functions.has(match[1].toLowerCase()));
    };
    const declarations = style => {
        const result = [];
        for (const property of [...style]) {
            const value = style.getPropertyValue(property);
            if ((!paint.has(property) && !/^--[a-zA-Z0-9_-]+$/.test(property)) || !safeValue(value)) {
                gaps.add('svg-content-omitted'); continue;
            }
            result.push(property + ':' + value + (style.getPropertyPriority(property) ? ' !important' : '') + ';');
        }
        return result.join('');
    };
    const stylesheet = css => {
        const sheet = new CSSStyleSheet();
        if (/@(?:import|\\)/i.test(css)) gaps.add('svg-content-omitted');
        sheet.replaceSync(css);
        const rules = input => [...input].map(rule => {
            if (rule.type === CSSRule.STYLE_RULE) return rule.selectorText + '{' + declarations(rule.style) + '}';
            if ([CSSRule.MEDIA_RULE, CSSRule.SUPPORTS_RULE].includes(rule.type) && safeValue(rule.conditionText)) {
                return (rule.type === CSSRule.MEDIA_RULE ? '@media ' : '@supports ') + rule.conditionText + '{' + rules(rule.cssRules) + '}';
            }
            gaps.add('svg-content-omitted'); return '';
        }).join('\n');
        return rules(sheet.cssRules);
    };
    const copy = (node, target, depth = 0, inheritedNamespaces = {}) => {
        if (depth > 128) throw new Error('svg-raster-limit');
        if (node.nodeType === Node.TEXT_NODE) { target.appendChild(output.createTextNode(node.textContent)); return; }
        if (node.nodeType !== Node.ELEMENT_NODE) return;
        const nameParts = originalName(node.tagName).split(':');
        const localName = nameParts.pop();
        const prefix = nameParts.pop() || '';
        const namespaceMap = { ...inheritedNamespaces };
        for (const attribute of [...node.attributes]) {
            const name = originalName(attribute.name);
            if (name === 'xmlns') namespaceMap[''] = attribute.value;
            else if (name.startsWith('xmlns:')) namespaceMap[name.slice(6)] = attribute.value;
        }
        const name = names.get(localName.toLowerCase());
        if (!name || (namespaceMap[prefix] && namespaceMap[prefix] !== namespace)
            || (prefix && !namespaceMap[prefix])) { gaps.add('svg-content-omitted'); return; }
        const element = node === input.documentElement ? output.documentElement : output.createElement(name);
        if (node !== input.documentElement) target.appendChild(element);
        if (name === 'style') {
            element.setAttribute('nonce', nonce);
            element.textContent = stylesheet(node.textContent);
            return;
        }
        for (const attribute of [...node.attributes]) {
            const attributeName = originalName(attribute.name);
            const name = attributeName.toLowerCase();
            const value = attribute.value;
            if (name === 'xmlns' || name.startsWith('xmlns:')) continue;
            if (name.startsWith('on') || name === 'xml:base' || name === 'nonce'
                || ['src', 'srcset', 'data', 'action', 'formaction', 'target', 'ping'].includes(name)) {
                gaps.add('svg-content-omitted'); continue;
            }
            if (name === 'style') {
                const sheet = new CSSStyleSheet(); sheet.replaceSync('svg{' + value + '}');
                const style = sheet.cssRules[0]?.style;
                if (style) element.setAttribute('style', declarations(style));
            } else if (/href$/.test(name)) {
                if (localReference(value)) element.setAttribute('href', value);
                else gaps.add('svg-content-omitted');
            } else if (name === 'xml:space') {
                element.setAttribute('xml:space', value);
            } else if (!name.includes(':') && safeValue(value)) {
                element.setAttribute(attributes.get(name) ?? attributeName, value);
            } else {
                gaps.add('svg-content-omitted');
            }
        }
        for (const child of [...node.childNodes]) copy(child, element, depth + 1, namespaceMap);
    };
    try { copy(input.documentElement, output); } catch { return omitted('svg-raster-limit'); }
    const markup = new XMLSerializer().serializeToString(output.documentElement).replace(/^<svg/, '<svg xmlns="' + namespace + '"');
    const image = new Image();
    image.crossOrigin = 'anonymous';
    const loaded = new Promise((resolve, reject) => {
        const abort = () => { finish(); reject(new DOMException('Aborted', 'AbortError')); };
        signal?.addEventListener('abort', abort, { once: true });
        const finish = () => { signal?.removeEventListener('abort', abort); image.onload = null; image.onerror = null; };
        image.onload = () => { finish(); resolve(); };
        image.onerror = () => { finish(); reject(new Error('svg-invalid')); };
        if (signal?.aborted) { finish(); abort(); }
    });
    image.src = 'data:image/svg+xml;base64,' + btoa(unescape(encodeURIComponent(markup)));
    try { await loaded; } catch (error) { if (signal?.aborted) throw error; return omitted('svg-invalid'); }
    const width = image.naturalWidth;
    const height = image.naturalHeight;
    if (!width || !height || width > 4096 || height > 4096 || width * height > Math.min(4 * 1024 * 1024, maxPixels)) return omitted('svg-raster-limit');
    const canvas = document.createElement('canvas'); canvas.width = width; canvas.height = height;
    const context = canvas.getContext('2d');
    if (!context) return omitted('svg-invalid');
    context.drawImage(image, 0, 0);
    const url = canvas.toDataURL('image/png');
    const bytes = Math.ceil(url.length * 3 / 4);
    if (bytes > maxBytes) return omitted('resource-size-limit');
    return { url, gaps: [...gaps], bytes, pixels: width * height };
};
