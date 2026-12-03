import templates from '../../data/company-email-templates.json';
import type { EmailTemplate, EmailTemplateKey } from './useCompanyEmailSettings';

type LocaleCode = keyof typeof templates;

export const EMAIL_TEMPLATE_DEFAULTS: Record<LocaleCode, Record<EmailTemplateKey, EmailTemplate>> = templates;

export function resolveEmailTemplateLocale(locale: string): LocaleCode {
  const language = locale.split('-')[0]?.toLowerCase();
  switch (language) {
    case 'sk':
    case 'es':
    case 'cs':
    case 'de':
      return language;
    default:
      return 'en';
  }
}

export function buildDefaultEmailTemplates(locale: string): Record<EmailTemplateKey, EmailTemplate> {
  const language = resolveEmailTemplateLocale(locale);
  return structuredClone(EMAIL_TEMPLATE_DEFAULTS[language]);
}

export function mergeEmailTemplates(
  stored: Record<string, EmailTemplate> | undefined,
  locale: string,
): Record<string, EmailTemplate> {
  const defaults = buildDefaultEmailTemplates(locale);
  const merged: Record<string, EmailTemplate> = { ...defaults };

  if (!stored) {
    return merged;
  }

  for (const key of Object.keys(defaults) as EmailTemplateKey[]) {
    const entry = stored[key];
    if (!entry) {
      continue;
    }
    const fallback = defaults[key];
    merged[key] = {
      subject: entry.subject?.trim() ? entry.subject : fallback.subject,
      body: entry.body?.trim() ? entry.body : fallback.body,
    };
  }

  return merged;
}
