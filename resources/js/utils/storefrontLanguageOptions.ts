import type { StorefrontLanguageOption } from '../types/btcpay';

type Translate = (key: string, named?: Record<string, unknown>) => string;

interface StorefrontLanguageState {
  storefront_language?: string | null;
  storefront_server_language?: string | null;
  storefront_languages?: StorefrontLanguageOption[] | null;
}

/**
 * Choices for the storefront language of a store on BTCPay 2.5.0 and later.
 *
 * The value is the name of a translation installed on the BTCPay host - that
 * is what the store keeps - and an empty value means the server language. A
 * store can still hold a name nobody installed (the 2.5.0 upgrade converts the
 * old language codes); it stays listed, marked, so the form shows the stored
 * value instead of silently replacing it.
 */
export function storefrontLanguageOptions(
  t: Translate,
  state: StorefrontLanguageState | null | undefined,
): { label: string; value: string }[] {
  const serverLanguage = state?.storefront_server_language;
  const options = [
    {
      label: serverLanguage
        ? t('stores.settings_storefront_language_default_named', { language: serverLanguage })
        : t('stores.settings_storefront_language_default'),
      value: '',
    },
  ];

  const names = new Set<string>();
  for (const language of state?.storefront_languages ?? []) {
    if (!language?.name || names.has(language.name)) continue;
    names.add(language.name);
    options.push({ label: language.name, value: language.name });
  }

  const stored = state?.storefront_language;
  if (stored && !names.has(stored)) {
    options.push({
      label: t('stores.settings_storefront_language_not_installed', { language: stored }),
      value: stored,
    });
  }

  return options;
}
