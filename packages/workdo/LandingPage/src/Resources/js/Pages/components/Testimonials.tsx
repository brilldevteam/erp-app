import { useEffect, useRef, useState } from 'react';
import { Quote, Star } from 'lucide-react';
import { Scope, Reveal, SectionHead, imgSrc, reducedMotion, WRAP, SECTION } from './Header';
import { cn } from '@/lib/utils';

interface Testimonial {
    name?: string;
    role?: string;
    quote?: string;
    image?: string;
    rating?: number | string;
}

const AUTOPLAY_MS = 5000;

// cards in view: 1 on phones, 2 on tablets, 3 from 1024px (same breakpoints as the sm / lg classes on the track)
const perView = () => (typeof window === 'undefined' ? 3 : window.innerWidth >= 1024 ? 3 : window.innerWidth >= 640 ? 2 : 1);
const ratingOf = (item: Testimonial) => Math.max(0, Math.min(5, Number(item.rating) || 0));

function Avatar({ item, className }: { item: Testimonial; className?: string }) {
    return (
        <span className={cn('h-11 w-11 flex-none overflow-hidden rounded-full bg-white shadow-[0_2px_8px_rgba(15,23,42,.12)]', className)}>
            {item.image
                ? <img src={imgSrc(item.image)} alt="" loading="lazy" className="h-full w-full object-cover" />
                : <span className="grid h-full w-full place-items-center bg-[var(--p)] text-base font-bold text-white">{(item.name || '?').charAt(0).toUpperCase()}</span>}
        </span>
    );
}

function Stars({ item, className, empty = 'fill-[#e5e9f0] text-[#e5e9f0]', full = 'fill-[var(--p)] text-[var(--p)]' }: { item: Testimonial; className?: string; empty?: string; full?: string }) {
    const rating = ratingOf(item);
    if (rating === 0) return null;
    return (
        <div className={cn('flex gap-0.5', className)} aria-label={`${rating} / 5`}>
            {[1, 2, 3, 4, 5].map((n) => <Star key={n} className={cn('h-4 w-4', n <= rating ? full : empty)} aria-hidden />)}
        </div>
    );
}

function Person({ item, light }: { item: Testimonial; light?: boolean }) {
    return (
        <div className="flex min-w-0 items-center gap-3">
            <Avatar item={item} />
            <div className="min-w-0">
                {item.name && <strong className={cn('block truncate text-[15px] font-bold', light ? 'text-white' : 'text-slate-900')}>{item.name}</strong>}
                {item.role && <span className={cn('block truncate text-[13px]', light ? 'text-white/75' : 'text-[#5b6678]')}>{item.role}</span>}
            </div>
        </div>
    );
}

// moves on every few seconds while on screen, not hovered and motion is allowed
function useAutoplay(count: number, paused: boolean) {
    const [active, setActive] = useState(0);
    const ref = useRef<HTMLDivElement>(null);
    const [inView, setInView] = useState(false);
    useEffect(() => {
        if (!ref.current) return;
        const io = new IntersectionObserver(([e]) => setInView(e.isIntersecting), { threshold: 0.2 });
        io.observe(ref.current);
        return () => io.disconnect();
    }, []);
    useEffect(() => {
        if (count < 2 || paused || !inView || reducedMotion()) return;
        const id = setTimeout(() => setActive((a) => (a + 1) % count), AUTOPLAY_MS);
        return () => clearTimeout(id);
    }, [count, paused, inView, active]);
    return { ref, active: Math.min(active, Math.max(0, count - 1)), setActive };
}

