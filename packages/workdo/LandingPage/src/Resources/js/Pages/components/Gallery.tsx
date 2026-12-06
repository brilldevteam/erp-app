import { useEffect, useRef, useState } from 'react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Scope, Reveal, useReveal, SectionHead, imgSrc, reducedMotion, WRAP, SECTION } from './Header';
import { cn } from '@/lib/utils';

const PER_PAGE = 6;
const PAGE_SECONDS = 5;

function GalleryItem({ src, alt, index, onOpen }: { src: string; alt: string; index: number; onOpen: () => void }) {
    const r = useReveal<HTMLButtonElement>((index % 4) * 90);
    return (
        <button
            ref={r.ref}
            className={cn('group relative block h-[230px] w-full cursor-zoom-in overflow-hidden rounded-[18px] border border-[#e5e9f0] bg-[#f5f8f7] p-0 hover:shadow-[0_22px_44px_rgba(15,23,42,.12)] max-[559px]:flex-[0_0_82%] max-[559px]:snap-center', r.className)}
            style={r.style}
            onClick={onOpen}
            aria-label={alt}
        >
            <div className="h-full p-[18px] transition-transform duration-500 [transition-timing-function:cubic-bezier(.2,.8,.2,1)] group-hover:scale-105">
                <img src={src} alt={alt} width={480} height={300} loading="lazy" className="h-full w-full object-contain" />
            </div>
        </button>
    );
}

type Shots = { images: string[]; label: (i: number) => string; onOpen: (i: number) => void };

const ARROW = 'grid h-11 w-11 cursor-pointer place-items-center rounded-full border border-[#e5e9f0] bg-white text-slate-900 transition-colors duration-200 hover:border-[var(--p)] hover:bg-[var(--p)] hover:text-white focus-visible:outline focus-visible:outline-[3px] focus-visible:outline-offset-[3px] focus-visible:outline-[var(--s)]';

// true while the element is at least 20% on screen, so timers do not run for a section nobody sees
function useInView<T extends HTMLElement>() {
    const ref = useRef<T>(null);
    const [inView, setInView] = useState(false);
    useEffect(() => {
        if (!ref.current) return;
        const io = new IntersectionObserver(([e]) => setInView(e.isIntersecting), { threshold: 0.2 });
        io.observe(ref.current);
        return () => io.disconnect();
    }, []);
    return { ref, inView };
}

// Slider: 6 images per page (3 x 2), the next 6 slide in on a timer; one swipe row under 560px
function GallerySlider({ images, label, onOpen, lightboxOpen }: Shots & { lightboxOpen: boolean }) {
    const [page, setPage] = useState(0);
    const [paused, setPaused] = useState(false);
    const { ref, inView } = useInView<HTMLDivElement>();
    const pageCount = Math.max(1, Math.ceil(images.length / PER_PAGE));

    // paused while hovering, in the lightbox, off screen or with reduced motion
    useEffect(() => {
        if (pageCount < 2 || paused || !inView || lightboxOpen || reducedMotion()) return;
        const id = setTimeout(() => setPage((p) => (p + 1) % pageCount), PAGE_SECONDS * 1000);
        return () => clearTimeout(id);
    }, [pageCount, paused, inView, lightboxOpen, page]);

    const visible = images.slice(page * PER_PAGE, page * PER_PAGE + PER_PAGE);
    return (
        <div ref={ref} onMouseEnter={() => setPaused(true)} onMouseLeave={() => setPaused(false)}>
            <div key={page} className="grid animate-[lp-up_.5s_both] grid-cols-1 items-start gap-[18px] min-[560px]:grid-cols-2 min-[901px]:grid-cols-3 max-[559px]:flex max-[559px]:snap-x max-[559px]:snap-mandatory max-[559px]:gap-3.5 max-[559px]:overflow-x-auto max-[559px]:pb-2.5 motion-reduce:animate-none">
                {visible.map((src, i) => {
                    const index = page * PER_PAGE + i;
                    return <GalleryItem key={index} src={src} alt={label(index)} index={i} onOpen={() => onOpen(index)} />;
                })}
            </div>
            {pageCount > 1 && (
                <div className="mt-6 flex justify-center gap-2">
                    {Array.from({ length: pageCount }).map((_, p) => (
                        <button
                            key={p}
                            aria-label={`${p + 1}`}
                            aria-current={p === page}
                            onClick={() => setPage(p)}
                            className={cn('h-2.5 cursor-pointer rounded-full transition-all duration-300', p === page ? 'w-6 bg-[var(--p)]' : 'w-2.5 bg-slate-300 hover:bg-slate-400')}
                        />
                    ))}
                </div>
            )}
        </div>
    );
}

