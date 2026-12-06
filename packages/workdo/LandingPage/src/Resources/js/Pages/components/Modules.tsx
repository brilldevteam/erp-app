import { useEffect, useRef, useState } from 'react';
import { ChevronDown, ChevronLeft, ChevronRight } from 'lucide-react';
import { Scope, Reveal, SectionHead, imgSrc, reducedMotion, WRAP, SECTION } from './Header';
import { cn } from '@/lib/utils';

const UP = 'animate-[lp-up_.5s_both] motion-reduce:animate-none';
const ARROW = 'grid h-11 w-11 cursor-pointer place-items-center rounded-full border border-[#e5e9f0] bg-white text-slate-900 transition-colors duration-200 hover:border-[var(--p)] hover:bg-[var(--p)] hover:text-white focus-visible:outline focus-visible:outline-[3px] focus-visible:outline-offset-[3px] focus-visible:outline-[var(--s)]';
// the soft frame every module screenshot sits in
const FRAME = 'relative isolate rounded-2xl border border-[#e5e9f0] bg-[#f5f8f7] p-[18px] before:absolute before:inset-0 before:-z-10 before:rounded-2xl before:bg-[radial-gradient(circle_at_80%_0,color-mix(in_srgb,var(--p)_22%,transparent),transparent_60%)] before:content-[""]';
const CHIP = 'inline-block rounded-full bg-[var(--tint)] px-3 py-1 text-xs font-semibold text-[var(--s)]';

// true while the element is at least 20% on screen, so auto-rotation does not skip a module before anyone sees it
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

// title, description and screenshot side by side (Tabs and Slider)
function ModulePanel({ m, className }: { m: any; className?: string }) {
    const image = imgSrc(m.image);
    return (
        <div className={cn('relative grid items-center gap-10 rounded-[22px] border border-[#e5e9f0] bg-white dark:bg-card p-6 shadow-[0_24px_60px_rgba(15,23,42,.07)] md:p-10', image ? 'md:grid-cols-2' : 'grid-cols-1', className)}>
            <div className={UP}>
                <h3 className="text-[28px] font-medium leading-[1.12] tracking-[-0.025em]">{m.title}</h3>
                <p className="mt-3.5 text-[17px] text-[#5b6678]">{m.description}</p>
            </div>
            {image && (
                <div className={cn(UP, FRAME, 'min-h-[240px] [animation-delay:.08s]')}>
                    <img src={image} alt={m.title || ''} width={560} height={360} className="h-auto w-full rounded-[10px]" />
                </div>
            )}
        </div>
    );
}

// Tabs: a row of pills over one panel; rotates every 5s until the visitor picks a tab
function ModuleTabs({ modules }: { modules: any[] }) {
    const [active, setActive] = useState(0);
    const [auto, setAuto] = useState(!reducedMotion());
    const { ref, inView } = useInView<HTMLDivElement>();

    useEffect(() => {
        if (!auto || !inView || modules.length < 2) return;
        const id = setTimeout(() => setActive((a) => (a + 1) % modules.length), 5000);
        return () => clearTimeout(id);
    }, [auto, inView, active, modules.length]);

    const rotating = auto && inView && modules.length > 1;
    return (
        <div ref={ref}>
            <div className="mb-[30px] flex flex-wrap justify-center gap-2" role="tablist">
                {modules.map((mod, i) => (
                    <button
                        key={i}
                        role="tab"
                        aria-selected={i === active}
                        onClick={() => { setAuto(false); setActive(i); }}
                        className={cn(
                            'relative cursor-pointer rounded-full border px-5 py-2.5 font-semibold transition-[background-color,color,transform] duration-200 hover:-translate-y-0.5',
                            i === active ? 'border-[var(--p)] bg-[var(--p)] text-white' : 'border-[#e5e9f0] bg-white text-[#5b6678]',
                            i === active && rotating && 'after:absolute after:bottom-[5px] after:left-[18px] after:right-[18px] after:h-[3px] after:origin-left after:animate-[lp-tp_5s_linear_forwards] after:rounded-[3px] after:bg-white/75 after:content-[""] rtl:after:origin-right',
                        )}
                    >
                        {mod.label || mod.title}
                    </button>
                ))}
            </div>
            {/* No scroll-reveal here: the panel is re-created on every tab change and is always visible; its children fade in with a CSS animation */}
            <ModulePanel key={active} m={modules[active] || modules[0]} />
        </div>
    );
}