// Carousel: speech-bubble cards that move on by one card on their own; hovering the row stops them
function TestimonialCarousel({ items }: { items: Testimonial[] }) {
    const [active, setActive] = useState(0);
    const [paused, setPaused] = useState(false);
    const [per, setPer] = useState(perView);
    const count = items.length;
    // the last start position that still fills the row; after it the row goes back to the first card
    const last = Math.max(0, count - per);
    const current = Math.min(active, last);

    useEffect(() => {
        const onResize = () => setPer(perView());
        window.addEventListener('resize', onResize);
        return () => window.removeEventListener('resize', onResize);
    }, []);

    useEffect(() => {
        if (last === 0 || paused || reducedMotion()) return;
        const timer = window.setInterval(() => setActive((i) => (Math.min(i, last) >= last ? 0 : i + 1)), AUTOPLAY_MS);
        return () => window.clearInterval(timer);
    }, [last, paused]);

    return (
        <Reveal
            // the padding (offset by the negative margin) leaves room for the card shadows inside the clipped area
            className="-mx-3 overflow-hidden px-3"
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
        >
            {/* fewer cards than fit are centred; otherwise the track shifts one card width per step (mirrored in RTL) */}
            <div
                className={cn(
                    'flex pb-8 pt-6 transition-transform duration-700 ease-[cubic-bezier(.2,.8,.2,1)] [--dir:1] [--per:1] motion-reduce:transition-none rtl:[--dir:-1] sm:[--per:2] lg:[--per:3]',
                    last === 0 && 'justify-center',
                )}
                style={{ transform: `translateX(calc(${current} * var(--dir) * -100% / var(--per)))` }}
            >
                {items.map((item, i) => (
                    <div key={i} className="flex w-full flex-none flex-col px-3 sm:w-1/2 lg:w-1/3" aria-hidden={i < current || i >= current + per ? true : undefined}>
                        {/* the bubble and its tail share one drop shadow, so the tail reads as part of the card */}
                        <div className="relative mb-[22px] flex flex-1 flex-col rounded-[22px] rounded-es-none bg-white px-7 pb-6 pt-7 [filter:drop-shadow(0_1px_2px_rgba(15,23,42,.10))_drop-shadow(0_6px_12px_rgba(15,23,42,.08))] before:absolute before:-bottom-[18px] before:start-0 before:h-[18px] before:w-9 before:bg-white before:content-[''] before:[clip-path:polygon(0_0,100%_0,0_100%)] rtl:before:[clip-path:polygon(0_0,100%_0,100%_100%)]">
                            <p className="mb-7 text-[15px] leading-[1.7] text-slate-800">{item.quote}</p>
                            <Stars item={item} className="mt-auto" />
                        </div>
                        <div className="ps-8"><Person item={item} /></div>
                    </div>
                ))}
            </div>
        </Reveal>
    );
}

// Grid: every review at once in balanced columns (3 / 2 / 1)
function TestimonialGrid({ items }: { items: Testimonial[] }) {
    return (
        <div className="gap-5 sm:columns-2 lg:columns-3">
            {items.map((item, i) => (
                <Reveal key={i} delay={(i % 3) * 90} className="mb-5 break-inside-avoid">
                    <article className="relative rounded-[22px] border border-[#e6e8f0] bg-white p-7 shadow-[0_14px_34px_-24px_rgba(15,23,42,.35)]">
                        <Quote className="absolute end-6 top-6 h-8 w-8 fill-[var(--tint)] text-[var(--tint)]" aria-hidden />
                        <Stars item={item} className="mb-4" />
                        <p className="text-[15px] leading-[1.7] text-slate-800">{item.quote}</p>
                        <div className="mt-6 border-t border-[#e6e8f0] pt-5"><Person item={item} /></div>
                    </article>
                </Reveal>
            ))}
        </div>
    );
}

// Marquee: two endless rows drifting in opposite directions; hovering a row stops it
function TestimonialMarquee({ items }: { items: Testimonial[] }) {
    const half = Math.ceil(items.length / 2);
    const rows = items.length > 3 ? [items.slice(0, half), items.slice(half)] : [items];
    return (
        <Reveal className="flex flex-col gap-5 [mask-image:linear-gradient(90deg,transparent,#000_8%,#000_92%,transparent)] [-webkit-mask-image:linear-gradient(90deg,transparent,#000_8%,#000_92%,transparent)]">
            {rows.map((row, r) => (
                <div key={r} className="group overflow-hidden">
                    {/* the row is rendered twice and shifted by half its width, so the loop has no visible seam */}
                    <div className={cn('flex w-max animate-[lp-marquee_50s_linear_infinite] gap-5 pe-5 group-hover:[animation-play-state:paused] rtl:animate-[lp-marquee-rtl_50s_linear_infinite] motion-reduce:animate-none', r === 1 && '[animation-direction:reverse]')}>
                        {[...row, ...row, ...row, ...row].map((item, i) => (
                            <article key={i} aria-hidden={i >= row.length ? true : undefined} className="w-[320px] flex-none rounded-[20px] border border-[#e6e8f0] bg-white p-6 sm:w-[380px]">
                                <Stars item={item} className="mb-3" />
                                <p className="line-clamp-4 text-[15px] leading-[1.65] text-slate-800">{item.quote}</p>
                                <div className="mt-5"><Person item={item} /></div>
                            </article>
                        ))}
                    </div>
                </div>
            ))}
        </Reveal>
    );
}

