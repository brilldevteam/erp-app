import { useState, useEffect, useRef } from 'react';
import { router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Calendar, Search, Globe, ChevronDown, Check } from 'lucide-react';
import { getImagePath } from '@/utils/helpers';
import languagesData from '@/../lang/language.json';

interface AppointmentSettings {
    logo_dark?: string;
    title_text?: string;
    [key: string]: unknown;
}

interface SharedProps {
    appointmentSettings: AppointmentSettings;
    userSlug: string;
    locale?: string;
    defaultLanguage?: string;
    auth?: any;
    companyAllSetting?: any;
    [key: string]: unknown;
}

interface HeaderProps {
    showSearchButton?: boolean;
}

let userSelectedLanguage: string | null = null;
let initialWindowLoadHandled = false;
let lastKnownCompanyLang: string | null = null;

let routerHeaderInitialized = false;

const isPageReload = (): boolean => {
    if (typeof window === 'undefined') return false;
    try {
        const navEntries = performance.getEntriesByType?.('navigation') as PerformanceNavigationTiming[];
        if (navEntries && navEntries.length > 0) {
            return navEntries[0].type === 'reload';
        }
        return (performance as any)?.navigation?.type === 1;
    } catch {
        return false;
    }
};

const setupRouterHeader = () => {
    if (routerHeaderInitialized || typeof window === 'undefined') return;
    routerHeaderInitialized = true;
    router.on('before', (event: any) => {
        const active = userSelectedLanguage || sessionStorage.getItem('selectedLanguage');
        if (active) {
            event.detail.visit.headers = {
                ...(event.detail.visit.headers || {}),
                'X-Frontend-Language': active,
            };
        }
    });
};

