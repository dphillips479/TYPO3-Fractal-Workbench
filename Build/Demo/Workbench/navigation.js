// QA-only grouping of Fractal's own filtered component buttons.
(() => {
    'use strict';
    const list = document.getElementById('componentList');
    const search = document.getElementById('componentSearch');
    const category = document.getElementById('categoryFilter');
    const filters = [...document.querySelectorAll('#libraryFilter, #categoryFilter, #lifecycleFilter, #tagFilter')];
    const current = () => window.Typo3FractalScenarioAuthoring.inspect().component;
    const initial = current();
    const open = new Set();
    const sectionNames = {basis: 'Basis-Komponenten', klangwerk: 'Klangwerk'};

    // Keep the original subcategory values for the native dashboard filters.
    const subcategories = document.createElement('optgroup');
    subcategories.label = sectionNames.basis;
    for (const option of [...category.options]) {
        if (option.value === 'klangwerk') option.textContent = sectionNames.klangwerk;
        else if (option.value !== 'all') subcategories.append(option);
    }
    category.insertBefore(new Option(sectionNames.basis, 'basis'), category.options[1]);
    category.append(subcategories);

    function disclose(button, expanded) {
        const panel = document.getElementById(button.getAttribute('aria-controls'));
        panel.hidden = !expanded;
        button.setAttribute('aria-expanded', String(expanded));
    }

    function root(key, contents) {
        const section = document.createElement('section');
        section.className = 'qa-category';
        const heading = document.createElement('h2');
        heading.className = 'component-section-heading';
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'component-section-toggle qa-category-toggle';
        button.textContent = sectionNames[key];
        button.setAttribute('aria-controls', contents.id);
        const count = document.createElement('span');
        count.textContent = contents.querySelectorAll('.component-button').length;
        count.setAttribute('aria-hidden', 'true');
        button.append(count);
        heading.append(button);
        section.append(heading, contents);
        return section;
    }

    function groupSections() {
        // Only group fresh native sections. A no-match message needs no wrapper.
        const sections = list.querySelectorAll(':scope > .component-section');
        if (!sections.length) return;
        const basis = document.createElement('div');
        basis.id = 'component-section-basis';
        let studio;
        for (const section of sections) {
            const items = section.querySelector('.component-section-items');
            if (items.id === 'component-section-klangwerk') {
                studio = items;
            } else {
                section.querySelector('h2').setAttribute('aria-level', '3');
                basis.append(section);
            }
        }
        const roots = [];
        if (basis.childElementCount) roots.push(root('basis', basis));
        if (studio) roots.push(root('klangwerk', studio));
        list.replaceChildren(...roots);

        const filtered = search.value.trim() !== '' || filters.some(field => field.selectedIndex > 0);
        const selected = list.querySelector('[aria-current=true]');
        for (const button of list.querySelectorAll('button[aria-controls]')) {
            const id = button.getAttribute('aria-controls');
            const panel = document.getElementById(id);
            if (selected && panel.contains(selected)) open.add(id);
            disclose(button, filtered || open.has(id));
        }
        if (focusSelection && selected) selected.focus({preventScroll: true});
        if (selected && (!filtered || focusSelection)) {
            const bounds = list.getBoundingClientRect();
            const active = selected.getBoundingClientRect();
            if (active.bottom > bounds.bottom || active.top < bounds.top + (parseFloat(getComputedStyle(list).scrollPaddingTop) || 0)) {
                list.scrollTop += active.top - bounds.top - list.clientHeight / 2;
            }
        } else if (filtered) {
            list.scrollTop = 0;
        }
        focusSelection = false;
    }

    // Fractal replaces the direct list children on search, selection and filter changes.
    let focusSelection = false;
    new MutationObserver(groupSections).observe(list, {childList: true});
    groupSections();
    list.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.classList.contains('component-button')) {
            focusSelection = true;
            return;
        }
        // Toggle in place so the active button retains keyboard focus during a search too.
        if (!button.hasAttribute('aria-controls')) return;
        event.stopPropagation();
        const id = button.getAttribute('aria-controls');
        const expand = button.getAttribute('aria-expanded') !== 'true';
        if (expand) open.add(id);
        else open.delete(id);
        disclose(button, expand);
    }, true);

    list.addEventListener('keydown', event => {
        const button = event.target.closest('button');
        if (!button || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        const visible = [...list.querySelectorAll('button')].filter(item => !item.closest('[hidden]'));
        const index = visible.indexOf(button);
        const expanded = button.getAttribute('aria-expanded');
        let target;
        switch (event.key) {
            case 'ArrowDown': target = visible[index + 1]; break;
            case 'ArrowUp': target = visible[index - 1]; break;
            case 'Home': target = visible[0]; break;
            case 'End': target = visible.at(-1); break;
            case 'ArrowRight':
                if (expanded === 'false') button.click();
                if (expanded === 'true') target = visible[index + 1];
                break;
            case 'ArrowLeft': {
                if (expanded === 'true') button.click();
                else {
                    const parent = button.closest('[id^="component-section-"], [id^="component-variants-"]');
                    if (parent) target = list.querySelector('[aria-controls="' + parent.id + '"]');
                }
                break;
            }
            default: return;
        }
        event.preventDefault();
        target?.focus();
    });

    // Re-enter through the native selection handler, including its unsaved-draft guard.
    let restoring = false;
    list.addEventListener('click', event => {
        const button = event.target.closest('[data-qa-component]');
        if (!button || restoring || current() !== button.dataset.qaComponent) return;
        const url = new URL(location.href);
        if ((url.searchParams.get('component') || initial) === current()) return;
        url.hash = '';
        url.searchParams.set('component', current());
        history.pushState(null, '', url);
    });
    window.addEventListener('popstate', () => {
        const url = new URL(location.href);
        const id = url.searchParams.get('component') || initial;
        if (id === current()) return;
        const find = () => [...list.querySelectorAll('[data-qa-component]')].find(item => item.dataset.qaComponent === id);
        if (!find()) {
            search.value = '';
            search.dispatchEvent(new Event('input'));
            for (const field of filters) {
                if (field.selectedIndex <= 0) continue;
                field.selectedIndex = 0;
                field.dispatchEvent(new Event('change'));
            }
        }
        restoring = true;
        try {
            find()?.click();
        } finally {
            restoring = false;
        }
        if (id !== current()) {
            url.searchParams.set('component', current());
            history.replaceState(null, '', url);
        }
    });
})();
