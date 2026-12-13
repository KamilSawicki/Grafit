const TEMPLATES = {
    flowchart: [
        'flowchart LR',
        '    A[%start%] --> B{%decision%}',
        '    B -- %option_yes% --> C[%end%]',
        '    B -- %option_no% --> A',
    ],
    sequence: [
        'sequenceDiagram',
        '    participant C as %client%',
        '    participant S as %server%',
        '    C->>S: %request%',
        '    S-->>C: %response%',
    ],
    state: [
        'stateDiagram-v2',
        '    draft: %draft%',
        '    published: %published%',
        '    [*] --> draft',
        '    draft --> published',
        '    published --> [*]',
    ],
    er: [
        'erDiagram',
        '    customer["%customer%"] {',
        '        string %name%',
        '    }',
        '    order["%order%"] {',
        '        date %date%',
        '    }',
        '    customer ||--o{ order : "%places%"',
    ],
    gantt: [
        'gantt',
        '    dateFormat YYYY-MM-DD',
        '    section %stage%',
        '    %first_task% :a1, %today%, 7d',
        '    %second_task% :after a1, 5d',
    ],
    mindmap: ['mindmap', '    root((%topic%))', '        %first_idea%', '        %second_idea%'],
};

export const DIAGRAM_TYPES = Object.keys(TEMPLATES);

const PLACEHOLDER = /%([a-z_]+)%/g;

/**
 * Fills %name% placeholders in template lines.
 *
 * @param {string[]} lines
 * @param {(name: string) => string} resolve text of a placeholder
 * @param {string|null} select placeholder whose first occurrence is selected; null selects the first placeholder
 *
 * @returns {{ source: string, selection: [number, number] }}
 */
export function fillTemplate(lines, resolve, select = null) {
    let selection = null;
    let source = '';

    for (const line of lines) {
        let position = 0;

        for (const match of line.matchAll(PLACEHOLDER)) {
            const text = resolve(match[1]);
            source += line.slice(position, match.index);

            if (selection === null && (select === null ? match[1] !== 'today' : match[1] === select)) {
                selection = [source.length, source.length + text.length];
            }

            source += text;
            position = match.index + match[0].length;
        }

        source += `${line.slice(position)}\n`;
    }

    return { source: source.slice(0, -1), selection: selection ?? [source.length - 1, source.length - 1] };
}

/**
 * @param {string} type one of DIAGRAM_TYPES
 * @param {(name: string) => string} label text of a placeholder, e.g. label('start')
 *
 * @returns {{ source: string, selection: [number, number] }} the diagram code and the range of its first label
 */
export function diagramSource(type, label) {
    const today = new Date().toISOString().slice(0, 10);

    return fillTemplate(TEMPLATES[type], (name) => (name === 'today' ? today : label(name)));
}