// Cards: every module as a card with its screenshot on top
function ModuleCards({ modules }: { modules: any[] }) {
    return (
        <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            {modules.map((m, i) => {
                const image = imgSrc(m.image);
                return (
                    <Reveal key={i} delay={(i % 3) * 90} className="flex">
                        <article className="flex flex-1 flex-col overflow-hidden rounded-[22px] border border-[#e5e9f0] bg-white dark:bg-card transition-[transform,box-shadow] duration-200 hover:-translate-y-1 hover:shadow-[0_24px_60px_rgba(15,23,42,.09)] motion-reduce:transition-none motion-reduce:hover:translate-y-0">
                            {image && (
                                <div className={cn(FRAME, 'm-3 mb-0 p-3')}>
                                    <img src={image} alt={m.title || ''} width={560} height={360} loading="lazy" className="aspect-[16/10] h-auto w-full rounded-[10px] object-cover object-top" />
                                </div>
                            )}
                            <div className="flex flex-1 flex-col p-6">
                                {m.label && <span className={cn(CHIP, 'self-start')}>{m.label}</span>}
                                <h3 className="mt-3 text-xl font-extrabold tracking-tight text-slate-900 dark:text-slate-100">{m.title}</h3>
                                <p className="mt-2 line-clamp-4 text-[15px] leading-relaxed text-[#5b6678]">{m.description}</p>
                            </div>
                        </article>
                    </Reveal>
                );
            })}
        </div>
    );
}

