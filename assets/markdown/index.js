import MarkdownIt from 'markdown-it';
import { t } from '@/i18n';
import { highlightCode } from '@/markdown/code';

const HIDDEN_SOURCE = String.raw`#\[hidden\]\(([^)]*)\)\(([^)]*)\)`;
const HIDDEN_PATTERN = new RegExp(HIDDEN_SOURCE, 'g');
const HIDDEN_AT_POSITION = new RegExp(HIDDEN_SOURCE, 'y');

function hiddenRule(state, silent) {
    HIDDEN_AT_POSITION.lastIndex = state.pos;
    const match = HIDDEN_AT_POSITION.exec(state.src);

    if (!match) {
        return false;
    }

    if (!silent) {
        const token = state.push('hidden', 'span', 0);
        token.meta = { value: match[1], description: match[2] };
    }

    state.pos += match[0].length;

    return true;
}

const NOTE_KEY_PATTERN = /(?<![\p{L}\p{N}_-])(?:N-[1-9]\d*|(T-[1-9]\d*)(?:-[1-9]\d*)?)(?![\p{L}\p{N}_])/gu;
const TASK_MARKER = /^\[( |x|X)?\](?:\{([1-9]\d*)\})?(?:[ \t]+|$)/;

function linkNoteKeys(state) {
    if (!state.env.noteLink) {
        return;
    }

    for (const block of state.tokens) {
        if (block.type !== 'inline') {
            continue;
        }

        const children = [];
        let linkDepth = 0;

        for (const token of block.children) {
            linkDepth += token.type === 'link_open' ? 1 : token.type === 'link_close' ? -1 : 0;

            if (token.type !== 'text' || linkDepth > 0) {
                children.push(token);
                continue;
            }

            let position = 0;

            for (const match of token.content.matchAll(NOTE_KEY_PATTERN)) {
                const href = state.env.noteLink(match[0]);

                if (!href) {
                    continue;
                }

                if (match.index > position) {
                    children.push(textToken(state, token.content.slice(position, match.index), token.level));
                }

                const open = new state.Token('link_open', 'a', 1);
                open.attrs = [
                    ['href', href],
                    ['class', 'note-link'],
                    ['data-note-key', match[1] ?? match[0]],
                ];

                if (match[1] && match[1] !== match[0]) {
                    open.attrs.push(['data-task-key', match[0]]);
                }
                const close = new state.Token('link_close', 'a', -1);
                children.push(open, textToken(state, match[0], token.level + 1), close);
                position = match.index + match[0].length;
            }

            children.push(position === 0 ? token : textToken(state, token.content.slice(position), token.level));
        }

        block.children = children;
    }
}

function markTasks(state) {
    const tokens = state.tokens;

    for (let index = 0; index + 2 < tokens.length; index++) {
        const item = tokens[index];
        const inline = tokens[index + 2];

        if (item.type !== 'list_item_open' || tokens[index + 1].type !== 'paragraph_open' || inline.type !== 'inline') {
            continue;
        }

        const match = TASK_MARKER.exec(inline.content);

        if (!match || !stripPrefix(inline.children, match[0].length)) {
            continue;
        }

        const task = {
            line: item.map[0],
            done: match[1] === 'x' || match[1] === 'X',
            number: match[2] ? Number(match[2]) : null,
        };
        const key = task.number !== null && state.env.taskKey ? state.env.taskKey(task.number) : null;
        const checkbox = new state.Token('html_inline', '', 0);
        checkbox.content =
            `<input type="checkbox" class="task-checkbox" data-task-line="${task.line}"` +
            `${task.done ? ' checked' : ''}${state.env.interactiveTasks ? '' : ' disabled'}>` +
            (key
                ? `<span class="task-key" id="${markdown.utils.escapeHtml(key)}">${markdown.utils.escapeHtml(key)}</span>`
                : '');

        item.attrJoin('class', task.done ? 'task-item task-item--done' : 'task-item');
        item.meta = { ...item.meta, task };
        inline.children.unshift(checkbox);
    }
}

function stripPrefix(children, length) {
    const texts = [];
    let covered = 0;

    for (const child of children) {
        if (covered >= length) {
            break;
        }
        if (child.type !== 'text') {
            return false;
        }
        texts.push(child);
        covered += child.content.length;
    }

    if (covered < length) {
        return false;
    }

    let remaining = length;

    for (const child of texts) {
        const taken = Math.min(remaining, child.content.length);
        child.content = child.content.slice(taken);
        remaining -= taken;
    }

    return true;
}

function textToken(state, content, level) {
    const token = new state.Token('text', '', 0);
    token.content = content;
    token.level = level;

    return token;
}

const markdown = new MarkdownIt({
    html: false,
    linkify: false,
    typographer: false,
    highlight: (code, language) => highlightCode(code, language.toLowerCase()),
});

markdown.inline.ruler.before('link', 'hidden', hiddenRule);
markdown.core.ruler.push('tasks', markTasks);
markdown.core.ruler.push('note_links', linkNoteKeys);
markdown.core.ruler.push('source_lines', (state) => {
    if (!state.env.sourceLines) {
        return;
    }

    for (const token of state.tokens) {
        if (token.block && token.map && token.nesting !== -1) {
            token.attrSet('data-source-line', String(token.map[0]));
        }
    }
});
const defaultFence = markdown.renderer.rules.fence;

markdown.renderer.rules.fence = (tokens, index, options, env, renderer) => {
    const token = tokens[index];

    if (token.info.trim().split(/\s+/)[0].toLowerCase() !== 'mermaid') {
        return defaultFence(tokens, index, options, env, renderer);
    }

    token.attrJoin('class', 'diagram');
    token.attrSet('data-source', token.content);

    return `<div${renderer.renderAttrs(token)}><pre>${markdown.utils.escapeHtml(token.content)}</pre></div>\n`;
};

markdown.renderer.rules.hidden = (tokens, index, options, env) => {
    const { value, description } = tokens[index].meta;

    if (env.hiddenText) {
        return markdown.utils.escapeHtml(env.hiddenText({ value, description }));
    }

    const title = markdown.utils.escapeHtml(t('note.hidden.title', { description }));

    return `<span class="note-hidden" title="${title}">${markdown.utils.escapeHtml(value)}</span>`;
};

export function renderMarkdown(
    content,
    { hiddenText, noteLink, taskKey, interactiveTasks = false, sourceLines = false } = {},
) {
    return markdown.render(content, { hiddenText, noteLink, taskKey, interactiveTasks, sourceLines });
}

export function taskLines(content) {
    return markdown
        .parse(content, {})
        .filter((token) => token.meta?.task)
        .map((token) => token.meta.task);
}

export function countHidden(content) {
    return content.match(HIDDEN_PATTERN)?.length ?? 0;
}

export function countWords(content) {
    return content
        .replace(HIDDEN_PATTERN, ' ')
        .split(/\s+/)
        .filter((word) => /\p{L}|\p{N}/u.test(word)).length;
}
