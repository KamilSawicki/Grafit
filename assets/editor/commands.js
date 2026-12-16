import { DIAGRAM_TYPES, diagramSource } from '@/editor/diagrams';
import { t } from '@/i18n';

const LIST_MARKER = /^(\s*)(- \[[ x]\](?:\{\d+\})? |[-*] |(\d+)\. |> )(.*)$/;
const ANY_PREFIX = /^(\s*)(- \[[ x]\](?:\{\d+\})? |[-*] |\d+\. |> )/;

function lineBounds(text, start, end) {
    const lineStart = text.lastIndexOf('\n', start - 1) + 1;
    const lineEnd = text.indexOf('\n', end);

    return { lineStart, lineEnd: lineEnd === -1 ? text.length : lineEnd };
}

function replaceLines(state, transform) {
    const { lineStart, lineEnd } = lineBounds(state.text, state.start, state.end);
    const insert = transform(state.text.slice(lineStart, lineEnd).split('\n')).join('\n');

    return { from: lineStart, to: lineEnd, insert, selectionStart: lineStart + insert.length };
}

export function wrap(state, before, after, placeholder) {
    const selected = state.text.slice(state.start, state.end) || placeholder;
    const selectionStart = state.start + before.length;

    return {
        from: state.start,
        to: state.end,
        insert: before + selected + after,
        selectionStart,
        selectionEnd: selectionStart + selected.length,
    };
}

