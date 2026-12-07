const KEY_PATTERN = /^N-([1-9]\d*)$/;

export function noteKey(note) {
    return `N-${note.number}`;
}

export function parseNoteKey(key) {
    const match = KEY_PATTERN.exec(key);

    return match ? Number(match[1]) : null;
}

export function noteRoute(note) {
    return { name: 'note', params: { key: noteKey(note) } };
}