export default function Header({ showSearchButton = true }: HeaderProps) {
    const { t, i18n } = useTranslation();
    const { appointmentSettings, userSlug, locale, defaultLanguage, auth, companyAllSetting } = usePage<SharedProps>().props;
    const companyLang = (defaultLanguage as string) || (auth as any)?.lang || (locale as string) || 'en';

    if (typeof window !== 'undefined') {
        setupRouterHeader();
        if (!initialWindowLoadHandled) {
            initialWindowLoadHandled = true;
            if (isPageReload() || sessionStorage.getItem('appointment_default_lang') !== companyLang) {
                sessionStorage.removeItem('selectedLanguage');
                document.cookie = 'appointment_frontend_lang=; path=/; expires=Thu, 01 Jan 1970 00:00:01 GMT; SameSite=Lax';
                userSelectedLanguage = null;
            }
            sessionStorage.setItem('appointment_default_lang', companyLang);
        } else if (lastKnownCompanyLang !== null && lastKnownCompanyLang !== companyLang) {
            sessionStorage.removeItem('selectedLanguage');
            document.cookie = 'appointment_frontend_lang=; path=/; expires=Thu, 01 Jan 1970 00:00:01 GMT; SameSite=Lax';
            userSelectedLanguage = null;
            sessionStorage.setItem('appointment_default_lang', companyLang);
        }
        lastKnownCompanyLang = companyLang;
    }

    const savedLang = typeof window !== 'undefined' ? sessionStorage.getItem('selectedLanguage') : null;
    const currentActiveLang = userSelectedLanguage || savedLang || companyLang;

    const languages = languagesData.filter(lang => lang.enabled !== false);
    const dropdownRef = useRef<HTMLDivElement>(null);
    const [languageDropdownOpen, setLanguageDropdownOpen] = useState(false);
    const [selectedLanguage, setSelectedLanguage] = useState(currentActiveLang);

    useEffect(() => {
        const saved = typeof window !== 'undefined' ? sessionStorage.getItem('selectedLanguage') : null;
        const finalLang = userSelectedLanguage || saved || companyLang;

        setSelectedLanguage(finalLang);
        i18n.changeLanguage(finalLang);

        const rtlLanguages = ['ar', 'he', 'fa', 'ur'];
        document.documentElement.dir = rtlLanguages.includes(finalLang) ? 'rtl' : 'ltr';
        document.documentElement.lang = finalLang;
    }, [companyLang, locale]);

    useEffect(() => {
        const handleClickOutside = (e: MouseEvent) => {
            if (dropdownRef.current && !dropdownRef.current.contains(e.target as Node)) {
                setLanguageDropdownOpen(false);
            }
        };
        if (languageDropdownOpen) document.addEventListener('mousedown', handleClickOutside);
        return () => document.removeEventListener('mousedown', handleClickOutside);
    }, [languageDropdownOpen]);

    const handleLanguageChange = (languageCode: string) => {
        userSelectedLanguage = languageCode;
        if (typeof window !== 'undefined') {
            sessionStorage.setItem('selectedLanguage', languageCode);
            document.cookie = `appointment_frontend_lang=${encodeURIComponent(languageCode)}; path=/; SameSite=Lax`;
            if ((window as any).axios) {
                (window as any).axios.defaults.headers.common['X-Frontend-Language'] = languageCode;
            }
        }
        setSelectedLanguage(languageCode);
        setLanguageDropdownOpen(false);
        i18n.changeLanguage(languageCode);

        const rtlLanguages = ['ar', 'he', 'fa', 'ur'];
        document.documentElement.dir = rtlLanguages.includes(languageCode) ? 'rtl' : 'ltr';
        document.documentElement.lang = languageCode;
    };

    const currentLang = languages.find(lang => lang.code === selectedLanguage) || languages[0];

    return (
        <nav className="bg-white dark:bg-card shadow-lg sticky top-0 z-50">
            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div className="flex justify-between items-center h-16">
                    <div className="flex items-center">
                        {appointmentSettings?.logo_dark ? (
                            <img src={getImagePath(appointmentSettings.logo_dark)} alt={appointmentSettings?.title_text} className="h-8 sm:h-10 w-auto" />
                        ) : (
                            <div className="flex items-center space-x-2">
                                <div className="w-8 h-8 sm:w-10 sm:h-10 bg-blue-600 rounded-lg flex items-center justify-center">
                                    <Calendar className="h-5 w-5 sm:h-6 sm:w-6 text-white" />
                                </div>
                                <span className="text-lg sm:text-2xl font-bold text-gray-900 dark:text-slate-100">{appointmentSettings?.title_text || t('MeetSpace')}</span>
                            </div>
                        )}
                    </div>

                    <div className="flex items-center gap-3">
                        {showSearchButton && (
                            <Button
                                variant="outline"
                                size="sm"
                                className="border-blue-600 text-blue-600 dark:text-blue-300 hover:bg-blue-600 hover:text-white transition-all"
                                onClick={() => router.get(route('appointment.public.search', userSlug))}
                            >
                                <Search className="h-4 w-4 sm:me-2" />
                                <span className="hidden sm:inline">{t('Search Appointment')}</span>
                            </Button>
                        )}

                        {/* Language Dropdown */}
                        <div ref={dropdownRef} className="relative inline-block text-left">
                            <button
                                onClick={() => setLanguageDropdownOpen(!languageDropdownOpen)}
                                className="inline-flex items-center justify-center rounded-md border border-blue-600 bg-blue-600 text-white shadow-sm px-2 sm:px-3 py-2 text-sm font-medium hover:bg-transparent hover:text-blue-600 dark:hover:text-blue-300 transition-colors"
                            >
                                <Globe className="w-4 h-4 sm:me-1.5" />
                                <span className="hidden sm:inline w-[60px] text-start">{currentLang?.name}</span>
                                <ChevronDown className="hidden sm:inline w-4 h-4 ms-1" />
                            </button>
                            {languageDropdownOpen && (
                                <div className="absolute end-0 z-10 mt-2 w-48 origin-top-end rounded-md bg-white dark:bg-card shadow-lg ring-1 ring-black ring-opacity-5">
                                    <div className="py-1 max-h-60 overflow-y-auto">
                                        {languages.map((lang) => (
                                            <button
                                                key={lang.code}
                                                onClick={() => handleLanguageChange(lang.code)}
                                                className={`flex items-center justify-between w-full px-4 py-2 text-sm text-gray-700 dark:text-slate-300 hover:bg-blue-50 dark:hover:bg-blue-950/40 hover:text-blue-600 dark:hover:text-blue-300 text-start ${selectedLanguage === lang.code ? 'bg-gray-50 dark:bg-white/5' : ''}`}
                                            >
                                                <span>{lang.name}</span>
                                                {selectedLanguage === lang.code && (
                                                    <Check className="w-4 h-4 text-blue-600 dark:text-blue-300" />
                                                )}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </nav>
    );
}
