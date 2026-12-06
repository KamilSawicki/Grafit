import { nextTick, onUnmounted, watch } from 'vue';

function previewTops(preview) {
    const offset = preview.getBoundingClientRect().top - preview.scrollTop;
    const tops = new Map();

    for (const block of preview.querySelectorAll('[data-source-line]')) {
        const line = Number(block.dataset.sourceLine);

        if (!tops.has(line)) {
            tops.set(line, block.getBoundingClientRect().top - offset);
        }
    }

    return tops;
}

function anchors(editor, preview, editorTops) {
    const points = [[0, 0]];

    for (const [line, previewTop] of [...previewTops(preview)].sort(([a], [b]) => a - b)) {
        const editorTop = editorTops.get(line);
        const [lastEditor, lastPreview] = points.at(-1);

        if (editorTop !== undefined && editorTop > lastEditor && previewTop > lastPreview) {
            points.push([editorTop, previewTop]);
        }
    }

    const end = [editor.scrollHeight - editor.clientHeight, preview.scrollHeight - preview.clientHeight];
    while (points.length > 1 && (points.at(-1)[0] >= end[0] || points.at(-1)[1] >= end[1])) {
        points.pop();
    }
    points.push(end);

    return points;
}

function interpolate(points, value, from, to) {
    const next = points.findIndex((point) => point[from] >= value);

    if (next <= 0) {
        return next === 0 ? points[0][to] : points.at(-1)[to];
    }

    const [start, end] = [points[next - 1], points[next]];
    const ratio = end[from] === start[from] ? 0 : (value - start[from]) / (end[from] - start[from]);

    return start[to] + ratio * (end[to] - start[to]);
}

export function useScrollSync(editor, preview, content) {
    let elements = null;
    let ignored = new WeakMap();
    let frame = 0;

    function sync(source) {
        const editorElement = editor.value?.scrollElement();
        const previewElement = preview.value?.element;

        if (!editorElement || !previewElement) {
            return;
        }

        const points = anchors(editorElement, previewElement, editor.value.lineTops());
        const fromEditor = source === editorElement;
        const target = fromEditor ? previewElement : editorElement;
        const top = Math.round(interpolate(points, source.scrollTop, fromEditor ? 0 : 1, fromEditor ? 1 : 0));

        if (Math.abs(target.scrollTop - top) >= 1) {
            ignored.set(target, top);
            target.scrollTop = top;
        }
    }

    function onScroll(event) {
        const element = event.currentTarget;
        const expected = ignored.get(element);

        if (expected !== undefined) {
            ignored.delete(element);

            if (Math.abs(element.scrollTop - expected) <= 1) {
                return;
            }
        }

        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => sync(element));
    }

    function detach() {
        elements?.forEach((element) => element.removeEventListener('scroll', onScroll));
        elements = null;
        ignored = new WeakMap();
    }

    watch(
        () => [editor.value?.scrollElement(), preview.value?.element],
        ([editorElement, previewElement]) => {
            detach();

            if (editorElement && previewElement) {
                elements = [editorElement, previewElement];
                elements.forEach((element) => element.addEventListener('scroll', onScroll, { passive: true }));
            }
        },
        { flush: 'post' },
    );

    watch(content, async () => {
        await nextTick();
        const editorElement = editor.value?.scrollElement();

        if (editorElement) {
            sync(editorElement);
        }
    });

    onUnmounted(() => {
        detach();
        cancelAnimationFrame(frame);
    });
}
