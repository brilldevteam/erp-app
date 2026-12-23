import { useTranslation } from 'react-i18next';

export interface NamedRecord {
    name_en?: string | null;
    name_ar?: string | null;
}

/** True when the app language is Arabic. */
export function useIsArabic(): boolean {
    const { i18n } = useTranslation();
    return (i18n.resolvedLanguage || i18n.language || 'en').toLowerCase().startsWith('ar');
}

/** Returns a function that gives the name for the current language: name_ar when Arabic (falls back to name_en), else name_en. */
export function useLocalizedName() {
    const arabic = useIsArabic();
    return (record?: NamedRecord | null): string => {
        if (!record) return '';
        return (arabic ? record.name_ar || record.name_en : record.name_en || record.name_ar) || '';
    };
}

/** Renders the name of a master/establishment/document type in the current language. */
export default function LocalizedName({ record, fallback = '-' }: { record?: NamedRecord | null; fallback?: string }) {
    const name = useLocalizedName()(record);
    return <>{name || fallback}</>;
}

export { LocalizedName };
