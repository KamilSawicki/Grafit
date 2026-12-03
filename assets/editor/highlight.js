const HIDDEN = /#\[hidden\]\([^)]*\)\([^)]*\)/g;
const HEADING = /^#{1,6}\s/;
const QUOTE = /^\s*>/;
const LIST = /^(\s*)([-*+]|\d+[.)])(?=\s)/;
const CSS_TOKEN = /(\/\*[\s\S]*?(?:\*\/|$))|([^{};]+)(?=\{)|([\w-]+)(\s*:)([^;{}]*)|([{};])/g;

function escape(text) {
    return text.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
}

function token(type, text) {
    return text ? `<span class="token-${type}">${escape(text)}</span>` : '';
}

function markdownInline(line) {
    let html = '';
    let last = 0;

    for (const match of line.matchAll(HIDDEN)) {
        html += escape(line.slice(last, match.index)) + token('hidden', match[0]);
        last = match.index + match[0].length;
    }

    return html + escape(line.slice(last));
}

function markdownLine(line) {
    if (HEADING.test(line)) {
        return `<span class="token-heading">${markdownInline(line)}</span>`;
    }

    if (QUOTE.test(line)) {
        return `<span class="token-quote">${markdownInline(line)}</span>`;
    }

    const list = LIST.exec(line);
    if (list) {
        return escape(list[1]) + token('list', list[2]) + markdownInline(line.slice(list[0].length));
    }

    return markdownInline(line);
}

export function highlightMarkdown(text) {
    return text.split('\n').map(markdownLine).join('\n');
}

export function highlightCss(text) {
    let html = '';
    let last = 0;

    for (const match of text.matchAll(CSS_TOKEN)) {
        const [, comment, selector, property, colon, value, punctuation] = match;

        html += escape(text.slice(last, match.index));

        if (comment) {
            html += token('comment', comment);
        } else if (selector) {
            html += token('selector', selector);
        } else if (property) {
            html += token('property', property) + token('punctuation', colon) + token('value', value);
        } else {
            html += token('punctuation', punctuation);
        }

        last = match.index + match[0].length;
    }

    return html + escape(text.slice(last));
}
