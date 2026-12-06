import { useEffect, useRef, useState } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Menu, X } from 'lucide-react';
import { LanguageSwitcher } from '@/components/language-switcher';
import { getAdminSetting, getImagePath } from '@/utils/helpers';
import { cn } from '@/lib/utils';
import { googleFontUrl } from '../../utils/customPageCss';
import './modern/landing.css';

// Landing page UI, styled with Tailwind. Content comes only from settings.config_sections.
// landing.css only holds what utilities cannot express (keyframes, hero dots, hero-under-header rule).
// The helpers below are shared by the other section files.

const DEFAULT_COLORS = { primary: '#10b981', secondary: '#059669', accent: '#065f46' };

// Shared class strings (brand colours come from --p / --s / --a set on the Scope wrapper)
export const WRAP = 'mx-auto w-full max-w-[1152px] px-[22px]';
export const SECTION = 'py-7 text-slate-900 md:py-9';
export const H2 = 'text-[clamp(28px,4vw,40px)] font-extrabold leading-[1.12] tracking-[-0.025em]';
export const LEAD = 'text-lg text-[#5b6678]';
export const BTN = 'inline-flex cursor-pointer items-center gap-2 rounded-xl border border-[#e5e9f0] bg-white dark:bg-card px-6 py-[13px] font-semibold text-slate-900 transition-transform duration-150 hover:-translate-y-px focus-visible:outline focus-visible:outline-[3px] focus-visible:outline-offset-[3px] focus-visible:outline-[var(--s)]';
export const BTN_P = 'relative overflow-hidden border-[var(--p)] bg-[var(--p)] text-white shadow-[0_8px_20px_color-mix(in_srgb,var(--p)_35%,transparent)] transition-[transform,box-shadow] hover:shadow-[0_12px_28px_color-mix(in_srgb,var(--p)_50%,transparent)] after:pointer-events-none after:absolute after:inset-0 after:-translate-x-[120%] after:animate-[lp-sh_3.5s_infinite] after:bg-[linear-gradient(105deg,transparent_30%,rgba(255,255,255,.45)_50%,transparent_70%)] after:content-[""] rtl:after:[animation-direction:reverse]';
export const LOGO_SQ = 'grid h-[30px] w-[30px] place-items-center rounded-[9px] bg-[var(--p)] text-base not-italic text-white';

export const reducedMotion = () =>
    typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

export const imgSrc = (path?: string) => (path ? (path.startsWith('http') ? path : getImagePath(path)) : '');

