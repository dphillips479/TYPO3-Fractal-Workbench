(() => {
    'use strict';
    const byId = id => document.getElementById(id);
    const pads = [...document.querySelectorAll('.pad')];
    const steps = [...document.querySelectorAll('.step')];
    const waves = [...document.querySelectorAll('[name=wave]')];
    const presets = [...document.querySelectorAll('.preset')];
    const tempo = byId('tempo');
    const volume = byId('volume');
    const play = byId('play');
    const history = [];
    const frequencies = {A4: 440, G4: 392, E4: 329.63, D4: 293.66, C4: 261.63};
    const shapes = {
        Sinus: ['sine', x => Math.sin(x * 2 * Math.PI)],
        Dreieck: ['triangle', x => 1 - 4 * Math.abs(x - .5)],
        Sägezahn: ['sawtooth', x => 2 * x - 1],
    };
    let state;
    let audio;
    let master;
    let timer;
    let playing = false;
    let position = 0;

    function presetState(card) {
        const {pattern, bpm, wave} = card.dataset;
        const notes = pattern.split(' ');
        return {
            title: card.querySelector('strong').textContent,
            bpm, wave,
            active: pads.map(({dataset}) => notes[dataset.step - 1] === dataset.note),
        };
    }

    function render() {
        pads.forEach((pad, i) => pad.setAttribute('aria-pressed', state.active[i]));
        byId('track').textContent = state.title;
        byId('undo').disabled = !history.length;
        byId('clear').disabled = !state.active.some(Boolean);
        play.disabled = byId('clear').disabled;
        play.textContent = playing ? 'Stopp' : 'Start';
        play.classList.toggle('playing', playing);
        tempo.value = state.bpm;
        byId('speed').value = state.bpm + ' BPM';
        waves.forEach(radio => radio.checked = radio.value === state.wave);
        byId('shape').textContent = state.wave;
        const signal = shapes[state.wave][1];
        const points = Array.from({length: 401}, (_, x) => [x, 50 - 42 * signal((x / 160) % 1)]);
        byId('signal').setAttribute('d', 'M' + points.join(' L'));
    }

    function change(next, message = '') {
        if (state) {
            history.push(state);
            if (history.length > 50) history.shift();
        }
        state = next;
        if (!state.active.some(Boolean)) {
            stop();
            message = 'Raster leer. Setze einen Ton oder lade eine Vorlage.';
        }
        byId('message').textContent = message;
        render();
    }

    function edit(fields) {
        change({...state, ...fields, title: 'Eigener Loop'});
    }

    function selectPad(target) {
        pads.forEach(pad => pad.tabIndex = pad === target ? 0 : -1);
    }

    pads.forEach((pad, i) => {
        pad.addEventListener('click', () => {
            selectPad(pad);
            const active = state.active.slice();
            active[i] = !active[i];
            edit({active});
        });
        pad.addEventListener('keydown', event => {
            const offsets = {ArrowUp: -8, ArrowDown: 8, ArrowLeft: -1, ArrowRight: 1};
            const offset = offsets[event.key];
            if (!offset) return;
            event.preventDefault();
            const target = pads[i + offset];
            if (!target || (Math.abs(offset) === 1 && target.dataset.note !== pad.dataset.note)) return;
            selectPad(target);
            target.focus();
        });
    });
    byId('clear').onclick = () => {
        edit({active: pads.map(() => false)});
        byId('undo').focus();
    };
    byId('undo').onclick = () => {
        state = history.pop();
        if (!state.active.some(Boolean)) stop();
        render();
        byId('message').textContent = state.active.some(Boolean)
            ? 'Letzte Änderung zurückgenommen.'
            : 'Raster leer. Setze einen Ton oder lade eine Vorlage.';
        if (!history.length) document.querySelector('.pad[tabindex="0"]').focus();
    };
    presets.forEach(card => card.onclick = () => {
        const next = presetState(card);
        change(next, next.title + ' geladen.');
        play.focus();
    });
    waves.forEach(radio => radio.onchange = () => edit({wave: radio.value}));
    tempo.oninput = () => byId('speed').value = tempo.value + ' BPM';
    tempo.onchange = () => edit({bpm: tempo.value});
    volume.oninput = () => {
        byId('level').value = volume.value + ' %';
        if (master) master.gain.setTargetAtTime(volume.value / 100, audio.currentTime, .01);
    };

    function tick() {
        const duration = 30 / Number(tempo.value);
        const now = audio.currentTime;
        const notes = [];
        steps.forEach((step, i) => step.classList.toggle('current', i === position));
        pads.forEach((pad, i) => {
            if (!state.active[i] || Number(pad.dataset.step) !== position + 1) return;
            notes.push(pad.dataset.note);
            const oscillator = audio.createOscillator();
            const envelope = audio.createGain();
            oscillator.type = shapes[state.wave][0];
            oscillator.frequency.value = frequencies[pad.dataset.note];
            envelope.gain.setValueAtTime(0, now);
            envelope.gain.linearRampToValueAtTime(.17, now + .012);
            envelope.gain.exponentialRampToValueAtTime(.0001, now + duration * .95);
            oscillator.connect(envelope).connect(master);
            oscillator.start(now);
            oscillator.stop(now + duration);
        });
        byId('pitch').textContent = notes.join(' ') || 'Pause';
        position = (position + 1) % steps.length;
        timer = setTimeout(tick, duration * 1000);
    }

    function stop() {
        clearTimeout(timer);
        playing = false;
        position = 0;
        master?.disconnect();
        master = null;
        steps.forEach(step => step.classList.remove('current'));
        byId('pitch').textContent = '';
        render();
    }

    play.onclick = async () => {
        if (playing) return stop();
        try {
            audio ??= new AudioContext();
            const output = audio.createGain();
            master = output;
            master.gain.value = volume.value / 100;
            master.connect(audio.destination);
            playing = true;
            render();
            await audio.resume();
            if (master === output) {
                byId('message').textContent = '';
                tick();
            }
        } catch {
            stop();
            byId('message').textContent = 'Audio nicht verfügbar. Erlaube Ton im Browser und drücke erneut Start.';
        }
    };
    document.addEventListener('keydown', event => {
        if (playing && event.key === 'Escape') stop();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && playing) stop();
    });
    window.addEventListener('pagehide', stop);
    selectPad(pads.find(pad => pad.dataset.note === 'C4'));
    change(presetState(presets[0]));
    // Only keep the loop while this tab is visiting the style guide.
    const storageKey = 'klangwerk-review-v1';
    const valid = item => item && typeof item.title === 'string'
        && waves.some(wave => wave.value === item.wave)
        && Number.isInteger(+item.bpm) && +item.bpm >= 60 && +item.bpm <= 160
        && Array.isArray(item.active) && item.active.length === pads.length
        && item.active.every(value => typeof value === 'boolean');
    document.querySelectorAll('a[href^="review/"]').forEach(link => {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            try {
                sessionStorage.setItem(storageKey, JSON.stringify({state, history, volume: volume.value}));
            } catch {
                // Storage disabled. Keep this studio tab intact.
                link.target = '_blank';
                link.rel = 'noopener';
            }
        });
    });
    try {
        const saved = JSON.parse(sessionStorage.getItem(storageKey));
        sessionStorage.removeItem(storageKey);
        if (saved && valid(saved.state) && Array.isArray(saved.history)
            && saved.history.length <= 50 && saved.history.every(valid)) {
            state = saved.state;
            history.push(...saved.history);
            volume.value = saved.volume;
            render();
        }
    } catch { /* The studio works without storage. */ }
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            try { sessionStorage.removeItem(storageKey); } catch { /* unavailable */ }
        }
    });
    volume.oninput();
})();
