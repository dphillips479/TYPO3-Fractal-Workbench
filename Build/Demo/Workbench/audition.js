// Only the dedicated "Im Studio testen" action applies an example.
// Ordinary studio links restore the loop without changing a single note.
const sample = new URLSearchParams(location.hash.slice(1)).get('beispiel');
if (sample && Object.hasOwn(examples, sample)) {
    const {type, args} = examples[sample];
    let next;
    if (type === 'sequencer') {
        const active = pads.map(({dataset}) => Boolean(args.active?.[dataset.note]?.[dataset.step]));
        next = {...state, title: 'Fractal · Raster', active};
    } else if (type === 'synth') {
        next = {...state, title: 'Fractal · Klang', wave: args.shape};
    } else {
        const notes = (args.pattern || presets[0].dataset.pattern).split(' ');
        next = {
            ...presetState(presets[0]), ...args,
            active: pads.map(({dataset}) => notes[dataset.step - 1] === dataset.note),
        };
    }
    change(next, 'Beispiel geladen. „Zurück“ holt deinen Loop wieder.');
    window.history.replaceState(null, '', location.pathname);
}
