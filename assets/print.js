import { t } from './i18n';
import { renderMarkdown } from './markdown';
import { scopeCss } from './utils/scopeCss';
import './styles/fonts.js';
import './styles/print.scss';

const { content, css, anonymous } = JSON.parse(document.getElementById('note-print').textContent);

const hiddenText = anonymous
    ? ({ description }) => `<${description || t('note.export.censored')}>`
    : ({ value }) => value;

document.getElementById('note-content').innerHTML = renderMarkdown(content, { hiddenText });

const sheet = new CSSStyleSheet();
sheet.replaceSync(css.map((rules) => scopeCss(rules, '.print')).join('\n'));
document.adoptedStyleSheets = [...document.adoptedStyleSheets, sheet];
