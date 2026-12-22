(() => {
    'use strict';
    const list = document.getElementById('componentList');
    const current = () => window.Typo3FractalScenarioAuthoring.inspect().component;
    const scenarios = document.getElementById('scenarioSelect');
    const tryLink = document.createElement('a');
    tryLink.id = 'kw-try';
    tryLink.hidden = true;
    scenarios.after(tryLink);
    function linkExample() {
        const type = current()?.split('.')[1]?.split('--')[0];
        tryLink.hidden = !current()?.startsWith('klangwerk.') || !scenarios.value
            || !['preset', 'synth', 'sequencer'].includes(type);
        if (!tryLink.hidden) {
            tryLink.href = '/klangwerk#beispiel=' + type + '.' + scenarios.value;
            tryLink.textContent = '„' + scenarios.selectedOptions[0].textContent + '“ im Studio testen ↗';
        }
    }
    new MutationObserver(linkExample).observe(scenarios, {childList: true});
    scenarios.addEventListener('change', linkExample);
    linkExample();
    const preview = document.querySelector('.preview');
    const show = document.getElementById('kw-show');
    const showComponent = () => {
        const active = current()?.startsWith('klangwerk.');
        document.body.classList.toggle('kw-active', active);
        show.href = active ? '#frameWrap' : '/?component=klangwerk.sequencer';
        show.textContent = active ? 'Vorschau' : 'Bausteine';
    };
    showComponent();
    list.addEventListener('click', event => {
        if (!event.target.closest('.component-button')) return;
        showComponent();
    });
    show.addEventListener('click', event => {
        if (show.hash !== '#frameWrap') return;
        event.preventDefault();
        preview.scrollIntoView();
        document.getElementById('previewFrame').focus({preventScroll: true});
    });
    if (location.search.includes('component=klangwerk.') && matchMedia('(max-width: 960px)').matches) {
        preview.scrollIntoView();
    }
})();
