import { t } from '@/i18n';

const CACHE_SIZE = 50;
const cache = new Map();
let loading = null;
let queue = Promise.resolve();
let counter = 0;

function loadMermaid() {
    loading ??= import('mermaid').then(({ default: mermaid }) => mermaid);

    return loading;
}

export function prefersDark() {
    const { theme } = document.documentElement.dataset;

    return theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
}

async function draw(source, dark) {
    const mermaid = await loadMermaid();
    mermaid.initialize({ startOnLoad: false, securityLevel: 'strict', theme: dark ? 'dark' : 'default' });

    try {
        await mermaid.parse(source);
        const { svg } = await mermaid.render(`diagram-${++counter}`, source);

        return { svg };
    } catch (error) {
        return { error: error?.message ?? String(error) };
    }
}

function show(diagram, { svg, error }) {
    if (svg) {
        diagram.innerHTML = svg;
        diagram.classList.remove('diagram--error');

        return;
    }

    const title = document.createElement('strong');
    title.textContent = t('note.diagram.error');
    const details = document.createElement('pre');
    details.textContent = error;

    diagram.replaceChildren(title, details);
    diagram.classList.add('diagram--error');
    diagram.setAttribute('role', 'alert');
}

export function renderDiagrams(root, { dark = false } = {}) {
    const diagrams = [...root.querySelectorAll('.diagram[data-source]')];

    if (diagrams.length === 0) {
        return Promise.resolve();
    }

    queue = queue.then(async () => {
        for (const diagram of diagrams) {
            const source = diagram.dataset.source;
            const key = `${dark ? 'dark' : 'light'}\n${source}`;

            if (!cache.has(key)) {
                cache.set(key, await draw(source, dark));

                if (cache.size > CACHE_SIZE) {
                    cache.delete(cache.keys().next().value);
                }
            }

            show(diagram, cache.get(key));
        }
    });

    return queue;
}
