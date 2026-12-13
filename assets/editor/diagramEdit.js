import { splitLines } from '@/editor/context';
import { fillTemplate } from '@/editor/diagrams';

const INDENT = '    ';
const IDENTIFIER = /^[A-Za-z_][\w-]*$/;

const indentOf = (text) => text.match(/^\s*/)[0];

function freshId(prefix, used) {
    let number = 1;

    while (used.includes(`${prefix}${number}`)) {
        number++;
    }

    return `${prefix}${number}`;
}

const otherThan = (ids, id) => ids.findLast((candidate) => candidate !== id) ?? id;

function flowchartIds(text) {
    const trimmed = text.trim();

    if (/^(%%|style|classDef|class|click|linkStyle|subgraph|end|direction|flowchart|graph)\b/.test(trimmed)) {
        return [];
    }

    return trimmed
        .replace(/"[^"]*"/g, ' ')
        .replace(/(--|==|-\.)\s+[^\n]*?\s+(-->|---|==>|\.->)/g, ' --> ')
        .replace(/\[[^\]]*\]|\([^)]*\)|\{[^}]*\}|\|[^|]*\||(?<=\w)>[^\]]*\]/g, ' ')
        .split(/[\s&;]+|[-=.ox<>]{2,}/)
        .filter((token) => IDENTIFIER.test(token));
}

function stateIds(text) {
    const trimmed = text.trim();

    if (/^(%%|stateDiagram|note|direction|classDef|class)\b/.test(trimmed)) {
        return [];
    }

    const alias = trimmed.match(/^state\s+"[^"]*"\s+as\s+([\w-]+)/);

    if (alias) {
        return [alias[1]];
    }

    return trimmed
        .replace(/^state\s+/, '')
        .replace(/:.*$/, '')
        .split(/\s*-->\s*|\s+/)
        .filter((token) => IDENTIFIER.test(token) && token !== '{' && token !== '}');
}

function sequenceIds(text) {
    const declared = text.match(/^\s*(?:participant|actor)\s+([\w-]+)/);

    if (declared) {
        return [declared[1]];
    }

    const message = text.match(/^\s*(\w+)\s*[-<>x)+]+\s*(\w+)\s*:/);

    return message ? [message[1], message[2]] : [];
}

function erIds(text) {
    const entity = text.match(/^\s*([\w-]+)\s*(\[[^\]]*\])?\s*\{/);

    if (entity) {
        return [entity[1]];
    }

    const relation = text.match(/^\s*([\w-]+)\s+[|}o]{1,2}(?:--|\.\.)[|{o]{1,2}\s+([\w-]+)/);

    return relation ? [relation[1], relation[2]] : [];
}

const GANTT_KEYWORDS = ['crit', 'done', 'active', 'milestone'];

function ganttIds(text) {
    const metadata = text.match(/:([^:]*)$/);

    if (!metadata || /^\s*(title|dateFormat|axisFormat|section|excludes|todayMarker|tickInterval)\b/.test(text)) {
        return [];
    }

    return metadata[1]
        .split(',')
        .map((part) => part.trim())
        .filter((part) => IDENTIFIER.test(part) && !GANTT_KEYWORDS.includes(part));
}

function diagram(state, context) {
    const lines = splitLines(state.text);
    const first = context.start + 1;
    const last = Math.min(context.end, lines.length) - 1;
    const line = Math.min(Math.max(context.line, first), last);
    const contentIndent =
        indentOf(lines.slice(first + 1, last + 1).find((candidate) => candidate.text.trim())?.text ?? INDENT) || INDENT;

    return {
        lines,
        first,
        last,
        line,
        onHeader: context.line <= first || context.line > last,
        contentIndent,
        ids: (parse) => lines.slice(first, last + 1).flatMap((candidate) => parse(candidate.text)),
        idsOn: (parse) => parse(lines[line].text),
    };
}