// Grid: every image at once, the first one twice as large from 901px
function GalleryGrid({ images, label, onOpen }: Shots) {
    return (
        <div className="grid grid-cols-2 gap-3 min-[901px]:grid-cols-3 min-[901px]:gap-[18px]">
            {images.map((src, i) => (
                <Reveal key={i} delay={(i % 3) * 90} className={cn(i === 0 && images.length > 3 && 'col-span-2 min-[901px]:row-span-2')}>
                    <button
                        className="group block h-full min-h-[140px] w-full cursor-zoom-in overflow-hidden rounded-[18px] border border-[#e5e9f0] bg-[#f5f8f7] p-3 hover:shadow-[0_22px_44px_rgba(15,23,42,.12)] sm:min-h-[200px] sm:p-[18px]"
                        onClick={() => onOpen(i)}
                        aria-label={label(i)}
                    >
                        <img src={src} alt={label(i)} width={480} height={300} loading="lazy" className="h-full w-full object-contain transition-transform duration-500 group-hover:scale-105 motion-reduce:transition-none" />
                    </button>
                </Reveal>
            ))}
        </div>
    );
}

// Masonry: uneven image blocks flow down columns while preserving the same lightbox action.
function GalleryMasonry({ images, label, onOpen }: Shots) {
    return (
        <div className="columns-1 gap-4 sm:columns-2 lg:columns-3">
            {images.map((src, i) => (
                <Reveal key={i} delay={(i % 3) * 90} className="mb-4 break-inside-avoid">
                    <button className="group block w-full cursor-zoom-in overflow-hidden rounded-[18px] border border-[#e5e9f0] bg-[#f5f8f7] p-3 hover:shadow-[0_22px_44px_rgba(15,23,42,.12)]" onClick={() => onOpen(i)} aria-label={label(i)}>
                        <img src={src} alt={label(i)} width={480} height={300} loading="lazy" className="h-auto w-full object-contain transition-transform duration-500 group-hover:scale-105 motion-reduce:transition-none" />
                    </button>
                </Reveal>
            ))}
        </div>
    );
}

// Stacked: the current image in front with the next two peeking out behind it; moves on every 5s or with the arrows
function GalleryStack({ images, label, onOpen, lightboxOpen }: Shots & { lightboxOpen: boolean }) {
    const [active, setActive] = useState(0);
    const [paused, setPaused] = useState(false);
    const { ref, inView } = useInView<HTMLDivElement>();
    const count = images.length;
    const go = (i: number) => setActive((i + count) % count);

    useEffect(() => {
        if (count < 2 || paused || !inView || lightboxOpen || reducedMotion()) return;
        const id = setTimeout(() => setActive((a) => (a + 1) % count), PAGE_SECONDS * 1000);
        return () => clearTimeout(id);
    }, [count, paused, inView, lightboxOpen, active]);

    // position 0 is the front card, 1 and 2 sit behind it; the rest are hidden
    const place = ['z-30 translate-y-0 scale-100 opacity-100', 'z-20 -translate-y-6 scale-[.94] opacity-80', 'z-10 -translate-y-12 scale-[.88] opacity-50'];
    return (
        <Reveal>
            <div ref={ref} className="mx-auto max-w-[900px]" onMouseEnter={() => setPaused(true)} onMouseLeave={() => setPaused(false)}>
                <div className="relative mt-14 aspect-[16/10]">
                    {images.map((src, i) => {
                        const pos = (i - active + count) % count;
                        const front = pos === 0;
                        return (
                            <button
                                key={i}
                                tabIndex={front ? 0 : -1}
                                aria-hidden={front ? undefined : true}
                                onClick={() => (front ? onOpen(i) : go(i))}
                                aria-label={label(i)}
                                className={cn(
                                    'absolute inset-0 origin-top overflow-hidden rounded-[22px] border border-[#e5e9f0] bg-[#f5f8f7] p-4 shadow-[0_30px_60px_-30px_rgba(15,23,42,.45)] transition-[transform,opacity] duration-700 ease-[cubic-bezier(.2,.8,.2,1)] motion-reduce:transition-none sm:p-6',
                                    front ? 'cursor-zoom-in' : 'cursor-pointer',
                                    place[pos] || 'pointer-events-none z-0 -translate-y-12 scale-[.88] opacity-0',
                                )}
                            >
                                <img src={src} alt={label(i)} width={900} height={560} loading="lazy" className="h-full w-full object-contain" />
                            </button>
                        );
                    })}
                </div>
                {count > 1 && (
                    <div className="mt-8 flex items-center justify-center gap-5">
                        <button type="button" className={ARROW} onClick={() => go(active - 1)} aria-label="Previous"><ChevronLeft className="h-5 w-5 rtl:rotate-180" /></button>
                        <span className="min-w-[56px] text-center text-sm font-semibold text-[#5b6678]">{active + 1} / {count}</span>
                        <button type="button" className={ARROW} onClick={() => go(active + 1)} aria-label="Next"><ChevronRight className="h-5 w-5 rtl:rotate-180" /></button>
                    </div>
                )}
            </div>
        </Reveal>
    );
}

