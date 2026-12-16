import { taskLines } from '@/markdown';

const TASK_LINE = /^([ \t]*)((?:[-*+]|\d+[.)])[ \t]+)\[( |x|X)?\](?:\{([1-9]\d*)\})?(?:[ \t]+(.*)|$)/;

function splitLines(content) {
    return content.split('\n');
}

function indentWidth(indent) {
    return indent.replace(/\t/g, '    ').length;
}

export function formatTask({ indent, bullet, done, number, text }) {
    return `${indent}${bullet}[${done ? 'x' : ' '}]${number === null ? '' : `{${number}}`} ${text}`;
}

export function parseTaskLine(line) {
    const match = TASK_LINE.exec(line);

    if (!match) {
        return null;
    }

    return {
        indent: match[1],
        bullet: match[2],
        done: match[3] === 'x' || match[3] === 'X',
        number: match[4] ? Number(match[4]) : null,
        text: match[5] ?? '',
    };
}

/**
 * Tasks in the order of the content, with the source line and the nesting depth among tasks.
 */
export function tasksOf(content) {
    const lines = splitLines(content);
    const tasks = [];
    const ancestors = [];

    for (const { line } of taskLines(content)) {
        const task = parseTaskLine(lines[line] ?? '');

        if (task === null) {
            continue;
        }

        const width = indentWidth(task.indent);

        while (ancestors.length > 0 && ancestors.at(-1) >= width) {
            ancestors.pop();
        }

        tasks.push({ ...task, line, depth: ancestors.length });
        ancestors.push(width);
    }

    return tasks;
}

/**
 * Gives a number to every task without one or with a number used earlier in the list and writes all tasks in the canonical form.
 */
export function numberTasks(content, lastTask) {
    const lines = splitLines(content);
    const tasks = tasksOf(content);
    const seen = new Set();
    let last = Math.max(lastTask, ...tasks.map((task) => task.number ?? 0));

    for (const task of tasks) {
        const number = task.number === null || seen.has(task.number) ? ++last : task.number;
        seen.add(number);
        lines[task.line] = formatTask({ ...task, number });
    }

    return { content: lines.join('\n'), lastTask: last };
}

export function updateTask(content, line, changes) {
    const lines = splitLines(content);
    const task = parseTaskLine(lines[line] ?? '');

    if (task === null) {
        return content;
    }

    lines[line] = formatTask({ ...task, ...changes });

    return lines.join('\n');
}

export function toggleTask(content, line) {
    const task = parseTaskLine(splitLines(content)[line] ?? '');

    return task === null ? content : updateTask(content, line, { done: !task.done });
}

function subtreeEnd(lines, line) {
    const width = indentWidth(parseTaskLine(lines[line]).indent);
    let end = line + 1;

    while (end < lines.length && (lines[end].trim() === '' || indentWidth(/^[ \t]*/.exec(lines[end])[0]) > width)) {
        end++;
    }

    while (end > line + 1 && lines[end - 1].trim() === '') {
        end--;
    }

    return end;
}

/**
 * Inserts a task after the given task and its subtasks, at the same level, or at the end of the content when line is null.
 */
export function insertTask(content, line, task) {
    const lines = content === '' ? [] : splitLines(content);

    if (line === null) {
        const at = lines.length > 0 && lines.at(-1) === '' ? lines.length - 1 : lines.length;
        lines.splice(at, 0, formatTask({ indent: '', bullet: '- ', done: false, text: '', ...task }));

        return { content: lines.join('\n'), line: at };
    }

    const current = parseTaskLine(lines[line]);
    const at = subtreeEnd(lines, line);
    lines.splice(at, 0, formatTask({ ...current, done: false, text: '', ...task }));

    return { content: lines.join('\n'), line: at };
}

export function removeTask(content, line) {
    const lines = splitLines(content);
    lines.splice(line, 1);

    return lines.join('\n');
}

function shiftSubtree(lines, line, from, to) {
    const end = subtreeEnd(lines, line);

    for (let index = line; index < end; index++) {
        if (lines[index].trim() === '') {
            continue;
        }

        const indent = /^[ \t]*/.exec(lines[index])[0];
        const rest = indentWidth(indent) - indentWidth(from);
        lines[index] = ' '.repeat(Math.max(0, indentWidth(to) + rest)) + lines[index].slice(indent.length);
    }
}

/**
 * Moves the task with its subtasks under the previous task at the same level. Returns null when there is none.
 */
export function indentTask(content, line) {
    const tasks = tasksOf(content);
    const index = tasks.findIndex((task) => task.line === line);
    const previous = tasks
        .slice(0, Math.max(0, index))
        .reverse()
        .find((task) => task.depth <= tasks[index].depth);

    if (index === -1 || !previous || previous.depth !== tasks[index].depth) {
        return null;
    }

    const lines = splitLines(content);
    shiftSubtree(lines, line, tasks[index].indent, ' '.repeat(indentWidth(previous.indent) + previous.bullet.length));

    return lines.join('\n');
}

/**
 * Moves the task with its subtasks one level up. Returns null for a top-level task.
 */
export function outdentTask(content, line) {
    const tasks = tasksOf(content);
    const index = tasks.findIndex((task) => task.line === line);

    if (index === -1 || tasks[index].depth === 0) {
        return null;
    }

    const parent = tasks
        .slice(0, index)
        .reverse()
        .find((task) => task.depth < tasks[index].depth);
    const lines = splitLines(content);
    shiftSubtree(lines, line, tasks[index].indent, parent.indent);

    return lines.join('\n');
}

/**
 * Moves the task with its subtasks before or after the target task (after its subtasks), at the target's level.
 * Returns null when the target is the task itself or one of its subtasks.
 */
export function moveTask(content, line, targetLine, position) {
    const lines = splitLines(content);
    const task = parseTaskLine(lines[line] ?? '');
    const target = parseTaskLine(lines[targetLine] ?? '');
    const end = task && subtreeEnd(lines, line);

    if (task === null || target === null || (targetLine >= line && targetLine < end)) {
        return null;
    }

    const shift = indentWidth(target.indent) - indentWidth(task.indent);
    const block = lines.splice(line, end - line).map((text) => {
        if (text.trim() === '') {
            return text;
        }

        const indent = /^[ \t]*/.exec(text)[0];

        return ' '.repeat(Math.max(0, indentWidth(indent) + shift)) + text.slice(indent.length);
    });
    const targetIndex = targetLine > line ? targetLine - block.length : targetLine;
    const at = position === 'before' ? targetIndex : subtreeEnd(lines, targetIndex);
    lines.splice(at, 0, ...block);

    return { content: lines.join('\n'), line: at };
}

/**
 * Maps a caret position from the old content to the new one when only parts of single lines changed, e.g. after numbering tasks.
 */
export function mapPosition(before, after, position) {
    const oldLines = splitLines(before);
    const newLines = splitLines(after);

    if (oldLines.length !== newLines.length) {
        return Math.min(position, after.length);
    }

    let line = 0;
    let offset = position;

    while (line < oldLines.length - 1 && offset > oldLines[line].length) {
        offset -= oldLines[line].length + 1;
        line++;
    }

    const oldLine = oldLines[line];
    const newLine = newLines[line];
    let common = 0;

    while (common < oldLine.length && oldLine[common] === newLine[common]) {
        common++;
    }

    const column = offset <= common ? offset : offset + newLine.length - oldLine.length;
    const start = newLines.slice(0, line).reduce((sum, text) => sum + text.length + 1, 0);

    return start + Math.max(0, Math.min(column, newLine.length));
}
