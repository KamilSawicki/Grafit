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

const markdown = new MarkdownIt({
    html: false,
    linkify: false,
    typographer: false,
    highlight: (code, language) => highlightCode(code, language.toLowerCase()),
});

markdown.inline.ruler.before('link', 'hidden', hiddenRule);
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
markdown.renderer.rules.hidden = (tokens, index, options, env) => {
    const { value, description } = tokens[index].meta;

    if (env.hiddenText) {
        return markdown.utils.escapeHtml(env.hiddenText({ value, description }));
    }

    const title = markdown.utils.escapeHtml(t('note.hidden.title', { description }));

    return `<span class="note-hidden" title="${title}">${markdown.utils.escapeHtml(value)}</span>`;
};

export function renderMarkdown(content, { hiddenText, sourceLines = false } = {}) {
    return markdown.render(content, { hiddenText, sourceLines });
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
