import { Head, Link, usePage } from '@inertiajs/react';
import { type PropsWithChildren, useEffect, useMemo, useState } from 'react';
import { LanguageSwitcher } from '@/components/language-switcher';
import { useBrand } from '@/contexts/brand-context';
import { useFavicon } from '@/hooks/use-favicon';
import { getImagePath } from '@/utils/helpers';
import CookieConsent from '@/components/cookie-consent';
import { ShieldCheck } from 'lucide-react';

interface AuthLayoutProps {
    name?: string;
    title?: string;
    description?: string;
    variant?: 'login' | 'register' | 'default';
    eyebrow?: string;
}


export default function AuthSimpleLayout({ children, title, description, variant = 'default' }: PropsWithChildren<AuthLayoutProps>) {
    const { settings, getLogoSrc } = useBrand();
    const { adminAllSetting, enableRegistration } = usePage().props as any;
    useFavicon();

    const logoSrc = getLogoSrc();
    const appName = settings.titleText || 'Wazely ERP';
    const [logoFailed, setLogoFailed] = useState(false);

    useEffect(() => setLogoFailed(false), [logoSrc]);

    const showSwitch = variant === 'register' || (variant === 'login' && !!enableRegistration);
    const halftone = useMemo(() => {
        const dots: { x: number; y: number; r: number }[] = [];
        const step = 16;
        for (let y = 0; y <= 900; y += step) {
            for (let x = 0; x <= 700; x += step) {
                const dx = (x - 380) / 330;
                const dy = (y - 330) / 330;
                const d = Math.sqrt(dx * dx + dy * dy);
                const wave = 0.5 + 0.5 * Math.sin(x / 55 + y / 70);
                const r = Math.max(0, (1 - d) * 7.2 * (0.55 + 0.45 * wave));
                if (r > 0.6) dots.push({ x, y, r });
            }
        }
        return dots;
    }, []);
    const tabClass = (active: boolean) => `rounded-lg py-2.5 text-center transition ${active ? 'bg-white text-neutral-950 shadow-sm dark:bg-neutral-800 dark:text-white' : 'text-neutral-500 hover:text-neutral-950 dark:hover:text-white'}`;

    return (
        <>
            <Head title={adminAllSetting?.metaTitle}>
                <meta name="keywords" content={adminAllSetting?.metaKeywords || ''} />
                <meta name="description" content={adminAllSetting?.metaDescription || ''} />
                <meta property="og:image" content={adminAllSetting?.metaImage ? getImagePath(adminAllSetting.metaImage) : ''} />
            </Head>

            <div className="auth-shell min-h-[100dvh] bg-white text-neutral-950 dark:bg-neutral-950 dark:text-neutral-50 lg:grid lg:grid-cols-2">
                <style>{`
                    /* Black and white only: neutralise the brand colour inside the sign-in screens. */
                    .auth-shell .text-primary { color: #0a0a0a !important; }
                    .dark .auth-shell .text-primary { color: #fafafa !important; }
                    .auth-shell .auth-primary { background: #0a0a0a !important; color: #fff !important; box-shadow: 0 10px 24px -14px rgba(0,0,0,.6); }
                    .dark .auth-shell .auth-primary { background: #fafafa !important; color: #0a0a0a !important; box-shadow: none; }
                    .auth-shell .auth-primary:hover { filter: none; opacity: .88; }
                    .auth-shell [role="checkbox"] { border-color: #a3a3a3 !important; }
                    .auth-shell [role="checkbox"][data-state="checked"] { background: #0a0a0a !important; border-color: #0a0a0a !important; color: #fff !important; }
                    .dark .auth-shell [role="checkbox"][data-state="checked"] { background: #fafafa !important; border-color: #fafafa !important; color: #0a0a0a !important; }
                    .auth-shell .auth-form input:not([type="checkbox"]) { border-color: #e5e5e5; background: #fafafa; }
                    .dark .auth-shell .auth-form input:not([type="checkbox"]) { border-color: rgba(255,255,255,.14); background: rgba(255,255,255,.04); }
                    .auth-shell .auth-form input:focus-visible { border-color: #0a0a0a; box-shadow: 0 0 0 3px rgba(0,0,0,.08); outline: none; }
                    .dark .auth-shell .auth-form input:focus-visible { border-color: #fafafa; box-shadow: 0 0 0 3px rgba(255,255,255,.12); }
                    .auth-shell .auth-form svg.text-primary { color: #737373 !important; }
                    .auth-shell button[aria-label^="Continue with"] svg { filter: grayscale(1); }
                `}</style>

                {/* Form side */}
                <section className="flex min-h-[100dvh] flex-col px-6 sm:px-10 lg:px-14 xl:px-24">
                    <header className="flex items-center justify-between py-6">
                        <Link href={route('dashboard')} className="flex items-center gap-3" aria-label={appName}>
                            <span className="flex h-10 min-w-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-2 shadow-sm dark:border-white/10 dark:bg-card">
                                {logoSrc && !logoFailed ? (
                                    <img src={getImagePath(logoSrc)} alt={appName} className="max-h-7 w-auto max-w-32 object-contain" onError={() => setLogoFailed(true)} />
                                ) : <span className="flex items-center px-1 text-[17px] font-bold tracking-[-0.045em] text-slate-950 dark:text-slate-100">wazely<span className="ml-1 rounded bg-primary px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-normal text-white">erp</span></span>}
                            </span>
                        </Link>
                        <LanguageSwitcher minimal />
                    </header>

                    <div className="flex flex-1 items-center py-8">
                        <div className="auth-form mx-auto w-full max-w-[400px]">
                            {showSwitch && (
                                <div className="mb-10 grid grid-cols-2 gap-1 rounded-xl bg-neutral-100 p-1 text-sm font-medium dark:bg-white/10" role="tablist" aria-label="Account">
                                    <Link href={route('login')} role="tab" aria-selected={variant === 'login'} className={tabClass(variant === 'login')}>Log in</Link>
                                    <Link href={route('register')} role="tab" aria-selected={variant === 'register'} className={tabClass(variant === 'register')}>Sign up</Link>
                                </div>
                            )}

                            <div className={`mb-8 ${showSwitch ? 'text-center' : ''}`}>
                                <h1 className="text-[32px] font-semibold leading-tight tracking-[-0.04em] sm:text-4xl">{title}</h1>
                                <p className="mt-3 text-sm leading-6 text-neutral-500 dark:text-neutral-400 sm:text-base">{description}</p>
                            </div>

                            {children}
                        </div>
                    </div>

                    <footer className="flex items-center justify-center gap-1.5 py-6 text-xs text-neutral-500">
                        <ShieldCheck className="h-3.5 w-3.5" /> Secure, encrypted sign-in
                    </footer>
                </section>

                {/* Visual side: full height, full bleed, one graphic and one headline */}
                <section className="relative hidden overflow-hidden bg-neutral-100 text-neutral-950 dark:bg-neutral-900 dark:text-white lg:flex lg:flex-col lg:justify-end lg:p-14">
                    <svg className="pointer-events-none absolute inset-0 h-full w-full" viewBox="0 0 700 900" preserveAspectRatio="xMidYMid slice" fill="currentColor" aria-hidden="true">
                        {halftone.map((dot, index) => <circle key={index} cx={dot.x} cy={dot.y} r={dot.r} />)}
                    </svg>
                    <div className="relative max-w-md">
                        <h2 className="text-4xl font-semibold leading-[1.05] tracking-[-0.045em] xl:text-5xl">One workspace for your whole business.</h2>
                        <p className="mt-4 text-base leading-7 text-neutral-500 dark:text-neutral-400">Accounting, sales, stock and people, together.</p>
                        <p className="mt-10 text-xs text-neutral-500">{settings.footerText || `Copyright © ${appName}`}</p>
                    </div>
                </section>

                <CookieConsent settings={adminAllSetting || {}} />
            </div>
        </>
    );
}
