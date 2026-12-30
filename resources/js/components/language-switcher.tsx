import { useState, useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Settings, Plus, Globe } from 'lucide-react';
import { usePage, router } from '@inertiajs/react';
import { CreateLanguageModal } from './create-language-modal';
import languagesData from '@/../lang/language.json';

interface Language {
    code: string;
    name: string;
    countryCode: string;
    enabled?: boolean;
    flag?: string;
}

const getCountryFlag = (countryCode: string): string => {
    const codePoints = countryCode
        .toUpperCase()
        .split('')
        .map(char => 127397 + char.charCodeAt(0));
    return String.fromCodePoint(...codePoints);
};

// compact: below md only the globe and flag show, to fit the mobile header
// minimal: bordered chip with a globe and the language code (sign-in screens; avoids flag emoji, which show as letters on Windows)
// header: rounded pill for the top bar, matching the Active status pill; the list shows a code badge instead of a flag
export function LanguageSwitcher({ compact = false, minimal = false, header = false }: { compact?: boolean; minimal?: boolean; header?: boolean }) {
    const { i18n, t } = useTranslation();
    const { auth, availableLanguages } = usePage().props as any;
    const [currentLanguage, setCurrentLanguage] = useState(auth?.lang || i18n.language || 'en');
    const [showCreateModal, setShowCreateModal] = useState(false);

    // Use availableLanguages from props instead of static languagesData
    const languages: Language[] = (availableLanguages || languagesData)
        .filter((lang: Language) => lang.enabled !== false)
        .map((lang: Language) => ({
            ...lang,
            flag: getCountryFlag(lang.countryCode)
        }));

    // Check if user is superadmin
    const isSuperAdmin = auth?.user?.roles?.some((role: any) =>
        role.name === 'superadmin' || role === 'superadmin'
    );

    // Check permissions
    const hasCreatePermission = auth?.user?.permissions?.includes('create-languages');
    const hasManagePermission = auth?.user?.permissions?.includes('manage-languages');

    useEffect(() => {
        const lang = auth?.lang || 'en';
        i18n.changeLanguage(lang);
    }, []);

    const handleLanguageChange = (languageCode: string) => {
        if (languageCode === 'manage_languages') {
            router.get(route('languages.manage'), { lang: currentLanguage });
            return;
        }

        if (languageCode === 'create_language') {
            setShowCreateModal(true);
            return;
        }

        setCurrentLanguage(languageCode);
        i18n.changeLanguage(languageCode);

        if (auth?.user?.roles) {
            router.post(route('languages.change'), { lang: languageCode }, { preserveState: true });
        }
    };

    const currentLang = languages.find((lang: Language) => lang.code === currentLanguage) || languages[0];

    return (
        <>
            <Select value={currentLanguage} onValueChange={handleLanguageChange}>
                <SelectTrigger
                    className={header
                        ? 'h-8 w-auto gap-1.5 rounded-full border border-slate-200/80 bg-white/70 px-2.5 text-xs font-medium text-slate-700 shadow-none transition-colors hover:bg-slate-50 hover:text-slate-900 focus:ring-1 focus:ring-primary/30 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10 [&>svg]:h-3.5 [&>svg]:w-3.5 [&>svg]:opacity-60'
                        : minimal
                        ? 'h-10 w-auto gap-2 rounded-xl border border-slate-200 bg-white px-3 text-slate-900 shadow-sm hover:bg-slate-50 dark:border-white/10 dark:bg-card dark:text-slate-100 dark:hover:bg-white/5'
                        : 'h-8 w-auto gap-1 border-none bg-transparent px-1.5 py-1 shadow-none hover:bg-muted/50 sm:px-2'}
                    aria-label={t('Change language')}
                >
                    {header ? (
                        <div className="flex items-center gap-1.5">
                            <Globe className="h-3.5 w-3.5 text-primary" aria-hidden="true" />
                            <span className="uppercase tracking-wide">{currentLang.code}</span>
                        </div>
                    ) : minimal ? (
                        <div className="flex items-center gap-2">
                            <Globe className="h-4 w-4" aria-hidden="true" />
                            <span className="text-sm font-medium uppercase">{currentLang.code}</span>
                        </div>
                    ) : (
                        <div className="flex items-center gap-1.5">
                            <span className="text-sm" aria-hidden="true">{currentLang.flag}</span>
                            <span className="text-xs font-medium uppercase">{currentLang.code}</span>
                        </div>
                    )}
                </SelectTrigger>
                <SelectContent align="end" className={header ? 'min-w-44 rounded-xl p-1' : undefined}>
                    {header && (
                        <div className="px-2 pb-1 pt-1.5 text-[11px] font-medium text-muted-foreground">{t('Language')}</div>
                    )}
                    {languages.map((language: Language) => (
                        <SelectItem key={language.code} value={language.code} className={header ? 'rounded-lg py-2' : undefined}>
                            {header ? (
                                <div className="flex items-center gap-2.5">
                                    <span className={`inline-flex h-6 min-w-8 items-center justify-center rounded-md px-1 text-[10px] font-semibold uppercase tracking-wide ${language.code === currentLanguage ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground'}`}>{language.code}</span>
                                    <span className="text-sm">{language.name}</span>
                                </div>
                            ) : (
                                <div className="flex items-center gap-2">
                                    <span>{language.flag}</span>
                                    <span>{language.name}</span>
                                </div>
                            )}
                        </SelectItem>
                    ))}
                    {(isSuperAdmin || hasCreatePermission || hasManagePermission) && (
                        <>
                            <div className="border-t my-1" />
                            {(isSuperAdmin && hasCreatePermission) && (
                                <SelectItem value="create_language">
                                    <div className="flex items-center gap-2">
                                        <span>{t('Create Language')}</span>
                                        <Plus className="h-4 w-4" />
                                    </div>
                                </SelectItem>
                            )}
                            {(isSuperAdmin && hasManagePermission) && (
                                <SelectItem value="manage_languages">
                                    <div className="flex items-center gap-2">
                                        <span>{t('Manage Languages')}</span>
                                        <Settings className="h-4 w-4" />
                                    </div>
                                </SelectItem>
                            )}
                        </>
                    )}
                </SelectContent>
            </Select>

            <CreateLanguageModal
                open={showCreateModal}
                onOpenChange={setShowCreateModal}
                onSuccess={() => setShowCreateModal(false)}
            />
        </>
    );
}