export function toggleHeading(state, level) {
    return replaceLines({ ...state, end: state.start }, ([line]) => {
        const text = line.replace(/^#{1,6}\s+/, '');
        const currentLevel = line.match(/^(#{1,6})\s/)?.[1].length;

        return [currentLevel === level ? text : `${'#'.repeat(level)} ${text}`];
    });
}

const LIST_KINDS = {
    bullet: { marker: () => '- ', has: (line) => /^- (?!\[)/.test(line) },
    ordered: { marker: (index) => `${index + 1}. `, has: (line) => /^\d+\. /.test(line) },
    task: { marker: () => '- [ ] ', has: (line) => /^- \[[ x]\](?:\{\d+\})? /.test(line) },
    quote: { marker: () => '> ', has: (line) => line.startsWith('> ') },
};

export function toggleLinePrefix(state, kind) {
    const { marker, has } = LIST_KINDS[kind];

    return replaceLines(state, (lines) => {
        const strip = (line) => line.replace(ANY_PREFIX, '$1');

        return lines.every(has) ? lines.map(strip) : lines.map((line, index) => marker(index) + strip(line));
    });
}

export function insertText(state, text) {
    return { from: state.start, to: state.end, insert: text, selectionStart: state.start + text.length };
}

function blockPadding(state) {
    const before = state.text.slice(0, state.start);
    const after = state.text.slice(state.end);

    return {
        prefix: !before || before.endsWith('\n\n') ? '' : before.endsWith('\n') ? '\n' : '\n\n',
        suffix: !after ? '\n' : after.startsWith('\n\n') ? '' : after.startsWith('\n') ? '\n' : '\n\n',
    };
}

export function insertTable(state, columns = 2) {
    const { prefix, suffix } = blockPadding(state);
    const headers = Array.from({ length: columns }, (_, index) =>
        t('editor.placeholder.column', { number: index + 1 }),
    );
    const row = (cells) => `| ${cells.join(' | ')} |`;
    const table = [row(headers), row(headers.map(() => '---')), row(headers.map(() => ' '))].join('\n');
    const selectionStart = state.start + prefix.length + '| '.length;

    return {
        ...insertText(state, prefix + table + suffix),
        selectionStart,
        selectionEnd: selectionStart + headers[0].length,
    };
}

export function insertDiagram(state, type) {
    const { prefix, suffix } = blockPadding(state);
    const { source, selection } = diagramSource(type, (name) => t(`editor.diagram.labels.${name}`));
    const opening = '```mermaid\n';
    const offset = state.start + prefix.length + opening.length;

    return {
        ...insertText(state, `${prefix}${opening}${source}\n\`\`\`${suffix}`),
        selectionStart: offset + selection[0],
        selectionEnd: offset + selection[1],
    };
}

const INDENT = '    ';

const OUTDENT = /^(\t| {1,4})/;

function selectedLines(state) {
    const end = state.end > state.start && state.text[state.end - 1] === '\n' ? state.end - 1 : state.end;

    return lineBounds(state.text, state.start, end);
}

export function indent(state) {
    const { lineStart, lineEnd } = selectedLines(state);

    if (state.start === state.end && !LIST_MARKER.test(state.text.slice(lineStart, lineEnd))) {
        return insertText(state, INDENT);
    }

    return shiftLines(state, (line) => INDENT + line);
}

export function outdent(state) {
    return shiftLines(state, (line) => line.replace(OUTDENT, ''));
}

function shiftLines(state, transform) {
    const { lineStart, lineEnd } = selectedLines(state);
    const lines = state.text.slice(lineStart, lineEnd).split('\n');
    const changed = lines.map(transform);
    const insert = changed.join('\n');
    const firstShift = changed[0].length - lines[0].length;
    const selectionStart = Math.max(lineStart, state.start + firstShift);
    const selectionEnd = state.end + insert.length - (lineEnd - lineStart);

    return {
        from: lineStart,
        to: lineEnd,
        insert,
        selectionStart,
        selectionEnd: Math.max(selectionStart, selectionEnd),
    };
}

export function continueList(state) {
    if (state.start !== state.end) {
        return null;
    }

    const { lineStart, lineEnd } = lineBounds(state.text, state.start, state.start);
    const match = state.text.slice(lineStart, lineEnd).match(LIST_MARKER);

    if (!match) {
        return null;
    }

    const [, indent, marker, number, rest] = match;

    if (!rest.trim()) {
        return { from: lineStart, to: lineEnd, insert: '', selectionStart: lineStart };
    }

    const nextMarker = number ? `${Number(number) + 1}. ` : marker.startsWith('- [') ? '- [ ] ' : marker;

    return insertText(state, `\n${indent}${nextMarker}`);
}

export const COMMANDS = {
    heading1: (state) => toggleHeading(state, 1),
    heading2: (state) => toggleHeading(state, 2),
    heading3: (state) => toggleHeading(state, 3),
    bold: (state) => wrap(state, '**', '**', t('editor.placeholder.text')),
    italic: (state) => wrap(state, '*', '*', t('editor.placeholder.text')),
    strikethrough: (state) => wrap(state, '~~', '~~', t('editor.placeholder.text')),
    inlineCode: (state) => wrap(state, '`', '`', t('editor.placeholder.code')),
    bulletList: (state) => toggleLinePrefix(state, 'bullet'),
    orderedList: (state) => toggleLinePrefix(state, 'ordered'),
    taskList: (state) => toggleLinePrefix(state, 'task'),
    quote: (state) => toggleLinePrefix(state, 'quote'),
    codeBlock: (state) => wrap(state, '```\n', '\n```', t('editor.placeholder.code')),
    horizontalRule: (state) => insertText(state, '\n---\n'),
    table: (state) => insertTable(state),
    ...Object.fromEntries(DIAGRAM_TYPES.map((type) => [`diagram:${type}`, (state) => insertDiagram(state, type)])),
    link: (state) => wrap(state, '[', '](https://)', t('editor.placeholder.text')),
    hidden: (state) => insertHidden(state),
};

export function hiddenMarker(value, description) {
    const clean = (text) => text.replace(/[()]/g, '');

    return `#[hidden](${clean(value)})(${clean(description)})`;
}

export function insertHidden(state) {
    const selected = state.text.slice(state.start, state.end).replace(/[()]/g, '');
    const value = selected || t('editor.placeholder.hidden_value');
    const description = t('editor.placeholder.hidden_description');
    const valueStart = state.start + '#[hidden]('.length;
    const descriptionStart = valueStart + value.length + ')('.length;

    return {
        ...insertText(state, hiddenMarker(value, description)),
        selectionStart: selected ? descriptionStart : valueStart,
        selectionEnd: selected ? descriptionStart + description.length : valueStart + value.length,
    };
}
