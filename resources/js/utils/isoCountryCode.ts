import countryNames from "../../data/invoicing-country-names.json";

const COUNTRY_NAME_TO_ISO: Readonly<Record<string, string>> = countryNames;

function countryLookupKey(value: string): string {
    return value
        .trim()
        .toLowerCase()
        .normalize("NFD")
        .replace(/\p{M}/gu, "");
}

/** Normalize contact/company country to ISO 3166-1 alpha-2 for ephemeral API payloads. */
export function normalizeIsoCountryCode(value: string | null | undefined): string | null {
    const text = (value ?? "").trim();
    if (!text) {
        return null;
    }
    if (text.length === 2) {
        return text.toUpperCase();
    }

    const mapped = COUNTRY_NAME_TO_ISO[countryLookupKey(text)];
    return typeof mapped === "string" ? mapped : null;
}