// Carousel: a free-scrolling row of large shots with previous / next buttons
function GalleryCarousel({ images, label, onOpen }: Shots) {
    const track = useRef<HTMLDivElement>(null);
    const move = (step: 1 | -1) => {
        const el = track.current;
        if (!el) return;
        const card = el.firstElementChild as HTMLElement | null;
        // in RTL the row runs the other way, so "next" scrolls towards negative scrollLeft
        const dir = getComputedStyle(el).direction === 'rtl' ? -1 : 1;
        el.scrollBy({ left: step * dir * (card ? card.offsetWidth : el.clientWidth), behavior: reducedMotion() ? 'auto' : 'smooth' });
    };
    return (
        <Reveal>
            <div ref={track} className="-mx-2 flex snap-x snap-mandatory overflow-x-auto pb-4 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                {images.map((src, i) => (
                    <div key={i} className="w-[86%] flex-none snap-start px-2 sm:w-[62%] lg:w-[44%]">
                        <button
                            className="group block h-[240px] w-full cursor-zoom-in overflow-hidden rounded-[22px] border border-[#e5e9f0] bg-[#f5f8f7] p-5 hover:shadow-[0_22px_44px_rgba(15,23,42,.12)] sm:h-[300px]"
                            onClick={() => onOpen(i)}
                            aria-label={label(i)}
                        >
                            <img src={src} alt={label(i)} width={640} height={400} loading="lazy" className="h-full w-full object-contain transition-transform duration-500 group-hover:scale-105 motion-reduce:transition-none" />
                        </button>
                    </div>
                ))}
            </div>
            {images.length > 1 && (
                <div className="mt-6 flex justify-center gap-3">
                    <button type="button" className={ARROW} onClick={() => move(-1)} aria-label="Previous"><ChevronLeft className="h-5 w-5 rtl:rotate-180" /></button>
                    <button type="button" className={ARROW} onClick={() => move(1)} aria-label="Next"><ChevronRight className="h-5 w-5 rtl:rotate-180" /></button>
                </div>
            )}
        </Reveal>
    );
}

// Lightbox: one large image with a row of thumbnails to switch it; the large image opens full screen
function GalleryShowcase({ images, label, onOpen }: Shots) {
    const [active, setActive] = useState(0);
    return (
        <Reveal className="mx-auto max-w-[960px]">
            <button
                key={active}
                className="group block aspect-[16/9] w-full cursor-zoom-in overflow-hidden rounded-[22px] border border-[#e5e9f0] bg-[#f5f8f7] p-4 shadow-[0_30px_60px_-34px_rgba(15,23,42,.45)] animate-[lp-fade_.4s_ease_both] motion-reduce:animate-none sm:p-7"
                onClick={() => onOpen(active)}
                aria-label={label(active)}
            >
                <img src={images[active]} alt={label(active)} width={960} height={540} className="h-full w-full object-contain transition-transform duration-500 group-hover:scale-[1.03] motion-reduce:transition-none" />
            </button>
            {images.length > 1 && (
                <div className="mt-4 flex justify-center gap-3 overflow-x-auto pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    {images.map((src, i) => (
                        <button
                            key={i}
                            onClick={() => setActive(i)}
                            aria-label={label(i)}
                            aria-current={i === active ? true : undefined}
                            className={cn(
                                'h-16 w-24 flex-none cursor-pointer overflow-hidden rounded-xl border-2 bg-[#f5f8f7] p-1.5 transition-[border-color,opacity] duration-200 sm:h-20 sm:w-32',
                                i === active ? 'border-[var(--p)] opacity-100' : 'border-transparent opacity-60 hover:opacity-100',
                            )}
                        >
                            <img src={src} alt="" width={128} height={80} loading="lazy" className="h-full w-full object-contain" />
                        </button>
                    ))}
                </div>
            )}
        </Reveal>
    );
}

