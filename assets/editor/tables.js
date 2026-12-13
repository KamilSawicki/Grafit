import { lineIndexAt, splitLines } from '@/editor/context';

const ALIGNMENTS = { left: ':---', center: ':---:', right: '---:', none: '---' };

function splitCells(line) {
    const cells = [];
    let cell = '';

    for (let index = 0; index < line.length; index++) {
        const char = line[index];

        if (char === '\\' && line[index + 1] === '|') {
            cell += '\\|';
            index++;
        } else if (char === '|') {
            cells.push(cell);
            cell = '';
        } else {
            cell += char;
        }
    }

    cells.push(cell);

    if (line.trim().startsWith('|')) {
        cells.shift();
    }

    if (line.trim().endsWith('|') && !line.trim().endsWith('\\|')) {
        cells.pop();
    }

    return cells.map((value) => value.trim());
}

function alignmentOf(cell) {
    const left = cell.startsWith(':');
    const right = cell.endsWith(':');

    return left && right ? 'center' : left ? 'left' : right ? 'right' : 'none';
}

function columnAt(line, column) {
    let pipes = 0;

    for (let index = 0; index < column; index++) {
        if (line[index] === '|' && line[index - 1] !== '\\') {
            pipes++;
        }
    }

    return line.trimStart().startsWith('|') ? Math.max(0, pipes - 1) : pipes;
}

function parse(text, context, position) {
    const lines = splitLines(text);
    const rows = lines.slice(context.start, context.end + 1);
    const header = splitCells(rows[0].text);
    const width = header.length;
    const fit = (cells) => Array.from({ length: width }, (_, index) => cells[index] ?? '');
    const cursorLine = lineIndexAt(lines, position);

    return {
        from: rows[0].start,
        to: rows.at(-1).end,
        header,
        alignments: fit(splitCells(rows[1].text)).map(alignmentOf),
        body: rows.slice(2).map((row) => fit(splitCells(row.text))),
        row: cursorLine - context.start,
        column: Math.min(width - 1, columnAt(lines[cursorLine].text, position - lines[cursorLine].start)),
    };
}

function render(table, focus) {
    const lines = [table.header, table.alignments.map((alignment) => ALIGNMENTS[alignment]), ...table.body];
    let insert = '';
    let selection = null;

    lines.forEach((cells, row) => {
        insert += '|';

        cells.forEach((cell, column) => {
            insert += ' ';

            if (row === focus.row && column === focus.column) {
                selection = [table.from + insert.length, table.from + insert.length + cell.length];
            }

            insert += `${cell} |`;
        });

        insert += '\n';
    });

    return {
        from: table.from,
        to: table.to,
        insert: insert.slice(0, -1),
        selectionStart: selection[0],
        selectionEnd: selection[1],
    };
}

const bodyIndex = (row) => Math.max(0, row - 2);

export const TABLE_ACTIONS = {
    rowAbove(table) {
        const index = table.row < 2 ? 0 : bodyIndex(table.row);
        table.body.splice(
            index,
            0,
            table.header.map(() => ''),
        );

        return { row: index + 2, column: table.column };
    },
    rowBelow(table) {
        const index = table.row < 2 ? 0 : bodyIndex(table.row) + 1;
        table.body.splice(
            index,
            0,
            table.header.map(() => ''),
        );

        return { row: index + 2, column: table.column };
    },
    columnLeft(table, label) {
        return addColumn(table, table.column, label);
    },
    columnRight(table, label) {
        return addColumn(table, table.column + 1, label);
    },
    deleteRow(table) {
        if (table.row < 2) {
            return null;
        }

        table.body.splice(bodyIndex(table.row), 1);

        return { row: Math.min(table.row, table.body.length + 1), column: table.column };
    },
    deleteColumn(table) {
        if (table.header.length < 2) {
            return null;
        }

        for (const cells of [table.header, table.alignments, ...table.body]) {
            cells.splice(table.column, 1);
        }

        return { row: table.row, column: Math.min(table.column, table.header.length - 1) };
    },
    alignLeft: (table) => align(table, 'left'),
    alignCenter: (table) => align(table, 'center'),
    alignRight: (table) => align(table, 'right'),
};

function addColumn(table, index, label) {
    table.header.splice(index, 0, label(index + 1));
    table.alignments.splice(index, 0, 'none');
    table.body.forEach((cells) => cells.splice(index, 0, ''));

    return { row: 0, column: index };
}

function align(table, alignment) {
    table.alignments[table.column] = table.alignments[table.column] === alignment ? 'none' : alignment;

    return { row: table.row === 1 ? 0 : table.row, column: table.column };
}

/**
 * @param {(number: number) => string} label header of a new column
 *
 * @returns {{ from: number, to: number, insert: string, selectionStart: number, selectionEnd: number } | null}
 */
export function editTable(state, context, action, label) {
    const table = parse(state.text, context, state.start);
    const focus = TABLE_ACTIONS[action](table, label);

    return focus ? render(table, focus) : null;
}
