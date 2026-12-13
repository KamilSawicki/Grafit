import { editorContext } from '@/editor/context';
import { editDiagram } from '@/editor/diagramEdit';
import { editTable } from '@/editor/tables';
import { t } from '@/i18n';

const GROUPS = {
    table: [
        { name: 'add', actions: ['rowAbove', 'rowBelow', 'columnLeft', 'columnRight'] },
        { name: 'delete', actions: ['deleteRow', 'deleteColumn'] },
        { name: 'align', actions: ['alignLeft', 'alignCenter', 'alignRight'] },
    ],
    flowchart: [{ name: 'add', actions: ['node', 'decision', 'link', 'next'] }],
    sequence: [{ name: 'add', actions: ['participant', 'message', 'note'] }],
    state: [{ name: 'add', actions: ['state', 'transition'] }],
    er: [{ name: 'add', actions: ['entity', 'attribute', 'relation'] }],
    gantt: [{ name: 'add', actions: ['section', 'task', 'milestone'] }],
    mindmap: [{ name: 'add', actions: ['child', 'sibling'] }],
};

const diagramLabel = (name) => t(`editor.diagram.labels.${name}`);
const columnLabel = (number) => t('editor.placeholder.column', { number });

export function contextAction(state, context, action) {
    return context.kind === 'table'
        ? editTable(state, context, action, columnLabel)
        : editDiagram(state, context, action, diagramLabel);
}

/**
 * @returns {{ context: object, title: string, groups: { name: string, actions: { id: string, enabled: boolean }[] }[] } | null}
 */
export function contextToolbar(state) {
    const context = editorContext(state.text, state.start);

    if (!context) {
        return null;
    }

    const groups = GROUPS[context.kind === 'table' ? 'table' : context.type].map((group) => ({
        name: group.name,
        actions: group.actions.map((id) => ({ id, enabled: contextAction(state, context, id) !== null })),
    }));

    return {
        context,
        title: context.kind === 'table' ? t('editor.context.table') : t(`editor.diagram.types.${context.type}.label`),
        groups,
    };
}