function insertAfter(state, lines, index, templateLines, resolve, select = null) {
    const { source, selection } = fillTemplate(templateLines, resolve, select);
    const from = lines[index].end;

    return {
        from,
        to: from,
        insert: `\n${source}`,
        selectionStart: from + 1 + selection[0],
        selectionEnd: from + 1 + selection[1],
    };
}

function simpleInsert(d, state, templates, values, label, select = null) {
    const indent = d.onHeader ? d.contentIndent : indentOf(d.lines[d.line].text) || d.contentIndent;
    const at = d.onHeader ? d.last : d.line;

    return insertAfter(
        state,
        d.lines,
        at,
        templates.map((template) => indent + template),
        (name) => values[name] ?? label(name),
        select,
    );
}

function entityBlock(d) {
    if (d.onHeader) {
        return null;
    }

    for (let index = d.line; index >= d.first; index--) {
        const text = d.lines[index].text;

        if (index < d.line && text.trim() === '}') {
            return null;
        }

        if (/\{\s*$/.test(text)) {
            let end = index + 1;

            while (end <= d.last && d.lines[end].text.trim() !== '}') {
                end++;
            }

            return end <= d.last && d.line <= end ? { start: index, end, id: erIds(text)[0] } : null;
        }
    }

    return null;
}

function mindmapSubtreeEnd(d) {
    const indent = indentOf(d.lines[d.line].text).length;
    let end = d.line;

    while (end < d.last && (d.lines[end + 1].text.trim() === '' || indentOf(d.lines[end + 1].text).length > indent)) {
        end++;
    }

    return end;
}

export const DIAGRAM_ACTIONS = {
    flowchart: {
        node(d, state, label) {
            return simpleInsert(d, state, ['%id%[%node%]'], { id: freshId('N', d.ids(flowchartIds)) }, label, 'node');
        },
        decision(d, state, label) {
            return simpleInsert(
                d,
                state,
                ['%id%{%decision%}'],
                { id: freshId('N', d.ids(flowchartIds)) },
                label,
                'decision',
            );
        },
        link(d, state, label) {
            const ids = d.ids(flowchartIds);
            const from = d.idsOn(flowchartIds)[0] ?? ids[0];

            return from
                ? simpleInsert(d, state, ['%from% --> %to%'], { from, to: otherThan(ids, from) }, label, 'to')
                : null;
        },
        next(d, state, label) {
            const ids = d.ids(flowchartIds);
            const from = d.idsOn(flowchartIds).at(-1) ?? ids.at(-1);

            return from
                ? simpleInsert(d, state, ['%from% --> %id%[%node%]'], { from, id: freshId('N', ids) }, label, 'node')
                : null;
        },
    },
    sequence: {
        participant(d, state, label) {
            return simpleInsert(
                d,
                state,
                ['participant %id% as %participant%'],
                { id: freshId('P', d.ids(sequenceIds)) },
                label,
                'participant',
            );
        },
        message(d, state, label) {
            const ids = [...new Set(d.ids(sequenceIds))];
            const current = d.lines[d.line].text.match(/^\s*(\w+)\s*[-<>x)+]+\s*(\w+)\s*:/);
            const [from, to] = current ? [current[2], current[1]] : [ids[0], ids[1] ?? ids[0]];

            return from ? simpleInsert(d, state, ['%from%->>%to%: %message%'], { from, to }, label, 'message') : null;
        },
        note(d, state, label) {
            const who = d.idsOn(sequenceIds)[0] ?? d.ids(sequenceIds)[0];

            return who ? simpleInsert(d, state, ['Note right of %who%: %note%'], { who }, label, 'note') : null;
        },
    },
    state: {
        state(d, state, label) {
            return simpleInsert(d, state, ['%id%: %state%'], { id: freshId('s', d.ids(stateIds)) }, label, 'state');
        },
        transition(d, state, label) {
            const ids = [...new Set(d.ids(stateIds))];
            const from = d.idsOn(stateIds).at(-1) ?? ids[0];

            return from
                ? simpleInsert(d, state, ['%from% --> %to%'], { from, to: otherThan(ids, from) }, label, 'to')
                : null;
        },
    },
    er: {
        entity(d, state, label) {
            const block = entityBlock(d);
            const at = block ? block.end : d.onHeader ? d.last : d.line;
            const indent = block
                ? indentOf(d.lines[block.start].text)
                : d.onHeader
                  ? d.contentIndent
                  : indentOf(d.lines[d.line].text) || d.contentIndent;
            const values = { id: freshId('e', d.ids(erIds)) };

            return insertAfter(
                state,
                d.lines,
                at,
                [`${indent}%id%["%entity%"] {`, `${indent}${INDENT}string %attribute%`, `${indent}}`],
                (name) => values[name] ?? label(name),
                'entity',
            );
        },
        attribute(d, state, label) {
            const block = entityBlock(d);

            if (!block) {
                return null;
            }

            const indent = indentOf(d.lines[block.start].text) + INDENT;
            const at = d.line === block.end ? block.end - 1 : d.line;

            return insertAfter(state, d.lines, at, [`${indent}string %attribute%`], label, 'attribute');
        },
        relation(d, state, label) {
            const ids = [...new Set(d.ids(erIds))];
            const from = entityBlock(d)?.id ?? d.idsOn(erIds)[0] ?? ids[0];

            if (!from) {
                return null;
            }

            const block = entityBlock(d);
            const at = block ? block.end : d.onHeader ? d.last : d.line;
            const indent = block
                ? indentOf(d.lines[block.start].text)
                : d.onHeader
                  ? d.contentIndent
                  : indentOf(d.lines[d.line].text) || d.contentIndent;
            const values = { from, to: otherThan(ids, from) };

            return insertAfter(
                state,
                d.lines,
                at,
                [`${indent}%from% ||--o{ %to% : "%relation%"`],
                (name) => values[name] ?? label(name),
                'relation',
            );
        },
    },
    gantt: {
        section(d, state, label) {
            return simpleInsert(d, state, ['section %stage%'], {}, label, 'stage');
        },
        task(d, state, label) {
            return ganttItem(d, state, label, 'task', 't', '%task% :%id%, %start%, 3d');
        },
        milestone(d, state, label) {
            return ganttItem(d, state, label, 'milestone', 'm', '%milestone% :milestone, %id%, %start%, 0d');
        },
    },
    mindmap: {
        child(d, state, label) {
            const at = d.onHeader ? d.first + 1 : d.line;

            if (at > d.last) {
                return null;
            }

            return insertAfter(state, d.lines, at, [`${indentOf(d.lines[at].text)}${INDENT}%idea%`], label);
        },
        sibling(d, state, label) {
            if (d.onHeader || d.line <= d.first + 1) {
                return null;
            }

            return insertAfter(
                state,
                d.lines,
                mindmapSubtreeEnd(d),
                [`${indentOf(d.lines[d.line].text)}%idea%`],
                label,
            );
        },
    },
};

function ganttItem(d, state, label, select, prefix, template) {
    const before = d.lines.slice(d.first, d.line + 1).flatMap((candidate) => ganttIds(candidate.text));
    const previous = before.at(-1);
    const values = {
        id: freshId(prefix, d.ids(ganttIds)),
        start: previous ? `after ${previous}` : new Date().toISOString().slice(0, 10),
    };

    return simpleInsert(d, state, [template], values, label, select);
}

/**
 * @param {(name: string) => string} label text of a placeholder
 *
 * @returns {{ from: number, to: number, insert: string, selectionStart: number, selectionEnd: number } | null}
 */
export function editDiagram(state, context, action, label) {
    return DIAGRAM_ACTIONS[context.type][action](diagram(state, context), state, label);
}
