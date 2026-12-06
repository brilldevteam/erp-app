import { type ReactNode, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';

export interface AuthStat {
    title: string;
    subtitle: string;
}

interface AuthLeftPanelProps {
    className?: string;
    logo: ReactNode;
    primaryColor: string;
    headline: string;
    description: string;
    showPreview: boolean;
    showStats: boolean;
    stats: AuthStat[];
    showFooter: boolean;
    footerText?: string;
    addOns: string[];
    /** Adapt to the available size (real login page). The settings preview renders a fixed size and turns this off. */
    adaptive?: boolean;
}

/**
 * Left panel of the auth screens. Used by the auth layout and by the live preview in Auth Page Settings.
 */
export default function AuthLeftPanel({
    className = '',
    logo,
    primaryColor,
    headline,
    description: panelDescription,
    showPreview,
    showStats,
    stats,
    showFooter,
    footerText,
    addOns,
    adaptive = true,
}: AuthLeftPanelProps) {
    const { t } = useTranslation();
    const panelRef = useRef<HTMLElement>(null);
    const [compact, setCompact] = useState(false);
    const [short, setShort] = useState(false);

    // Narrow panels (small laptops) and short screens use a smaller headline and tighter spacing
    useEffect(() => {
        if (!adaptive) return;

        const observer = new ResizeObserver(() => {
            if (panelRef.current) setCompact(panelRef.current.clientWidth < 620);
        });
        if (panelRef.current) observer.observe(panelRef.current);

        const media = window.matchMedia('(max-height: 760px)');
        const onChange = () => setShort(media.matches);
        onChange();
        media.addEventListener('change', onChange);

        return () => {
            observer.disconnect();
            media.removeEventListener('change', onChange);
        };
    }, [adaptive]);

    const tight = compact || short;

    return (
        <>
            <style>{`
                @keyframes auth-slide { from { opacity: 0; transform: translateX(-26px); } to { opacity: 1; transform: none; } }
                @keyframes auth-float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-12px); } }
                @keyframes auth-drift { 0%, 100% { transform: translate(0, 0); } 50% { transform: translate(-40px, 30px); } }
                @keyframes auth-draw { to { stroke-dashoffset: 0; } }
                @keyframes auth-ring { to { stroke-dashoffset: 28; } }
                @keyframes auth-marquee { from { transform: translateX(0); } to { transform: translateX(-50%); } }
                .auth-slide { animation: auth-slide .7s ease both; }
                .auth-float { animation: auth-float 6s ease-in-out infinite; }
                .auth-drift { animation: auth-drift 12s ease-in-out infinite; }
                .auth-line { stroke-dasharray: 600; stroke-dashoffset: 600; animation: auth-draw 2.2s .9s ease-out forwards; }
                .auth-ring { stroke-dasharray: 113; stroke-dashoffset: 113; animation: auth-ring 1.6s 1s ease-out forwards; transform: rotate(-90deg); transform-origin: center; }
                .auth-marquee { width: max-content; animation: auth-marquee var(--auth-marquee-duration, 30s) linear infinite; }
                .auth-marquee-wrap:hover .auth-marquee { animation-play-state: paused; }
                @keyframes auth-slide-rtl { from { opacity: 0; transform: translateX(26px); } to { opacity: 1; transform: none; } }
                @keyframes auth-marquee-rtl { from { transform: translateX(0); } to { transform: translateX(50%); } }
                [dir="rtl"] .auth-slide { animation-name: auth-slide-rtl; }
                [dir="rtl"] .auth-marquee { animation-name: auth-marquee-rtl; }
                @media (prefers-reduced-motion: reduce) {
                    .auth-marquee { animation: none !important; }
                    .auth-slide, .auth-float, .auth-drift { animation: none !important; }
                    .auth-line { animation: none; stroke-dashoffset: 0; }
                    .auth-ring { animation: none; stroke-dashoffset: 28; }
                }
            `}</style>
        <aside
            ref={panelRef}
            className={`relative items-center justify-center overflow-hidden flex-col text-center lg:flex-row border-slate-200 dark:border-slate-800 ${adaptive ? `gap-6 border-t lg:gap-0 lg:border-e lg:border-t-0 ${compact ? 'px-6 py-12 lg:px-8 lg:py-20' : 'px-8 py-14 sm:px-10 lg:px-14 lg:py-24'}` : 'px-14 py-24'} ${className}`}
            style={{
                backgroundImage: `radial-gradient(800px 460px at 90% -10%, ${primaryColor}29, transparent 60%), radial-gradient(640px 460px at -10% 110%, rgba(245, 158, 11, .12), transparent 60%), linear-gradient(160deg, ${primaryColor}0d 0%, transparent 100%)`,
            }}
        >
            <div
                className="pointer-events-none absolute inset-0"
                style={{
                    backgroundImage:
                        'linear-gradient(rgba(15,23,42,.05) 1px, transparent 1px), linear-gradient(90deg, rgba(15,23,42,.05) 1px, transparent 1px)',
                    backgroundSize: '44px 44px',
                    maskImage: 'radial-gradient(ellipse at 60% 40%, #000 20%, transparent 75%)',
                    WebkitMaskImage: 'radial-gradient(ellipse at 60% 40%, #000 20%, transparent 75%)',
                }}
            />
            <div className="auth-drift pointer-events-none absolute -bottom-16 left-[10%] h-52 w-52 rounded-full bg-amber-400/15 blur-[60px]" style={{ animationDelay: '-5s' }} />

            {logo}

            <div className={`relative z-10 flex w-full max-w-xl flex-col items-center ${tight ? 'gap-5' : 'gap-7'}`}>
                {headline && (
                <h2 className={`auth-slide max-w-lg text-balance font-bold leading-tight ${compact ? 'text-3xl' : 'text-4xl'} text-slate-900 dark:text-white`} style={{ animationDelay: '.12s' }}>
                    {renderHeadline(headline, primaryColor)}
                </h2>
                )}
                {panelDescription && (
                <p className="auth-slide max-w-md text-base leading-relaxed text-slate-600 dark:text-slate-400" style={{ animationDelay: '.25s' }}>
                    {panelDescription}
                </p>
                )}

                {showPreview && (
                    <>
                    {/* Sample dashboard preview */}
                    <ScaledPreview>
                        <div className="auth-float absolute left-0 top-0 h-[176px] w-[320px] rounded-2xl border border-slate-200 bg-white p-4 shadow-xl shadow-slate-900/10 dark:border-slate-700 dark:bg-slate-900">
                            <div className="flex items-center justify-between text-xs text-slate-500">
                                {t('Sales this month')}
                                <b className="rounded-full px-2 py-0.5 text-xs font-semibold" style={{ color: primaryColor, backgroundColor: `${primaryColor}1f` }}>+18.4%</b>
                            </div>
                            <div className="my-1 text-[28px] font-bold text-slate-900 dark:text-white">48.2K</div>
                            <svg viewBox="0 0 300 80" preserveAspectRatio="none" height="80" className="block w-full">
                                <defs>
                                    <linearGradient id="auth-area" x1="0" x2="0" y1="0" y2="1">
                                        <stop offset="0" stopColor={primaryColor} stopOpacity=".35" />
                                        <stop offset="1" stopColor={primaryColor} stopOpacity="0" />
                                    </linearGradient>
                                </defs>
                                <path d="M0 62 C30 58 40 36 70 40 S120 66 150 44 S210 12 240 26 S280 14 300 8 L300 80 L0 80Z" fill="url(#auth-area)" />
                                <path className="auth-line" d="M0 62 C30 58 40 36 70 40 S120 66 150 44 S210 12 240 26 S280 14 300 8" fill="none" stroke={primaryColor} strokeWidth="2.5" strokeLinecap="round" />
                                <circle cx="300" cy="8" r="4" fill="#f59e0b" />
                            </svg>
                        </div>
                        <div className="auth-float absolute right-0 top-5 w-[180px] rounded-2xl border border-slate-200 bg-white p-4 shadow-xl shadow-slate-900/10 dark:border-slate-700 dark:bg-slate-900" style={{ animationDelay: '-2s' }}>
                            <div className="text-xs text-slate-500">{t('Open Leads')}</div>
                            <div className="mt-1 text-2xl font-bold text-slate-900 dark:text-white">1,284</div>
                            <div className="text-xs font-semibold" style={{ color: primaryColor }}>▲ 126 {t('new this week')}</div>
                        </div>
                        <div className="auth-float absolute bottom-0 left-16 flex w-[290px] items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-xl shadow-slate-900/10 dark:border-slate-700 dark:bg-slate-900" style={{ animationDelay: '-4s' }}>
                            <svg className="h-[42px] w-[42px] flex-none" viewBox="0 0 42 42">
                                <circle cx="21" cy="21" r="18" fill="none" strokeWidth="5" stroke="#e2e8f0" />
                                <circle className="auth-ring" cx="21" cy="21" r="18" fill="none" strokeWidth="5" stroke="#f59e0b" strokeLinecap="round" />
                            </svg>
                            <div>
                                <strong className="block text-sm text-slate-900 dark:text-white">{t('Lead converted to Deal')}</strong>
                                <small className="text-xs text-slate-500">{t('Client invited and deal created')}</small>
                            </div>
                        </div>
                    </ScaledPreview>
                    <div className="-mt-4 text-[11px] text-slate-500">{t('Sample figures for illustration')}</div>
                    </>
                )}

                {addOns.length > 0 && (
                    /* One line; scrolls sideways on its own only when the add-ons do not fit */
                    <AddOnMarquee names={addOns} />
                )}

                {showStats && stats.length > 0 && (
                    <div className="auth-slide flex flex-wrap justify-center gap-x-10 gap-y-3" style={{ animationDelay: '.6s' }}>
                        {stats.map((stat) => (
                            <div key={stat.title}>
                                <b className="block text-xl text-slate-900 dark:text-white">{stat.title}</b>
                                {stat.subtitle && <small className="text-xs text-slate-500">{stat.subtitle}</small>}
                            </div>
                        ))}
                    </div>
                )}
            </div>

            {showFooter && footerText && (
                <div className={`relative z-10 text-center text-xs text-slate-500 dark:text-slate-400 lg:absolute lg:bottom-6 ${compact ? 'lg:inset-x-8' : 'lg:inset-x-14'}`}>
                    {footerText}
                </div>
            )}
        </aside>
        </>
    );
}

function AddOnMarquee({ names }: { names: string[] }) {
    const wrapRef = useRef<HTMLDivElement>(null);
    const listRef = useRef<HTMLDivElement>(null);
    const [scroll, setScroll] = useState(false);
    const [duration, setDuration] = useState(60);

    useEffect(() => {
        const measure = () => {
            if (!wrapRef.current || !listRef.current) return;
            // listRef holds a single copy while not scrolling, two copies while scrolling
            const single = scroll ? listRef.current.scrollWidth / 2 : listRef.current.scrollWidth;
            setScroll(single > wrapRef.current.clientWidth);
            // Slow, readable pace: about 18px per second
            setDuration(Math.max(single / 18, 40));
        };
        measure();
        window.addEventListener('resize', measure);
        return () => window.removeEventListener('resize', measure);
    }, [names, scroll]);

    const chips = (suffix: string) =>
        names.map((name) => (
            <span
                key={`${suffix}-${name}`}
                className="flex-none whitespace-nowrap rounded-full border border-slate-200 bg-white px-3 py-1.5 text-[12.5px] font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300"
            >
                {name}
            </span>
        ));

    return (
        <div
            ref={wrapRef}
            className="auth-marquee-wrap auth-slide w-full overflow-hidden"
            style={{
                animationDelay: '.60s',
                ...(scroll && {
                    maskImage: 'linear-gradient(90deg, transparent, #000 8%, #000 92%, transparent)',
                    WebkitMaskImage: 'linear-gradient(90deg, transparent, #000 8%, #000 92%, transparent)',
                }),
            }}
        >
            <div
                ref={listRef}
                className={scroll ? 'auth-marquee flex gap-2 pe-2' : 'flex justify-center gap-2'}
                style={scroll ? ({ '--auth-marquee-duration': `${Math.round(duration)}s` } as React.CSSProperties) : undefined}
            >
                {chips('a')}
                {scroll && chips('b')}
            </div>
        </div>
    );
}

export function parseStats(value: string | undefined): AuthStat[] {
    try {
        const parsed = value ? JSON.parse(value) : [];
        if (Array.isArray(parsed)) {
            const rows = parsed
                .filter((row: any) => row?.title)
                .map((row: any) => ({ title: String(row.title), subtitle: String(row.subtitle || '') }));
            return rows;
        }
    } catch {
        // invalid JSON, show no highlights
    }
    return [];
}

const PREVIEW_WIDTH = 540;
const PREVIEW_HEIGHT = 250;

/**
 * The dashboard cards are laid out at a fixed size and scaled down to the width that is available,
 * so they stay visible on laptops, tablets and phones instead of being hidden.
 */
function ScaledPreview({ children }: { children: ReactNode }) {
    const wrapRef = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(PREVIEW_WIDTH);

    useLayoutEffect(() => {
        const measure = () => {
            if (wrapRef.current) setWidth(wrapRef.current.clientWidth || PREVIEW_WIDTH);
        };
        measure();
        const observer = new ResizeObserver(measure);
        if (wrapRef.current) observer.observe(wrapRef.current);
        return () => observer.disconnect();
    }, []);

    const scale = Math.min(width / PREVIEW_WIDTH, 1);

    return (
        <div
            ref={wrapRef}
            dir="ltr"
            className="auth-slide w-full"
            style={{ animationDelay: '.35s', height: PREVIEW_HEIGHT * scale }}
            aria-hidden="true"
        >
            <div
                className="relative text-left"
                style={{
                    width: PREVIEW_WIDTH,
                    height: PREVIEW_HEIGHT,
                    transform: `translateX(${(width - PREVIEW_WIDTH * scale) / 2}px) scale(${scale})`,
                    transformOrigin: 'top left',
                }}
            >
                {children}
            </div>
        </div>
    );
}

/** Text between *asterisks* is highlighted with the brand gradient, e.g. "One platform for every *team and workflow.*" */
function renderHeadline(text: string, primaryColor: string): ReactNode[] {
    return text.split(/\*([^*]+)\*/).map((part, index) =>
        index % 2 === 1 ? (
            <span
                key={index}
                className="bg-clip-text text-transparent"
                style={{ backgroundImage: `linear-gradient(90deg, ${primaryColor}, #f59e0b)` }}
            >
                {part}
            </span>
        ) : (
            part
        )
    );
}
