import { beforeEach, expect, it, vi } from 'vitest';

const startLocale = async (search: string, stored?: string) => {
    vi.resetModules();
    localStorage.clear();
    if (stored) localStorage.setItem('locale', stored);
    window.history.replaceState({}, '', `/receipt-scan${search}`);
    return (await import('../i18n')).default.global.locale.value;
};

beforeEach(() => window.history.replaceState({}, '', '/'));

it('takes the language of a link only on a first visit and only when it is supported', async () => {
    expect(await startLocale('?lang=sk')).toBe('sk');
    expect(await startLocale('?lang=sk', 'de')).toBe('de');
    expect(await startLocale('?lang=xx')).toBe('en');
    expect(await startLocale('')).toBe('en');
});
