import { highlightCode } from '@/markdown/code';

const HIDDEN = /#\[hidden\]\([^)]*\)\([^)]*\)/g;
const HEADING = /^#{1,6}\s/;
const FENCE = /^ {0,3}(`{3,}|~{3,})\s*([^\s`]*)/;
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

function lineMark(index) {
    return `<span data-line="${index}"></span>`;
}

function isClosingFence(line, open) {
    const match = FENCE.exec(line);

    return (
        match !== null &&
        match[1][0] === open[0] &&
        match[1].length >= open.length &&
        !match[2] &&
        !line.slice(match[0].length).trim()
    );
}

function codeBlock(lines, language) {
    const code = lines.join('\n');
    const hasHidden = code.match(HIDDEN) !== null;
    const highlighted = language && !hasHidden ? highlightCode(code, language.toLowerCase()) : '';

    return highlighted || lines.map(markdownInline).join('\n');
}

export function highlightMarkdown(text) {
    const lines = text.split('\n');
    const html = [];

    for (let index = 0; index < lines.length; index++) {
        const fence = FENCE.exec(lines[index]);

        if (!fence) {
            html.push(lineMark(index) + markdownLine(lines[index]));
            continue;
        }

        let end = index + 1;
        while (end < lines.length && !isClosingFence(lines[end], fence[1])) {
            end++;
        }

        html.push(lineMark(index) + token('fence', lines[index]));
        if (end > index + 1) {
            html.push(codeBlock(lines.slice(index + 1, end), fence[2]));
        }
        if (end < lines.length) {
            html.push(lineMark(end) + token('fence', lines[end]));
        }

        index = end;
    }

    return html.join('\n');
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
