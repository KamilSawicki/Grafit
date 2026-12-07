export const appVersion = JSON.parse(document.getElementById('app-version')?.textContent ?? 'null') ?? {
    version: 'dev',
    commit: null,
    buildDate: null,
};