// Split: the chosen review large on a brand panel, the list of customers beside it to pick from
function TestimonialSplit({ items }: { items: Testimonial[] }) {
    const [paused, setPaused] = useState(false);
    const { ref, active, setActive } = useAutoplay(items.length, paused);
    const item = items[active];
    return (
        <Reveal>
            <div ref={ref} className="grid gap-6 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]" onMouseEnter={() => setPaused(true)} onMouseLeave={() => setPaused(false)}>
                <article key={active} className="relative flex flex-col overflow-hidden rounded-[26px] bg-[linear-gradient(135deg,var(--p),var(--s))] p-8 text-white animate-[lp-fade_.5s_ease_both] motion-reduce:animate-none sm:p-12">
                    <Quote className="pointer-events-none absolute -end-4 -top-4 h-40 w-40 fill-white/10 text-white/10" aria-hidden />
                    <Stars item={item} className="relative" full="fill-white text-white" empty="fill-white/25 text-white/25" />
                    <p className="relative mt-5 text-[clamp(18px,2.2vw,24px)] font-medium leading-[1.6]">“{item.quote}”</p>
                    <div className="relative mt-auto pt-8"><Person item={item} light /></div>
                </article>
                {items.length > 1 && (
                    <div className="-mx-[22px] flex gap-3 overflow-x-auto px-[22px] pb-1 [scrollbar-width:none] lg:mx-0 lg:flex-col lg:overflow-visible lg:px-0 [&::-webkit-scrollbar]:hidden">
                        {items.map((p, i) => (
                            <button
                                key={i}
                                type="button"
                                onClick={() => setActive(i)}
                                aria-current={i === active ? true : undefined}
                                className={cn(
                                    'flex-none cursor-pointer rounded-2xl border p-4 text-start transition-colors duration-200 focus-visible:outline focus-visible:outline-[3px] focus-visible:outline-offset-[3px] focus-visible:outline-[var(--s)] max-lg:w-[260px]',
                                    i === active ? 'border-[color-mix(in_srgb,var(--p)_45%,#e6e8f0)] bg-[var(--tint)]' : 'border-[#e6e8f0] bg-white hover:bg-[color-mix(in_srgb,var(--tint)_50%,#fff)]',
                                )}
                            >
                                <Person item={p} />
                            </button>
                        ))}
                    </div>
                )}
            </div>
        </Reveal>
    );
}

// Customer reviews (sections.testimonials: { variant, title, subtitle, testimonials: [{ name, role, quote, image, rating }] }).
export default function Testimonials({ settings }: { settings?: any }) {
    const data = settings?.config_sections?.sections?.testimonials || {};
    const items: Testimonial[] = (data.testimonials || []).filter((item: Testimonial) => item?.quote);
    if (items.length === 0) return null;
    // Testimonials > Testimonials Variant: testimonials1 Carousel, testimonials2 Grid, testimonials4 Marquee, testimonials5 Split
    const variant: string = ['testimonials2', 'testimonials4', 'testimonials5'].includes(data.variant) ? data.variant : 'testimonials1';

    return (
        <Scope settings={settings}>
            <section id="testimonials" className={cn(SECTION, 'bg-white')}>
                <div className={WRAP}>
                    <SectionHead title={data.title} subtitle={data.subtitle} />
                    {variant === 'testimonials2' ? <TestimonialGrid items={items} />
                        : variant === 'testimonials4' ? <TestimonialMarquee items={items} />
                        : variant === 'testimonials5' ? <TestimonialSplit items={items} />
                        : <TestimonialCarousel items={items} />}
                </div>
            </section>
        </Scope>
    );
}