// Accordion: the modules as an open/close list; the open one's screenshot sits beside it (inside it on phones)
function ModuleAccordion({ modules }: { modules: any[] }) {
    const [open, setOpen] = useState(0);
    const current = modules[open] ? imgSrc(modules[open].image) : '';
    return (
        <Reveal className="grid items-start gap-10 lg:grid-cols-2">
            <div className="flex flex-col gap-3">
                {modules.map((m, i) => {
                    const isOpen = i === open;
                    const image = imgSrc(m.image);
                    return (
                        <div key={i} className={cn('rounded-[18px] border bg-white dark:bg-card transition-[border-color,box-shadow] duration-200', isOpen ? 'border-[color-mix(in_srgb,var(--p)_45%,#e5e9f0)] shadow-[0_18px_40px_-24px_color-mix(in_srgb,var(--a)_45%,transparent)]' : 'border-[#e5e9f0]')}>
                            <button
                                type="button"
                                aria-expanded={isOpen}
                                onClick={() => setOpen(isOpen ? -1 : i)}
                                className="flex w-full cursor-pointer items-center gap-4 rounded-[18px] px-5 py-4 text-start focus-visible:outline focus-visible:outline-[3px] focus-visible:outline-offset-[3px] focus-visible:outline-[var(--s)]"
                            >
                                <span className={cn('grid h-9 w-9 flex-none place-items-center rounded-xl text-sm font-bold', isOpen ? 'bg-[var(--p)] text-white' : 'bg-[var(--tint)] text-[var(--s)]')}>{String(i + 1).padStart(2, '0')}</span>
                                <span className="min-w-0 flex-1">
                                    {m.label && <span className="block text-xs font-semibold uppercase tracking-[0.08em] text-[var(--s)]">{m.label}</span>}
                                    <span className="block text-[17px] font-bold text-slate-900 dark:text-slate-100">{m.title}</span>
                                </span>
                                <ChevronDown className={cn('h-5 w-5 flex-none text-[#5b6678] transition-transform duration-200', isOpen && 'rotate-180')} aria-hidden />
                            </button>
                            {isOpen && (
                                <div className={cn(UP, 'px-5 pb-5 ps-[74px]')}>
                                    <p className="text-[15px] leading-relaxed text-[#5b6678]">{m.description}</p>
                                    {image && (
                                        <div className={cn(FRAME, 'mt-4 p-3 lg:hidden')}>
                                            <img src={image} alt={m.title || ''} width={560} height={360} className="h-auto w-full rounded-[10px]" />
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                    );
                })}
            </div>
            {current && (
                <div key={open} className={cn(UP, FRAME, 'sticky top-24 hidden lg:block')}>
                    <img src={current} alt={modules[open].title || ''} width={560} height={360} className="h-auto w-full rounded-[10px]" />
                </div>
            )}
        </Reveal>
    );
}

// Slider: one module per slide with arrows and dots; moves on every 5s while on screen and not hovered
function ModuleSlider({ modules }: { modules: any[] }) {
    const [active, setActive] = useState(0);
    const [paused, setPaused] = useState(false);
    const { ref, inView } = useInView<HTMLDivElement>();
    const count = modules.length;
    const go = (i: number) => setActive((i + count) % count);

    useEffect(() => {
        if (paused || !inView || count < 2 || reducedMotion()) return;
        const id = setTimeout(() => setActive((a) => (a + 1) % count), 5000);
        return () => clearTimeout(id);
    }, [paused, inView, active, count]);

    return (
        <div ref={ref} onMouseEnter={() => setPaused(true)} onMouseLeave={() => setPaused(false)}>
            {/* padding (offset by the negative margin) leaves room for the panel shadow inside the clipped area */}
            <div className="-mx-4 overflow-hidden px-4 pb-10">
                <div
                    className="flex transition-transform duration-700 ease-[cubic-bezier(.2,.8,.2,1)] [--dir:1] motion-reduce:transition-none rtl:[--dir:-1]"
                    style={{ transform: `translateX(calc(${active} * var(--dir) * -100%))` }}
                >
                    {modules.map((m, i) => (
                        <div key={i} className="w-full flex-none px-1" aria-hidden={i !== active ? true : undefined}>
                            <ModulePanel m={m} />
                        </div>
                    ))}
                </div>
            </div>
            {count > 1 && (
                <div className="flex items-center justify-center gap-5">
                    <button type="button" className={ARROW} onClick={() => go(active - 1)} aria-label="Previous"><ChevronLeft className="h-5 w-5 rtl:rotate-180" /></button>
                    <div className="flex gap-2">
                        {modules.map((m, i) => (
                            <button
                                key={i}
                                type="button"
                                onClick={() => go(i)}
                                aria-label={m.label || m.title || String(i + 1)}
                                aria-current={i === active ? true : undefined}
                                className={cn('h-2.5 cursor-pointer rounded-full transition-[width,background-color] duration-300', i === active ? 'w-7 bg-[var(--p)]' : 'w-2.5 bg-[#d8dde6] hover:bg-[#b9c1ce]')}
                            />
                        ))}
                    </div>
                    <button type="button" className={ARROW} onClick={() => go(active + 1)} aria-label="Next"><ChevronRight className="h-5 w-5 rtl:rotate-180" /></button>
                </div>
            )}
        </div>
    );
}

// Grid: a bento layout; the first module takes a wide tile, the others smaller tiles, screenshots cropped at the bottom
function ModuleGrid({ modules }: { modules: any[] }) {
    return (
        <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            {modules.map((m, i) => {
                const image = imgSrc(m.image);
                const wide = i === 0 && modules.length > 2;
                return (
                    <Reveal key={i} delay={(i % 3) * 90} className={cn('flex', wide && 'md:col-span-2')}>
                        <article className={cn('group flex flex-1 flex-col overflow-hidden rounded-[22px] bg-[color-mix(in_srgb,var(--tint)_55%,#fff)] transition-shadow duration-200 hover:shadow-[0_24px_60px_rgba(15,23,42,.09)]', wide && 'lg:flex-row')}>
                            <div className={cn('p-7', wide && 'lg:w-[42%] lg:flex-none lg:self-center')}>
                                {m.label && <span className={cn(CHIP, 'bg-white')}>{m.label}</span>}
                                <h3 className={cn('mt-3 font-extrabold tracking-tight text-slate-900', wide ? 'text-2xl' : 'text-xl')}>{m.title}</h3>
                                <p className={cn('mt-2 text-[15px] leading-relaxed text-[#5b6678]', !wide && 'line-clamp-3')}>{m.description}</p>
                            </div>
                            {image && (
                                <div className={cn('mt-auto ps-7', wide && 'lg:mt-0 lg:flex-1 lg:pt-7')}>
                                    <div className="h-48 overflow-hidden rounded-ss-2xl border-s border-t border-[#e5e9f0] bg-white md:h-56">
                                        <img src={image} alt={m.title || ''} width={560} height={360} loading="lazy" className="h-full w-full object-cover object-left-top transition-transform duration-500 group-hover:scale-[1.03] motion-reduce:transition-none rtl:object-right-top" />
                                    </div>
                                </div>
                            )}
                        </article>
                    </Reveal>
                );
            })}
        </div>
    );
}

export default function Modules({ settings }: { settings?: any }) {
    const data = settings?.config_sections?.sections?.modules || {};
    const modules: any[] = data.modules || [];
    if (modules.length === 0) return null;
    // Modules > Modules Variant: modules1 Tabs, modules2 Cards, modules3 Accordion, modules4 Slider, modules5 Grid
    const variant: string = ['modules2', 'modules3', 'modules4', 'modules5'].includes(data.variant) ? data.variant : 'modules1';

    return (
        <Scope settings={settings}>
            <section id="modules" className={cn(SECTION, 'bg-white')}>
                <div className={WRAP}>
                    <SectionHead title={data.title} subtitle={data.subtitle} />
                    {variant === 'modules2' ? <ModuleCards modules={modules} />
                        : variant === 'modules3' ? <ModuleAccordion modules={modules} />
                        : variant === 'modules4' ? <ModuleSlider modules={modules} />
                        : variant === 'modules5' ? <ModuleGrid modules={modules} />
                        : <ModuleTabs modules={modules} />}
                </div>
            </section>
        </Scope>
    );
}
