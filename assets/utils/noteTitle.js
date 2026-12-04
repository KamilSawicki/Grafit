import { t } from '@/i18n';

export function displayTitle(title) {
    return title?.trim() || t('note.untitled');
}
