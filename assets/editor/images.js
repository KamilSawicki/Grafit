import { t } from '@/i18n';

export const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif'];
export const MAX_IMAGE_SIZE = 15_000_000;

export function imageError(file) {
    if (!IMAGE_TYPES.includes(file.type)) {
        return t('editor.image.errors.type', { name: file.name });
    }

    if (file.size > MAX_IMAGE_SIZE) {
        return t('editor.image.errors.too_large', { name: file.name });
    }

    return null;
}

export function imageMarkdown(filename, url) {
    const alt = filename.replace(/\.[^.]+$/, '').replace(/[[\]\\]/g, '');

    return `![${alt}](${url})`;
}

export function uploadErrorMessage(error, file) {
    return error.response?.data?.violations?.[0]?.title ?? t('editor.image.errors.failed', { name: file.name });
}
