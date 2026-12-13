const FENCE = /^ {0,3}(`{3,}|~{3,})\s*([^\s`]*)/;
const TABLE_SEPARATOR = /^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/;

const DIAGRAM_HEADERS = [
    [/^(flowchart|graph)\b/, 'flowchart'],
    [/^sequenceDiagram\b/, 'sequence'],
    [/^stateDiagram(-v2)?\b/, 'state'],
    [/^erDiagram\b/, 'er'],
    [/^gantt\b/, 'gantt'],
    [/^mindmap\b/, 'mindmap'],
];

export function splitLines(text) {
    const lines = [];
    let start = 0;

    for (const line of text.split('\n')) {
        lines.push({ text: line, start, end: start + line.length });
        start += line.length + 1;
    }

    return lines;
}

export function lineIndexAt(lines, position) {
    return Math.max(
        0,
        lines.findIndex((line) => position <= line.end),
    );
}

function fencedBlocks(lines) {
    const blocks = [];
    let open = null;

    lines.forEach((line, index) => {
        const match = line.text.match(FENCE);

        if (!match) {
            return;
        }

        if (open === null) {
            open = { start: index, marker: match[1], info: match[2].toLowerCase() };
        } else if (match[1][0] === open.marker[0] && match[1].length >= open.marker.length && match[2] === '') {
            blocks.push({ ...open, end: index });
            open = null;
        }
    });

    if (open !== null) {
        blocks.push({ ...open, end: lines.length });
    }

    return blocks;
}

function diagramType(lines, block) {
    for (let index = block.start + 1; index < block.end; index++) {
        const text = lines[index].text.trim();

        if (text === '' || text.startsWith('%%')) {
            continue;
        }

        return DIAGRAM_HEADERS.find(([pattern]) => pattern.test(text))?.[1] ?? null;
    }

    return null;
}

const isTableRow = (line) => line !== undefined && line.text.includes('|') && line.text.trim() !== '';

function tableAt(lines, index) {
    if (!isTableRow(lines[index])) {
        return null;
    }

    let start = index;
    let end = index;

    while (isTableRow(lines[start - 1])) {
        start--;
    }

    while (isTableRow(lines[end + 1])) {
        end++;
    }

    if (end - start < 1 || !TABLE_SEPARATOR.test(lines[start + 1].text)) {
        return null;
    }

    return { start, end };
}

/**
 * Describes the structure the cursor is in: a Markdown table or a Mermaid diagram.
 *
 * @returns {{ kind: 'table', start: number, end: number, line: number }
 *   | { kind: 'diagram', type: string, start: number, end: number, line: number }
 *   | null} line indexes; for a diagram start and end are its fence lines
 */
export function editorContext(text, position) {
    const lines = splitLines(text);
    const line = lineIndexAt(lines, position);
    const block = fencedBlocks(lines).find((candidate) => line >= candidate.start && line <= candidate.end);

    if (block) {
        const type = block.info === 'mermaid' ? diagramType(lines, block) : null;

        return type ? { kind: 'diagram', type, start: block.start, end: block.end, line } : null;
    }

    const table = tableAt(lines, line);

    return table ? { kind: 'table', ...table, line } : null;
}
