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
 * @param {string} type one of DIAGRAM_TYPES
 * @param {(name: string) => string} label text of a placeholder, e.g. label('start')
 *
 * @returns {{ source: string, selection: [number, number] }} the diagram code and the range of its first label
 */
export function diagramSource(type, label) {
    const today = new Date().toISOString().slice(0, 10);
    let selection = null;
    let source = '';

    for (const line of TEMPLATES[type]) {
        let position = 0;

        for (const match of line.matchAll(PLACEHOLDER)) {
            const text = match[1] === 'today' ? today : label(match[1]);
            source += line.slice(position, match.index);

            if (selection === null && match[1] !== 'today') {
                selection = [source.length, source.length + text.length];
            }

            source += text;
            position = match.index + match[0].length;
        }

        source += `${line.slice(position)}\n`;
    }

    return { source: source.trimEnd(), selection };
}