// YouTube video id from a watch, youtu.be, embed, shorts or live link; null for anything else
export const youtubeId = (url?: string): string | null => {
    const m = (url || '').trim().match(/^(?:https?:\/\/)?(?:www\.|m\.)?(?:youtube\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/|live\/)|youtu\.be\/)([\w-]{11})(?:[?&#/].*)?$/i);
    return m ? m[1] : null;
};

// A saved link to the landing page itself (e.g. Home = ".../main_file" without the trailing slash, which the server
// answers with a redirect the in-page navigation does not follow) is sent to the landing route instead
const toLandingRoute = (href: string) => {
    if (typeof window === 'undefined' || href.startsWith('#')) return href;
    try {
        const url = new URL(href, window.location.href), home = new URL(route('landing.page'));
        const same = url.origin === home.origin && url.pathname.replace(/\/$/, '') === home.pathname.replace(/\/$/, '');
        return same ? home.href.replace(/\/?$/, '/') + url.search + url.hash : href;
    } catch {
        return href;
    }
};

export const pageHref = (href?: string) =>
    href?.startsWith('/page/') ? route('custom-page.show', href.replace('/page/', '')) : href ? toLandingRoute(href) : '#';

// Sections added after a site was first saved are not in its saved section_order yet; put them in their default place
// so they show up (and can be reordered) without the admin having to re-save. Used by the page, the editor and the preview.
export function withDefaultSections(saved?: string[] | null): string[] {
    const order = [...(saved?.length ? saved : ['header', 'hero', 'stats', 'features', 'modules', 'benefits', 'gallery', 'cta', 'footer'])];
    if (!order.includes('client_logos')) {
        const hero = order.indexOf('hero');
        order.splice(hero >= 0 ? hero + 1 : Math.min(1, order.length), 0, 'client_logos');
    }
    if (!order.includes('pricing')) {
        const at = order.indexOf('cta') >= 0 ? order.indexOf('cta') : order.indexOf('footer') >= 0 ? order.indexOf('footer') : order.length;
        order.splice(at, 0, 'pricing');
    }
    if (!order.includes('testimonials')) {
        order.splice(order.indexOf('pricing'), 0, 'testimonials');
    }
    return order;
}

export function Scope({ settings, children }: { settings?: any; children: ReactNode }) {
    const c = { ...DEFAULT_COLORS, ...(settings?.config_sections?.colors || {}) };
    const fontName: string | undefined = settings?.config_sections?.font_family;
    const fontUrl = googleFontUrl(fontName);
    const vars = {
        '--p': c.primary, '--s': c.secondary, '--a': c.accent || DEFAULT_COLORS.accent,
        '--tint': `color-mix(in srgb, ${c.primary} 12%, #fff)`,
        // a chosen Google font wins over the default Figtree set by the class below
        ...(fontUrl ? { fontFamily: `'${fontName}', Figtree, system-ui, sans-serif` } : {}),
    } as CSSProperties;
    // "lp" is only a hook for landing.css; display: contents keeps this wrapper out of the layout
    return (
        <div className="lp contents antialiased [font-family:Figtree,system-ui,-apple-system,'Segoe_UI',sans-serif]" style={vars}>
            {fontUrl && (
                <Head>
                    <link head-key="lp-font-pre1" rel="preconnect" href="https://fonts.googleapis.com" />
                    <link head-key="lp-font-pre2" rel="preconnect" href="https://fonts.gstatic.com" crossOrigin="anonymous" />
                    <link head-key="lp-font-css" rel="stylesheet" href={fontUrl} />
                </Head>
            )}
            {children}
        </div>
    );
}

// Fade/slide up once scrolled into view
export function useReveal<T extends HTMLElement>(delay = 0) {
    const ref = useRef<T>(null);
    const [seen, setSeen] = useState(reducedMotion());
    useEffect(() => {
        if (seen || !ref.current) return;
        // threshold 0: reveal as soon as any part is in view (a tall block, like the add-on table, never reaches 18% on screen)
        const io = new IntersectionObserver(([e]) => {
            if (e.isIntersecting) { setSeen(true); io.disconnect(); }
        }, { threshold: 0, rootMargin: '0px 0px -60px 0px' });
        io.observe(ref.current);
        return () => io.disconnect();
    }, [seen]);
    return {
        ref,
        seen,
        className: cn(
            'transition-[opacity,transform,box-shadow] duration-700 [transition-timing-function:cubic-bezier(.2,.8,.2,1)] motion-reduce:!translate-y-0 motion-reduce:!opacity-100 motion-reduce:transition-none',
            seen ? 'translate-y-0 opacity-100' : 'translate-y-[26px] opacity-0',
        ),
        style: { transitionDelay: `${delay}ms` } as CSSProperties,
    };
}

export function Reveal({ delay = 0, className = '', children, ...rest }: { delay?: number; className?: string; children: ReactNode } & React.HTMLAttributes<HTMLDivElement>) {
    const r = useReveal<HTMLDivElement>(delay);
    // an own style (e.g. a border colour) is merged with the reveal delay instead of replacing it
    return <div ref={r.ref} className={cn(className, r.className)} {...rest} style={{ ...r.style, ...rest.style }}>{children}</div>;
}

export function SectionHead({ title, subtitle }: { title?: string; subtitle?: string }) {
    const r = useReveal<HTMLDivElement>();
    if (!title && !subtitle) return null;
    return (
        <div ref={r.ref} className={cn('mx-auto mb-[30px] max-w-[640px] text-center', r.className)} style={r.style}>
            {title && (
                <h2
                    className={cn(
                        H2,
                        'after:mx-auto after:mt-4 after:block after:h-1 after:w-16 after:origin-center after:rounded after:bg-[linear-gradient(90deg,var(--p),var(--a))] after:transition-transform after:delay-300 after:[transition-duration:800ms] after:content-[""]',
                        r.seen ? 'after:scale-x-100' : 'after:scale-x-0',
                    )}
                >
                    {title}
                </h2>
            )}
            {subtitle && <p className={cn(LEAD, 'mx-auto mt-4 max-w-[56ch]')}>{subtitle}</p>}
        </div>
    );
}

/* ------------------------------------------------------------ announcement */

// Optional banner above the navigation. Off until Announcement > Enable Section is switched on.
function AnnouncementBar({ settings }: { settings?: any }) {
    const data = settings?.config_sections?.sections?.announcement || {};
    const enabled = settings?.config_sections?.section_visibility?.announcement === true;
    if (!enabled || !data.text) return null;
    return (
        <div className="bg-[var(--a)] px-4 py-2.5 text-center text-sm text-white" role="region" aria-label={data.text}>
            <span className="font-medium">{data.text}</span>
            {data.cta_text && (
                <a href={pageHref(data.cta_link)} className="ms-2 whitespace-nowrap font-semibold underline underline-offset-2 hover:no-underline">
                    {data.cta_text} &rarr;
                </a>
            )}
        </div>
    );
}

/* ------------------------------------------------------------------ header */

export default function Header({ settings }: { settings?: any }) {
    const { t } = useTranslation();
    const data = settings?.config_sections?.sections?.header || {};
    const [open, setOpen] = useState(false);
    const [scrolled, setScrolled] = useState(false);
    const companyName = data.company_name || settings?.company_name || 'wazely.io';
    const isAuthenticated = settings?.is_authenticated;
    const enableRegistration = settings?.enable_registration !== false;
    // Header > Header Variant: header1 Standard, header2 Centered, header3 Minimal, header4 Transparent, header5 Gradient
    const variant: string = ['header2', 'header3', 'header4', 'header5'].includes(data.variant) ? data.variant : 'header1';
    const gradient = variant === 'header5';
    // the light logo is used on the coloured gradient bar
    const logoPath = getAdminSetting(gradient ? 'logo_light' : 'logo_dark') || getAdminSetting(gradient ? 'logo_dark' : 'logo_light');
    const logoUrl = logoPath ? getImagePath(logoPath) : null;
    const items: any[] = data.navigation_items || [];

    useEffect(() => {
        const onScroll = () => setScrolled(window.scrollY > 10);
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    useEffect(() => {
        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') setOpen(false);
        };
        const desktop = window.matchMedia('(min-width: 1024px)');
        const closeOnDesktop = () => { if (desktop.matches) setOpen(false); };
        window.addEventListener('keydown', closeOnEscape);
        desktop.addEventListener('change', closeOnDesktop);
        return () => {
            window.removeEventListener('keydown', closeOnEscape);
            desktop.removeEventListener('change', closeOnDesktop);
        };
    }, []);

    const desktopLink = gradient
        ? 'rounded-lg px-3 py-2 text-white/85 transition-colors hover:bg-white/15 hover:text-white'
        : variant === 'header3'
            ? 'px-2.5 py-2 transition-colors hover:text-[var(--p)]'
            : 'rounded-lg px-3 py-2 hover:bg-[var(--tint)] hover:text-[var(--a)]';
    const desktopActive = gradient
        ? 'bg-white/20 font-bold text-white'
        : variant === 'header3'
            ? 'font-bold text-[var(--p)] underline decoration-2 underline-offset-8'
            : 'bg-[var(--tint)] font-bold text-[var(--p)]';
    const mobileLink = cn('block rounded-xl px-3 py-3 text-sm font-medium transition-colors hover:bg-black/5 break-words', gradient && 'text-white/90');
    const mobileActive = gradient ? 'font-bold text-white' : 'font-bold text-[var(--p)]';
    // the link that points at the page being viewed (path only, so query strings like ?page=2 still match)
    const isCurrent = (href?: string) => {
        if (!href || href === '#' || typeof window === 'undefined') return false;
        try { return new URL(href, window.location.origin).pathname.replace(/\/$/, '') === window.location.pathname.replace(/\/$/, ''); } catch { return false; }
    };
    const links = (cls: string, activeCls: string) => {
        const cn2 = (href?: string) => cn(cls, isCurrent(href) && activeCls);
        return (
            <>
                {items.map((item) => item.target === '_blank'
                    ? <a key={item.text} className={cls} href={pageHref(item.href)} target="_blank" rel="noopener noreferrer">{item.text}</a>
                    : <Link key={item.text} className={cn2(pageHref(item.href))} aria-current={isCurrent(pageHref(item.href)) ? 'page' : undefined} href={pageHref(item.href)}>{item.text}</Link>)}
                {data.enable_addon_link !== false && <Link className={cn2(route('addons.page'))} aria-current={isCurrent(route('addons.page')) ? 'page' : undefined} href={route('addons.page')}>{t('Addons')}</Link>}
                {data.enable_pricing_link !== false && <Link className={cn2(route('pricing.page'))} aria-current={isCurrent(route('pricing.page')) ? 'page' : undefined} href={route('pricing.page')}>{t('Pricing')}</Link>}
            </>
        );
    };
    const smallBtn = cn(BTN, 'px-[18px] py-[9px]', variant === 'header3' && 'rounded-full', gradient && 'border-white/40 bg-transparent text-white');
    // main button: brand colour, or white with brand text on the gradient bar
    const mainBtn = gradient ? 'border-white bg-white text-[var(--p)] shadow-[0_8px_20px_rgba(15,23,42,.18)]' : BTN_P;

    const logo = (
        <Link href={route('landing.page')} className={cn('flex min-w-0 max-w-full items-center gap-2.5 text-lg font-extrabold lg:text-xl', gradient && 'text-white')}>
            {logoUrl
                ? <img src={logoUrl} alt={companyName} width={240} height={40} className="h-10 w-60 min-w-0 max-w-full object-contain object-left rtl:object-right" />
                : <><i className={cn(LOGO_SQ, gradient && 'bg-white text-[var(--p)]')}>{companyName.charAt(0)}</i><span className="truncate">{companyName}</span></>}
        </Link>
    );
    const actions = isAuthenticated ? (
        <button className={cn(smallBtn, mainBtn)} onClick={() => router.visit(route('dashboard'))}>{t('Dashboard')}</button>
    ) : (
        <>
            {variant === 'header3'
                ? <Link href={route('login')} className="px-2 py-2 text-[15px] font-semibold text-slate-700 hover:text-[var(--p)]">{t('Login')}</Link>
                : <button className={smallBtn} onClick={() => router.visit(route('login'))}>{t('Login')}</button>}
            {enableRegistration && (
                <button className={cn(smallBtn, mainBtn)} onClick={() => router.visit(route('register'))}>{data.cta_text || t('Get Started')}</button>
            )}
        </>
    );
    // the language menu keeps its own light styling on the gradient bar
    const language = <span className={cn(gradient && 'rounded-lg bg-white/95 text-slate-900')}><LanguageSwitcher /></span>;
    const menuButton = (
        <button className={cn('flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-xl border border-current/15 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 lg:hidden', gradient ? 'text-white' : 'text-slate-900')} type="button" aria-label={open ? t('Close') : t('Menu')} aria-controls="landing-mobile-menu" aria-expanded={open} onClick={() => setOpen(!open)}>
            {open ? <X className="h-6 w-6" strokeWidth={1.8} /> : <Menu className="h-6 w-6" strokeWidth={1.8} />}
        </button>
    );
    const nav = (cls?: string) => <nav className={cn('hidden gap-1.5 text-[15px] font-medium lg:flex', gradient ? 'text-white/85' : 'text-[#5b6678]', cls)}>{links(desktopLink, desktopActive)}</nav>;

    const bar: Record<string, string> = {
        // transparent over the hero at the top, white with a shadow once the page is scrolled
        header1: scrolled
            ? 'border-[#e5e9f0] bg-white/90 shadow-[0_8px_28px_rgba(15,23,42,.08)] backdrop-blur-[10px]'
            : 'border-transparent bg-transparent',
        // solid white, logo in the middle and the menu on a second row
        header2: cn('border-[#e5e9f0] bg-white', scrolled && 'shadow-[0_8px_28px_rgba(15,23,42,.08)]'),
        // plain white bar with a hairline, no shadow
        header3: 'border-[#eef1f5] bg-white',
        // frosted glass over the page the whole time
        header4: cn('border-white/60 bg-white/55 backdrop-blur-md', scrolled && 'shadow-[0_8px_28px_rgba(15,23,42,.06)]'),
        // brand gradient bar with white text
        header5: cn('border-transparent bg-[linear-gradient(90deg,var(--p),var(--s))] text-white', scrolled && 'shadow-[0_8px_28px_color-mix(in_srgb,var(--p)_30%,transparent)]'),
    };

    return (
        <Scope settings={settings}>
            <AnnouncementBar settings={settings} />
            {/* data-overlay: the hero slides up under the see-through headers (landing.css) */}
            <header
                data-overlay={variant === 'header1' || variant === 'header4' ? '' : undefined}
                className={cn(
                    'sticky top-0 z-30 border-b transition-[background-color,box-shadow,border-color] duration-300',
                    !gradient && 'text-slate-900',
                    bar[variant],
                    open && !gradient && 'bg-white',
                )}
            >
                {variant === 'header2' ? (
                    <>
                        <div className={cn(WRAP, 'flex h-[68px] items-center justify-between gap-3 max-lg:px-4 lg:grid lg:grid-cols-[1fr_auto_1fr]')}>
                            <div className="hidden lg:block">{language}</div>
                            {logo}
                            <div className="hidden items-center justify-end gap-2.5 lg:flex">{actions}</div>
                            <div className="flex shrink-0 items-center gap-1 lg:hidden"><span className={cn(gradient && 'rounded-lg bg-white/95 text-slate-900')}><LanguageSwitcher compact /></span>{menuButton}</div>
                        </div>
                        <div className="hidden border-t border-[#eef1f5] lg:block">
                            {nav('h-12 items-center justify-center')}
                        </div>
                    </>
                ) : (
                    <div className={cn(WRAP, 'flex items-center justify-between gap-3 max-lg:px-4', variant === 'header3' ? 'h-[60px]' : 'h-[68px]')}>
                        {logo}
                        {nav()}
                        <div className="hidden items-center gap-2.5 lg:flex">
                            {language}
                            {actions}
                        </div>
                        <div className="flex shrink-0 items-center gap-1 lg:hidden"><span className={cn(gradient && 'rounded-lg bg-white/95 text-slate-900')}><LanguageSwitcher compact /></span>{menuButton}</div>
                    </div>
                )}
                {open && (
                    <div id="landing-mobile-menu" className={cn('absolute inset-x-0 top-full max-h-[calc(100dvh-80px)] overflow-y-auto overscroll-contain border-t px-4 py-3 shadow-xl lg:hidden', gradient ? 'border-white/20 bg-[var(--s)] text-white' : 'border-[#e5e9f0] bg-white text-slate-900')}>
                        <nav aria-label={t('Menu')} className="space-y-1" onClick={() => setOpen(false)}>
                            {links(mobileLink, mobileActive)}
                        </nav>
                        <div className={cn('mt-3 grid gap-2 border-t pt-3', gradient ? 'border-white/20' : 'border-[#e5e9f0]', !isAuthenticated && enableRegistration && 'grid-cols-2')} onClick={() => setOpen(false)}>
                            {isAuthenticated
                                ? <Link className={cn(smallBtn, mainBtn, 'justify-center')} href={route('dashboard')}>{t('Dashboard')}</Link>
                                : <><Link className={cn(smallBtn, 'justify-center')} href={route('login')}>{t('Login')}</Link>{enableRegistration && <Link className={cn(smallBtn, mainBtn, 'justify-center')} href={route('register')}>{data.cta_text || t('Get Started')}</Link>}</>}
                        </div>
                    </div>
                )}
            </header>
        </Scope>
    );
}