export default function Gallery({ settings }: { settings?: any }) {
    const data = settings?.config_sections?.sections?.gallery || {};
    const images: string[] = (data.images || []).filter((i: string) => i).map(imgSrc);
    const [current, setCurrent] = useState<number | null>(null);
    const go = (i: number) => setCurrent((i + images.length) % images.length);
    const label = (i: number) => `${data.title || 'Gallery'} ${i + 1}`;

    useEffect(() => {
        if (current === null) return;
        const onKey = (e: KeyboardEvent) => {
            const rtl = document.documentElement.dir === 'rtl';
            if (e.key === 'Escape') setCurrent(null);
            if (e.key === 'ArrowRight') go(current + (rtl ? -1 : 1));
            if (e.key === 'ArrowLeft') go(current + (rtl ? 1 : -1));
        };
        document.body.style.overflow = 'hidden';
        window.addEventListener('keydown', onKey);
        return () => { document.body.style.overflow = ''; window.removeEventListener('keydown', onKey); };
    }, [current, images.length]);

    if (images.length === 0) return null;
    // Gallery > Gallery Variant: gallery1 Slider, gallery2 Grid, gallery3 Stacked, gallery4 Carousel, gallery5 Lightbox
    const variant: string = ['gallery2', 'gallery3', 'gallery4', 'gallery5', 'gallery6'].includes(data.variant) ? data.variant : 'gallery1';
    const shots: Shots = { images, label, onOpen: setCurrent };
    const round = 'absolute grid h-10 w-10 cursor-pointer place-items-center rounded-full bg-white';
    return (
        <Scope settings={settings}>
            <section id="gallery" className={cn(SECTION, 'pt-0 md:pt-0')}>
                <div className={WRAP}>
                    <SectionHead title={data.title} subtitle={data.subtitle} />
                    {variant === 'gallery2' ? <GalleryGrid {...shots} />
                        : variant === 'gallery6' ? <GalleryMasonry {...shots} />
                        : variant === 'gallery3' ? <GalleryStack {...shots} lightboxOpen={current !== null} />
                        : variant === 'gallery4' ? <GalleryCarousel {...shots} />
                        : variant === 'gallery5' ? <GalleryShowcase {...shots} />
                        : <GallerySlider {...shots} lightboxOpen={current !== null} />}
                </div>
            </section>
            {current !== null && (
                <div className="fixed inset-0 z-50 grid animate-[lp-fade_.25s] place-items-center bg-[rgba(15,23,42,.8)] p-6" role="dialog" aria-modal="true" onClick={(e) => { if (e.target === e.currentTarget) setCurrent(null); }}>
                    <button className={cn(round, 'top-[18px] text-[22px] [inset-inline-end:22px]')} onClick={() => setCurrent(null)} aria-label="Close">×</button>
                    <button className={cn(round, 'top-1/2 -translate-y-1/2 text-[26px] [inset-inline-start:22px]')} aria-label="Previous" onClick={(e) => { e.stopPropagation(); go(current - 1); }}>‹</button>
                    <div className="h-[min(560px,80vh)] w-[min(900px,100%)] animate-[lp-pop_.3s_cubic-bezier(.2,.8,.2,1)] rounded-[18px] bg-[#f5f8f7] p-7">
                        <img src={images[current]} alt={label(current)} className="h-full w-full object-contain" />
                    </div>
                    <button className={cn(round, 'top-1/2 -translate-y-1/2 text-[26px] [inset-inline-end:22px]')} aria-label="Next" onClick={(e) => { e.stopPropagation(); go(current + 1); }}>›</button>
                </div>
            )}
        </Scope>
    );
}
