import { beforeEach, expect, it, vi } from 'vitest';

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }));
vi.mock('../services/api', () => ({ default: api }));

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

it.each(['en', 'sk'])('tells the server the language of a link, also the default %s', async (locale) => {
    // The server answers with the language of the browser until it is told another one.
    let current = 'de';
    api.post.mockImplementation(async (_url: string, data: { locale: string }) => { current = data.locale; });
    api.get.mockImplementation(async () => ({ data: { current } }));
    await startLocale(`?lang=${locale}`);
    const i18n = await import('../i18n');
    await i18n.initLocaleFromBackend();
    expect(i18n.default.global.locale.value).toBe(locale);
    expect(localStorage.getItem('locale')).toBe(locale);
});
