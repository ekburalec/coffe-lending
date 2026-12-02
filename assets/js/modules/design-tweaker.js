import { notify } from './notify.js';

const FONTS = {
    cormorant: "'Cormorant Garamond', Georgia, serif",
    manrope: "'Manrope', system-ui, sans-serif",
    georgia: 'Georgia, serif',
    arial: 'Arial, sans-serif',
    system: 'system-ui, sans-serif',
};
const COLORS = { 'color-bg': '#f7f1e8', 'color-surface': '#eee3d5', 'color-accent': '#8b442d', 'color-heading': '#241b16', 'color-text': '#493b32' };
const DEFAULTS = { ...COLORS, pair: 'original', heading: 'cormorant', hero: 'inherit', body: 'manrope', weight: 500, tracking: -0.02, scale: 1, radius: 'original', density: 1, width: 1200, noise: false, opacity: 3, motion: true };

export function initDesignTweaker() {
    const panel = document.querySelector('[data-tweaker]');
    const opener = document.querySelector('[data-tweaker-open]');
    if (!panel || !opener) return;
    const form = panel.querySelector('[data-tweaker-form]');
    const root = document.documentElement;
    const baseline = getComputedStyle(root);
    const sizes = Object.fromEntries(['--space-8', '--space-9'].map(key => [key, baseline.getPropertyValue(key).trim()]));
    const original = new Map();
    const file = panel.querySelector('[data-tweaker-file]');
    let state = { ...DEFAULTS };
    let css = '';
    function restore() {
        for (const [key, value] of original) {
            if (value) root.style.setProperty(key, value);
            else root.style.removeProperty(key);
        }
        original.clear();
        root.classList.remove('is-tweaker-active', 'is-tweaker-still', 'is-tweaker-noisy');
    }
    function apply() {
        restore();
        const props = {};
        for (const [key, initial] of Object.entries(COLORS)) {
            if (state[key] !== initial) props['--' + key] = state[key];
        }
        if (state.heading !== DEFAULTS.heading) props['--font-heading'] = FONTS[state.heading];
        if (state.body !== DEFAULTS.body) props['--font-body'] = FONTS[state.body];
        if (state.hero !== 'inherit') props['--tweaker-hero-font'] = FONTS[state.hero];
        if (state.weight !== DEFAULTS.weight) props['--weight-heading'] = String(state.weight);
        if (state.tracking !== DEFAULTS.tracking) props['--tracking-heading'] = state.tracking + 'em';
        if (state.width !== DEFAULTS.width) props['--container-width'] = state.width + 'px';
        if (state.scale !== 1) props['--tweaker-text-scale'] = String(state.scale);
        if (state.density !== 1) {
            for (const [key, value] of Object.entries(sizes)) props[key] = 'calc(' + value + ' * ' + state.density + ')';
        }
        if (state.radius !== 'original') {
            for (const [key, value] of Object.entries({ sm: 12, md: 24, lg: 36, inner: 28 })) props['--radius-' + key] = (state.radius === 'square' ? 0 : value) + 'px';
        }
        if (state.noise) props['--tweaker-noise-opacity'] = String(state.opacity / 100);
        for (const [key, value] of Object.entries(props)) {
            original.set(key, root.style.getPropertyValue(key));
            root.style.setProperty(key, value);
        }
        root.classList.add('is-tweaker-active');
        root.classList.toggle('is-tweaker-still', !state.motion);
        root.classList.toggle('is-tweaker-noisy', state.noise);
        css = ':root {\n' + Object.entries(props).map(([key, value]) => '    ' + key + ': ' + value + ';').join('\n') + '\n}';
        if (state.hero !== 'inherit') css += '\n.hero__title { font-family: var(--tweaker-hero-font); }';
        if (state.scale !== 1) css += '\nhtml { font-size: calc(100% * var(--tweaker-text-scale)); }';
        if (!state.motion) css += '\n*, *::before, *::after { animation: none !important; transition: none !important; scroll-behavior: auto !important; }';
        if (state.noise) css += '\nbody::after { content: ""; position: fixed; inset: 0; pointer-events: none; z-index: 1; background-image: url("/assets/icons/design-noise.svg"); opacity: var(--tweaker-noise-opacity); }';
        for (const [key, value] of Object.entries(state)) {
            const field = form.elements.namedItem(key);
            if (field.type === 'checkbox') field.checked = value;
            else field.value = String(value);
            const output = panel.querySelector('[data-tweaker-value="' + key + '"]');
            if (output && field.type === 'color') output.value = String(value).toUpperCase();
            else if (output) output.value = ['scale', 'density'].includes(key) ? '× ' + Number(value).toFixed(2) : value + ({ tracking: ' em', width: ' px', opacity: ' %' }[key] || '');
        }
    }
    function close() {
        panel.hidden = true;
        opener.setAttribute('aria-expanded', 'false');
        opener.focus();
    }
    opener.hidden = false;
    opener.addEventListener('click', () => {
        panel.hidden = false;
        opener.setAttribute('aria-expanded', 'true');
        panel.querySelector('[data-tweaker-close]').focus();
    });
    panel.querySelector('[data-tweaker-close]').addEventListener('click', close);
    panel.addEventListener('keydown', event => { if (event.key === 'Escape') { event.stopPropagation(); close(); } });
    form.addEventListener('submit', event => event.preventDefault());
    form.addEventListener('input', event => {
        const field = event.target;
        if (!(field.name in DEFAULTS)) return;
        state[field.name] = field.type === 'checkbox' ? field.checked : field.type === 'range' ? Number(field.value) : field.value;
        if (field.name === 'pair' && state.pair !== 'custom') {
            const pairs = { original: ['cormorant', 'manrope'], sans: ['manrope', 'manrope'], serif: ['georgia', 'georgia'] };
            [state.heading, state.body] = pairs[state.pair];
            state.hero = 'inherit';
        } else if (['heading', 'body'].includes(field.name)) state.pair = 'custom';
        apply();
    });
    panel.querySelector('[data-tweaker-reset]').addEventListener('click', () => { state = { ...DEFAULTS }; apply(); notify('Исходный дизайн восстановлен', 'success'); });
    panel.querySelector('[data-tweaker-copy]').addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(css); notify('CSS скопирован', 'success'); }
        catch { notify('Не удалось скопировать CSS. Используйте экспорт.', 'error'); }
    });
    panel.querySelector('[data-tweaker-export]').addEventListener('click', () => {
        const url = URL.createObjectURL(new Blob([JSON.stringify({ version: 1, settings: state, css }, null, 2)], { type: 'application/json' }));
        const link = document.createElement('a');
        link.href = url; link.download = 'coffee-design.json'; link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
    panel.querySelector('[data-tweaker-import]').addEventListener('click', () => file.click());
    file.addEventListener('change', async () => {
        try {
            const selected = file.files[0];
            if (!selected) return;
            if (selected.size > 32768) throw new Error('size');
            const data = JSON.parse(await selected.text());
            if (data.version !== 1 || !data.settings || typeof data.settings !== 'object') throw new Error('format');
            const next = { ...DEFAULTS };
            for (const key of Object.keys(DEFAULTS)) {
                const value = data.settings[key] ?? COLORS[key];
                const field = form.elements.namedItem(key);
                if (field.type === 'color') {
                    if (typeof value !== 'string' || !/^#[0-9a-f]{6}$/i.test(value)) throw new Error(key);
                } else if (field.type === 'checkbox') {
                    if (typeof value !== 'boolean') throw new Error(key);
                } else if (field.type === 'range') {
                    if (typeof value !== 'number' || !Number.isFinite(value) || value < Number(field.min) || value > Number(field.max)) throw new Error(key);
                } else if (![...field.options].some(option => option.value === value)) throw new Error(key);
                next[key] = value;
            }
            state = next; apply(); notify('Настройки импортированы', 'success');
        } catch { notify('Не удалось импортировать настройки: проверьте JSON-файл твикера.', 'error'); }
        finally { file.value = ''; }
    });
    apply();
    if (new URLSearchParams(window.location.search).get('tweaker') === '1') opener.click();
}
