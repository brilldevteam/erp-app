import { Link, Head, usePage } from '@inertiajs/react';
import { type PropsWithChildren, type ReactNode } from 'react';
import { LanguageSwitcher } from '@/components/language-switcher';
import { useBrand } from '@/contexts/brand-context';
import { useFavicon } from '@/hooks/use-favicon';
import { getImagePath } from '@/utils/helpers';
import ApplicationLogo from '@/components/application-logo';
import CookieConsent from '@/components/cookie-consent';
import AuthLeftPanel, { parseStats } from './auth-left-panel';

interface AuthLayoutProps {
    name?: string;
    title?: string;
    description?: string;
    eyebrow?: string;
}

export default function AuthSimpleLayout({
    children,
    title,
    description,
    eyebrow,
}: PropsWithChildren<AuthLayoutProps>) {
    const { settings, getPrimaryColor, getLogoSrc } = useBrand();
    const { adminAllSetting, packages } = usePage().props as any;
    // Enabled company add-ons from the shared packages (activatedPackages is limited to admin add-ons for guests)
    const addOns: string[] = (Array.isArray(packages) ? packages : [])
        .filter((pkg: any) => pkg && pkg.is_enable && !pkg.for_admin && pkg.display !== false)
        .sort((a: any, b: any) => (a.priority ?? 10) - (b.priority ?? 10))
        .map((pkg: any) => pkg.alias || pkg.name);

    // Content set by the superadmin in Settings > Auth Page Settings; the defaults are seeded (DefultSetting)
    const authSettings = adminAllSetting || {};
    // Older installs stored the highlighted part in a second field; it is merged until the settings are saved again
    const legacyHighlight = authSettings.authHeadlineHighlight || '';
    const headline = (authSettings.authHeadline || '') + (legacyHighlight && !(authSettings.authHeadline || '').includes('*') ? ` *${legacyHighlight}*` : '');
    const panelDescription = authSettings.authDescription || '';
    const showPreview = authSettings.authShowPreview !== 'off';
    const showStats = authSettings.authShowStats !== 'off';
    const showFooter = authSettings.authShowFooter !== 'off';
    const stats = parseStats(authSettings.authStats);
    useFavicon();

    const logoSrc = getLogoSrc();
    const primaryColor = getPrimaryColor();

    const logo = (className: string): ReactNode => (
        <Link href={route('dashboard')} className={`${className} max-w-full`}>
            {logoSrc ? (
                <img
                    src={getImagePath(logoSrc)}
                    alt={settings.titleText || 'Logo'}
                    className="h-12 w-60 max-w-full object-contain"
                />
            ) : (
                <ApplicationLogo className="h-12 w-60 max-w-full fill-current text-primary" />
            )}
            <span className="sr-only">{title}</span>
        </Link>
    );

    return (
        <>
        <Head title={adminAllSetting?.metaTitle}>
            <meta name="keywords" content={adminAllSetting?.metaKeywords || ''} />
            <meta name="description" content={adminAllSetting?.metaDescription || ''} />
            <meta property="og:image" content={adminAllSetting?.metaImage ? getImagePath(adminAllSetting.metaImage) : ''} />
        </Head>
        <div className="flex min-h-svh flex-col bg-white dark:bg-slate-950 lg:flex-row-reverse">
            <style>{`
                .dark .bg-primary {
                    background-color: ${primaryColor} !important;
                    color: white !important;
                }
                .dark .bg-primary:hover {
                    background-color: ${primaryColor}dd !important;
                }
                @keyframes auth-up { from { opacity: 0; transform: translateY(24px); } to { opacity: 1; transform: none; } }
                @keyframes auth-shine { 0% { left: -60%; } 60%, 100% { left: 130%; } }
                .auth-up { animation: auth-up .6s cubic-bezier(.2, .7, .2, 1) both; }
                .auth-shine { position: relative; overflow: hidden; }
                .auth-shine::after {
                    content: ""; position: absolute; top: 0; left: -60%; width: 40%; height: 100%;
                    background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .4), transparent);
                    transform: skewX(-20deg); animation: auth-shine 3.2s 1.6s infinite; pointer-events: none;
                }
                @media (prefers-reduced-motion: reduce) {
                    .auth-up, .auth-shine::after { animation: none !important; }
                }
            `}</style>

            {/* Right: form card */}
            <main
                className="relative flex min-w-0 flex-none items-center justify-center overflow-hidden lg:flex-1 px-4 pb-[max(2rem,env(safe-area-inset-bottom))] pt-20 sm:px-6 sm:py-20"
                style={{ backgroundImage: `radial-gradient(520px 380px at 50% 40%, ${primaryColor}12, transparent 70%)` }}
            >
                <div className="absolute end-4 top-4 z-10">
                    <LanguageSwitcher />
                </div>

                <div className="auth-up relative z-10 w-full min-w-0 max-w-[450px] rounded-3xl border border-[#e4eaf2] bg-[#f7f9fc] p-5 shadow-2xl shadow-slate-900/10 dark:border-slate-700 dark:bg-slate-900 sm:rounded-[26px] sm:px-8 sm:py-9">
                    <div className="flex flex-col gap-7">
                        <div className="flex flex-col gap-4">
                            {logo('flex items-center justify-center lg:hidden')}

                            <div className="space-y-2">
                                {eyebrow && (
                                    <div className="mb-1 flex items-center gap-2 text-xs font-bold uppercase tracking-[.08em] text-primary rtl:tracking-normal">
                                        <span className="h-0.5 w-[22px] rounded-sm bg-primary" />
                                        {eyebrow}
                                    </div>
                                )}
                                <h1 className="break-words text-[26px] font-bold leading-tight sm:text-[30px] text-slate-900 dark:text-white">{title}</h1>
                                <p className="text-sm leading-normal sm:text-[15px] text-slate-500 dark:text-slate-400">{description}</p>
                            </div>
                        </div>
                        {children}
                    </div>
                </div>
            </main>
            {/* Product context: below the form on tablets and phones, beside it (lg:flex-row-reverse) on large screens.
                Plain DOM order + row-reverse is used instead of `order-*`, because rtl.css overrides `.order-*` in RTL. */}
            <AuthLeftPanel
                className="flex flex-1"
                logo={logo('auth-slide absolute start-8 top-8 z-10 hidden items-center lg:flex xl:start-14 xl:top-10')}
                primaryColor={primaryColor}
                headline={headline}
                description={panelDescription}
                showPreview={showPreview}
                showStats={showStats}
                stats={stats}
                showFooter={showFooter}
                footerText={settings.footerText}
                addOns={addOns}
            />

            <CookieConsent settings={adminAllSetting || {}} />
        </div>
        </>
    );
}
