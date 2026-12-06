import { t } from './i18n';
import { renderMarkdown } from './markdown';
import { scopeCss } from './utils/scopeCss';
import './styles/fonts.js';
import './styles/print.scss';

const { content, css, censored, attachments } = JSON.parse(document.getElementById('note-print').textContent);

const hiddenText = censored
    ? ({ description }) => `<${description || t('note.export.censored')}>`
    : ({ value }) => value;

const article = document.getElementById('note-content');
article.innerHTML = renderMarkdown(content, { hiddenText });

for (const image of article.querySelectorAll('img')) {
    const signed = attachments[image.getAttribute('src')];

    if (signed) {
        image.src = signed;
    }
}

const sheet = new CSSStyleSheet();
sheet.replaceSync(css.map((rules) => scopeCss(rules, '.print')).join('\n'));
document.adoptedStyleSheets = [...document.adoptedStyleSheets, sheet];

document.querySelector('[data-print]')?.addEventListener('click', () => window.print());
