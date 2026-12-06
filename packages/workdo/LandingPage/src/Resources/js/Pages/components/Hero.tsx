import { useEffect, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { useTranslation } from 'react-i18next';
import { createPortal } from 'react-dom';
import { Users, Calculator, Play, X } from 'lucide-react';
import { Scope, reducedMotion, imgSrc, youtubeId, BTN, BTN_P, LEAD, WRAP } from './Header';
import { cn } from '@/lib/utils';

const UP = 'animate-[lp-up_.8s_cubic-bezier(.2,.8,.2,1)_both] motion-reduce:animate-none';
const TILE = 'absolute hidden h-14 w-14 place-items-center rounded-2xl border border-[#e5e9f0] bg-white text-[var(--s)] shadow-[0_14px_34px_rgba(15,23,42,.14)] animate-[lp-bob_6s_ease-in-out_infinite] min-[1181px]:grid motion-reduce:animate-none';

// Placeholder page drawn in the side windows when the Gallery has no screenshots to show there
function SkeletonPage() {
    return (
        <div className="flex h-full flex-col gap-3 p-5" aria-hidden="true">
            <div className="flex items-center gap-2">
                <i className="h-4 w-4 rounded bg-[var(--p)]" />
                <i className="h-2 w-16 rounded-full bg-[#dbe1ea]" />
                <i className="ms-auto h-5 w-14 rounded-md bg-[var(--p)] opacity-80" />
            </div>
            <div className="mt-3 grid flex-1 grid-cols-[1.1fr_1fr] gap-4">
                <div className="flex flex-col gap-2 pt-2">
                    <i className="h-2 w-14 rounded-full bg-[color-mix(in_srgb,var(--p)_45%,#fff)]" />
                    <i className="h-3.5 w-[90%] rounded bg-[#1e293b]" />
                    <i className="h-3.5 w-[70%] rounded bg-[var(--p)]" />
                    <i className="mt-1 h-1.5 w-[85%] rounded-full bg-[#e2e8f0]" />
                    <i className="h-1.5 w-[75%] rounded-full bg-[#e2e8f0]" />
                    <div className="mt-2 flex gap-2"><i className="h-5 w-16 rounded-full bg-[var(--p)]" /><i className="h-5 w-14 rounded-full border border-[#cbd5e1]" /></div>
                </div>
                <div className="rounded-xl bg-[linear-gradient(135deg,color-mix(in_srgb,var(--p)_30%,#fff),color-mix(in_srgb,var(--s)_20%,#fff))]" />
            </div>
            <div className="grid grid-cols-3 gap-2">
                {[0, 1, 2].map((i) => <i key={i} className="h-10 rounded-lg bg-[#f1f5f9]" />)}
            </div>
        </div>
    );
}

// One of the two tilted windows peeking out behind the main frame (desktop only).
// The rise-in animation sits on the outer box so it does not replace the tilt on the inner one.
function SideWindow({ side, image, preview = false }: { side: 'left' | 'right'; image?: string; preview?: boolean }) {
    const [broken, setBroken] = useState(false);
    useEffect(() => setBroken(false), [image]);
    return (
        <div
            aria-hidden="true"
            className={cn(
                'absolute top-[70px] w-[44%] animate-[lp-rise_1.1s_.75s_cubic-bezier(.2,.8,.2,1)_backwards] motion-reduce:animate-none',
                preview ? 'block' : 'hidden lg:block',
                side === 'left' ? 'left-0' : 'right-0',
            )}
        >
            <div
                className={cn(
                    'overflow-hidden rounded-[14px] border border-[#e5e9f0] bg-white dark:bg-card shadow-[0_24px_60px_rgba(15,23,42,.16)]',
                    side === 'left'
                        ? 'origin-left [transform:perspective(1600px)_rotateY(22deg)_rotateZ(-3deg)]'
                        : 'origin-right [transform:perspective(1600px)_rotateY(-22deg)_rotateZ(3deg)]',
                )}
            >
                <div className="flex gap-1.5 border-b border-[#e5e9f0] bg-[#f5f8f7] px-3 py-2.5">
                    <i className="h-2 w-2 rounded-full bg-[#ff5f57]" /><i className="h-2 w-2 rounded-full bg-[#febc2e]" /><i className="h-2 w-2 rounded-full bg-[#28c840]" />
                </div>
                <div className="aspect-[16/10]">
                    {image && !broken ? <img src={image} alt="" loading="lazy" onError={() => setBroken(true)} className="h-full w-full object-cover object-top" /> : <SkeletonPage />}
                </div>
            </div>
        </div>
    );
}

export default function Hero({ settings, preview = false }: { settings?: any; preview?: boolean }) {
    const { t } = useTranslation();
    const data = settings?.config_sections?.sections?.hero || {};
    const title: string = data.title || '';
    // image only: the image is shown. With a YouTube link too: the image is the video's cover (YouTube's own
    // thumbnail when there is no image) and the play button opens the video in a popup.
    const videoId = youtubeId(data.video_url);
    const heroImage = imgSrc(data.image);
    // the side windows show Hero > Left / Right Side Image; when one is not set, a Gallery screenshot,
    // and when there is none of those either, a drawn placeholder page
    const gallery: string[] = (settings?.config_sections?.sections?.gallery?.images || []).filter(Boolean);
    const sideImages = [imgSrc(data.left_image || gallery[0]), imgSrc(data.right_image || gallery[1])];
    const [open, setOpen] = useState(false);
    const [thumb, setThumb] = useState<'maxresdefault' | 'hqdefault'>('maxresdefault');
    const closeRef = useRef<HTMLButtonElement>(null);
    const bgRef = useRef<HTMLDivElement>(null);
    const frameRef = useRef<HTMLDivElement>(null);
    const wrapRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (reducedMotion()) return;
        const onScroll = () => { if (bgRef.current) bgRef.current.style.transform = `translateY(${window.scrollY * 0.12}px)`; };
        window.addEventListener('scroll', onScroll, { passive: true });
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    // Slight 3D tilt of the hero image on mouse move (devices with hover only)
    useEffect(() => {
        const wrap = wrapRef.current, frame = frameRef.current;
        if (!wrap || !frame || reducedMotion() || !window.matchMedia('(hover:hover)').matches) return;
        const move = (e: MouseEvent) => {
            const r = frame.getBoundingClientRect();
            const x = (e.clientX - r.left) / r.width - 0.5, y = (e.clientY - r.top) / r.height - 0.5;
            frame.style.transform = `perspective(1200px) rotateY(${x * 7}deg) rotateX(${-y * 7}deg)`;
        };
        const leave = () => { frame.style.transform = ''; };
        wrap.addEventListener('mousemove', move);
        wrap.addEventListener('mouseleave', leave);
        return () => { wrap.removeEventListener('mousemove', move); wrap.removeEventListener('mouseleave', leave); };
    }, [heroImage, videoId]);

    useEffect(() => { setOpen(false); setThumb('maxresdefault'); }, [videoId]);

    // While the video popup is open: Esc closes it, the page behind does not scroll, focus starts on the close button
    useEffect(() => {
        if (!open) return;
        const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') setOpen(false); };
        const overflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', onKey);
        closeRef.current?.focus();
        return () => { document.body.style.overflow = overflow; document.removeEventListener('keydown', onKey); };
    }, [open]);

    // Text between *stars* is highlighted while the stars themselves stay hidden.
    // Keep the old highlight_text value as a fallback for landing pages saved before this format existed.
    const markedParts = title.split(/(\*[^*]+\*)/g).filter(Boolean);
    const hasMarkedHighlight = markedParts.some((part) => part.startsWith('*') && part.endsWith('*'));
    const wordItems = markedParts.flatMap((part) => {
        const isHighlighted = part.startsWith('*') && part.endsWith('*');
        const text = isHighlighted ? part.slice(1, -1) : part;
        return text.split(/\s+/).filter(Boolean).map((word) => ({ word, highlighted: isHighlighted }));
    });
    const legacyHighlight = !hasMarkedHighlight ? String(data.highlight_text || '').trim() : '';
    if (legacyHighlight) {
        const legacyWords = legacyHighlight.split(/\s+/).filter(Boolean);
        for (let i = 0; i + legacyWords.length <= wordItems.length; i++) {
            if (wordItems.slice(i, i + legacyWords.length).map((item) => item.word).join(' ') === legacyHighlight) {
                legacyWords.forEach((_, offset) => { wordItems[i + offset].highlighted = true; });
            }
        }
    }
    const accessibleTitle = wordItems.map((item) => item.word).join(' ');

    if (!title && !data.subtitle && !heroImage && !videoId) return null;

    // Hero > Hero Variant: hero1 Centered Showcase (text on top, layered frames below), hero2 Image Right Split,
    // hero3 Background Image, hero4 Minimal (text only), hero5 Image Left Split
    const variant: string = ['hero2', 'hero3', 'hero4', 'hero5'].includes(data.variant) ? data.variant : 'hero1';
    const split = variant === 'hero2' || variant === 'hero5';
    const onImage = variant === 'hero3' && !!heroImage;
    // the browser frame with the image / video cover; the other variants show a Watch video button for the video
    const showFrame = variant === 'hero1' || split;

    return (
        <Scope settings={settings}>
            {/* lp-hero: landing.css slides this section up under a see-through header; left off for the background image so the image starts below the header */}
            <section className={cn('relative pt-8 md:pt-12', !onImage && 'lp-hero', onImage ? 'overflow-hidden bg-slate-900 pb-20 text-white md:pb-28' : 'bg-[radial-gradient(900px_420px_at_80%_-10%,var(--tint),transparent_70%)] pb-0 text-slate-900', variant === 'hero4' && 'pb-8 md:pb-12')}>
                {onImage ? (
                    // Background Image: the hero image fills the section under a dark wash so the white text stays readable
                    <>
                        <img src={heroImage} alt="" className="absolute inset-0 h-full w-full object-cover" />
                        <div className="absolute inset-0 bg-[linear-gradient(180deg,rgba(15,23,42,.55),rgba(15,23,42,.8))]" aria-hidden="true" />
                    </>
                ) : (
                    <div ref={bgRef} className="lp-dots pointer-events-none absolute inset-0 overflow-hidden">
                        <i className="absolute -top-[120px] h-[420px] w-[420px] animate-[lp-fl_12s_ease-in-out_infinite] rounded-full bg-[var(--p)] opacity-[.14] blur-[70px] [inset-inline-start:-80px]" />
                        <i className="absolute top-20 h-[360px] w-[360px] animate-[lp-fl_12s_ease-in-out_infinite] rounded-full bg-[var(--s)] opacity-[.14] blur-[70px] [animation-delay:-4s] [inset-inline-end:-100px]" />
                    </div>
                )}
                <div className={cn(WRAP, 'relative z-[1]')}>
                    {/* the floating icon tiles belong to the centred layouts */}
                    {(variant === 'hero1' || variant === 'hero4') && (
                        <>
                            <div className={cn(TILE, 'top-[230px] [inset-inline-start:0]')}><Users className="h-6 w-6" strokeWidth={1.8} /></div>
                            <div className={cn(TILE, 'top-[340px] [animation-delay:-2s] [inset-inline-end:0]')}><Calculator className="h-6 w-6" strokeWidth={1.8} /></div>
                        </>
                    )}
                    <div className={cn(split && 'grid items-center gap-x-14 lg:grid-cols-2')}>
                        <div className={cn(split ? 'text-center lg:text-start' : 'mx-auto max-w-[820px] text-center')}>
                            {data.badge_text && (
                                <span className={cn(UP, 'mb-[22px] inline-flex items-center gap-2 rounded-full border border-[#e5e9f0] bg-white px-3.5 py-1.5 text-[13px] font-semibold text-[var(--a)]')}>
                                    <b className="h-2 w-2 animate-[lp-pulse_2s_infinite] rounded-full bg-[var(--p)]" />{data.badge_text}
                                </span>
                            )}
                            {title && (
                                <h1 aria-label={accessibleTitle} className={cn('font-extrabold leading-[1.12] tracking-[-0.025em]', split ? 'text-[clamp(34px,4.4vw,54px)]' : 'text-[clamp(36px,5.6vw,62px)]', onImage && 'text-white')}>
                                    {wordItems.map(({ word, highlighted }, i) => (
                                        <span key={i}>
                                            <span className="inline-block overflow-hidden pb-[.1em] align-top" aria-hidden="true" style={{ '--i': i } as CSSProperties}>
                                                <span
                                                    className="inline-block translate-y-[112%] animate-[lp-wup_.85s_cubic-bezier(.2,.8,.2,1)_forwards] [animation-delay:calc(.15s+var(--i)*.07s)] motion-reduce:translate-y-0 motion-reduce:animate-none"
                                                    style={highlighted ? { color: 'var(--p)' } : undefined}
                                                >
                                                    {word}
                                                </span>
                                            </span>{' '}
                                        </span>
                                    ))}
                                </h1>
                            )}
                            {data.subtitle && <p className={cn(LEAD, UP, 'mx-auto mt-5 max-w-[56ch] [animation-delay:.2s]', split && 'lg:mx-0', onImage && 'text-white/85')}>{data.subtitle}</p>}
                            <div className={cn(UP, 'mt-[30px] flex flex-wrap items-center justify-center gap-3 [animation-delay:.3s]', split && 'lg:justify-start')}>
                                {data.primary_button_text && <a className={cn(BTN, BTN_P)} href={data.primary_button_link || route('register')}>{data.primary_button_text}</a>}
                                {data.secondary_button_text && <a className={BTN} href={data.secondary_button_link || route('login')}>{data.secondary_button_text}</a>}
                                {!showFrame && videoId && (
                                    <button type="button" onClick={() => setOpen(true)} className={cn('group inline-flex cursor-pointer items-center gap-3 rounded-full py-1.5 pe-4 ps-1.5 font-semibold transition-colors', onImage ? 'text-white hover:bg-white/10' : 'text-slate-900 hover:bg-[var(--tint)]')}>
                                        <span className="relative grid h-11 w-11 place-items-center rounded-full bg-[var(--p)] text-white shadow-[0_8px_20px_color-mix(in_srgb,var(--p)_40%,transparent)] transition-transform group-hover:scale-110">
                                            <span className="absolute inset-0 animate-[lp-wave_2.4s_cubic-bezier(.2,.6,.4,1)_infinite] rounded-full border-2 border-[var(--p)] motion-reduce:hidden" aria-hidden />
                                            <Play className="h-4 w-4 translate-x-px fill-current" aria-hidden />
                                        </span>
                                        {t('Watch video')}
                                    </button>
                                )}
                            </div>
                        </div>
                        {showFrame && (heroImage || videoId) && (
                            <div ref={wrapRef} className={cn('relative', split ? 'mt-12 lg:mt-0' : 'mt-[52px]', variant === 'hero5' && 'lg:order-first')}>
                                {/* layered look: two tilted windows behind the main one on desktop */}
                                {!split && <SideWindow side="left" image={sideImages[0]} preview={preview} />}
                                {!split && <SideWindow side="right" image={sideImages[1]} preview={preview} />}
                                {/* browser-style frame (dots bar, border, shadow) around the screenshot or video */}
                                <div
                                    ref={frameRef}
                                    className={cn(split ? "relative z-10 mx-auto max-w-[640px] lg:max-w-none" : "relative z-10 mx-auto max-w-[1040px] lg:max-w-[700px] lg:shadow-[0_40px_90px_rgba(15,23,42,.28)]", "animate-[lp-rise_1.1s_.45s_cubic-bezier(.2,.8,.2,1)_backwards] overflow-hidden rounded-[18px] border border-[#e5e9f0] bg-white shadow-[0_30px_70px_rgba(15,23,42,.12)] transition-transform [transition-duration:250ms] ease-out will-change-transform motion-reduce:animate-none")}
                                >
                                    <div className="flex gap-1.5 border-b border-[#e5e9f0] bg-[#f5f8f7] px-4 py-3" aria-hidden="true">
                                        <i className="h-2.5 w-2.5 rounded-full bg-[#ff5f57]" /><i className="h-2.5 w-2.5 rounded-full bg-[#febc2e]" /><i className="h-2.5 w-2.5 rounded-full bg-[#28c840]" />
                                    </div>
                                    {videoId ? (
                                        // 16:9 video thumbnail with a play button; the video itself opens in a popup on click
                                        <button
                                            type="button"
                                            onClick={() => setOpen(true)}
                                            aria-label={t('Play video')}
                                            className="group relative block aspect-video w-full cursor-pointer overflow-hidden bg-slate-900 focus-visible:outline-none"
                                        >
                                            {heroImage ? (
                                                <img src={heroImage} alt="" className="absolute inset-0 h-full w-full object-cover object-top transition-transform duration-700 group-hover:scale-[1.03]" />
                                            ) : (
                                                <img
                                                    src={`https://i.ytimg.com/vi/${videoId}/${thumb}.jpg`}
                                                    alt=""
                                                    // not every video has a full-HD thumbnail; YouTube then serves a 120px grey placeholder
                                                    onLoad={(e) => { if (thumb === 'maxresdefault' && e.currentTarget.naturalWidth <= 120) setThumb('hqdefault'); }}
                                                    onError={() => setThumb('hqdefault')}
                                                    className="absolute inset-0 h-full w-full object-cover transition-transform duration-700 group-hover:scale-[1.03]"
                                                />
                                            )}
                                            <span className="absolute left-1/2 top-1/2 grid h-[78px] w-[78px] -translate-x-1/2 -translate-y-1/2 place-items-center sm:h-[92px] sm:w-[92px]">
                                                {/* three waves spreading out one after another */}
                                                {[0, 1, 2].map((n) => (
                                                    <span
                                                        key={n}
                                                        className="absolute inset-0 animate-[lp-wave_2.4s_cubic-bezier(.2,.6,.4,1)_infinite] rounded-full border-2 border-white bg-[color-mix(in_srgb,var(--p)_25%,transparent)] motion-reduce:hidden"
                                                        style={{ animationDelay: `${n * 0.8}s` }}
                                                        aria-hidden
                                                    />
                                                ))}
                                                {/* brand-coloured ring turning around the button */}
                                                <span className="absolute -inset-2.5 animate-[spin_5s_linear_infinite] rounded-full [background:conic-gradient(from_0deg,var(--p),transparent_35%,var(--s),transparent_75%,var(--p))] [-webkit-mask:radial-gradient(farthest-side,transparent_calc(100%-3px),#000_calc(100%-3px))] [mask:radial-gradient(farthest-side,transparent_calc(100%-3px),#000_calc(100%-3px))] motion-reduce:animate-none" aria-hidden />
                                                {/* hover: the button fills with the brand colour and glows */}
                                                <span className="relative grid h-full w-full place-items-center rounded-full bg-white text-[var(--p)] shadow-[0_14px_36px_rgba(15,23,42,.35)] transition-[transform,background-color,color,box-shadow] duration-300 group-hover:scale-110 group-hover:bg-[var(--p)] group-hover:text-white group-hover:shadow-[0_0_0_8px_color-mix(in_srgb,var(--p)_25%,transparent),0_16px_44px_color-mix(in_srgb,var(--p)_60%,transparent)] group-active:scale-95 group-focus-visible:outline group-focus-visible:outline-[3px] group-focus-visible:outline-offset-[8px] group-focus-visible:outline-white">
                                                    <Play className="h-8 w-8 translate-x-[3px] fill-current transition-transform duration-300 group-hover:scale-110 sm:h-9 sm:w-9" aria-hidden />
                                                </span>
                                            </span>
                                        </button>
                                    ) : (
                                        // eslint-disable-next-line react/no-unknown-property
                                        <img
                                            src={heroImage}
                                            alt={title || t('Dashboard preview')}
                                            width={1040}
                                            height={620}
                                            loading="eager"
                                            {...({ fetchpriority: 'high' } as any)}
                                            className="block h-auto w-full"
                                        />
                                    )}
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            </section>
            {open && videoId && createPortal(
                // the page behind goes dark; a click outside the video or the × closes it and stops the video
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-label={title || t('Product video')}
                    onClick={() => setOpen(false)}
                    className="fixed inset-0 z-[1000] grid animate-[lp-fade_.25s_ease-out_both] place-items-center bg-slate-950/90 p-4 backdrop-blur-sm motion-reduce:animate-none sm:p-8"
                >
                    <button
                        ref={closeRef}
                        type="button"
                        onClick={() => setOpen(false)}
                        aria-label={t('Close')}
                        className="absolute top-4 grid h-11 w-11 cursor-pointer place-items-center rounded-full bg-white/10 text-white transition-colors [inset-inline-end:16px] hover:bg-white/20 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                    >
                        <X className="h-6 w-6" />
                    </button>
                    <div onClick={(e) => e.stopPropagation()} className="aspect-video w-full max-w-[1100px] animate-[lp-pop_.3s_cubic-bezier(.2,.8,.2,1)_both] overflow-hidden rounded-2xl bg-black shadow-[0_30px_90px_rgba(0,0,0,.6)] motion-reduce:animate-none">
                        <iframe
                            src={`https://www.youtube-nocookie.com/embed/${videoId}?autoplay=1&rel=0&modestbranding=1&playsinline=1`}
                            title={title || t('Product video')}
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                            allowFullScreen
                            className="h-full w-full border-0"
                        />
                    </div>
                </div>,
                document.body,
            )}
        </Scope>
    );
}
