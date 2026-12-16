const KEY_PATTERN = /^([NT])-([1-9]\d*)$/;
const PREFIXES = { note: 'N', todo: 'T' };

export function noteKey(note) {
    return `${PREFIXES[note.type] ?? PREFIXES.note}-${note.number}`;
}

export function parseNoteKey(key) {
    const match = KEY_PATTERN.exec(key);

    return match ? Number(match[2]) : null;
}

export function taskKey(note, number) {
    return `${noteKey(note)}-${number}`;
}

export function noteRoute(note, task = null) {
    return { name: 'note', params: { key: noteKey(note) }, hash: task === null ? '' : `#${taskKey(note, task)}` };
}
