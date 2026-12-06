import { useState } from 'react';
import { Check, CheckCircle, ChevronDown } from 'lucide-react';
import { Scope, Reveal, SectionHead, WRAP, SECTION } from './Header';
import { cn } from '@/lib/utils';

const num = (i: number) => String(i + 1).padStart(2, '0');
const FOCUS = 'focus-visible:outline focus-visible:outline-[3px] focus-visible:outline-offset-[3px] focus-visible:outline-[var(--s)]';

// Accordion: one open benefit at a time, with a brand stripe along its edge
function BenefitAccordion({ benefits }: { benefits: any[] }) {
    const [open, setOpen] = useState(0);
    return (
        <div className="mx-auto grid max-w-[760px] gap-3">
            {benefits.map((b, i) => {
                const isOpen = open === i;
                return (
                    <Reveal
                        key={i}
                        delay={(i % 4) * 90}
                        className={cn(
                            'relative overflow-hidden rounded-[14px] border bg-white before:absolute before:inset-y-0 before:start-0 before:w-1 before:origin-top before:bg-[linear-gradient(var(--p),var(--a))] before:transition-transform before:[transition-duration:350ms] before:content-[""]',
                            isOpen
                                ? 'border-[color-mix(in_srgb,var(--p)_50%,#fff)] shadow-[0_10px_28px_color-mix(in_srgb,var(--p)_10%,transparent)] before:scale-y-100'
                                : 'border-[#e5e9f0] before:scale-y-0 hover:border-[color-mix(in_srgb,var(--p)_40%,#fff)] hover:translate-x-1 rtl:hover:-translate-x-1',
                        )}
                    >
                        <button className="flex w-full cursor-pointer items-center gap-3.5 px-5 py-[18px] text-start text-[17px] font-bold text-slate-900" aria-expanded={isOpen} onClick={() => setOpen(isOpen ? -1 : i)}>
                            <CheckCircle className={cn('h-6 w-6 flex-none text-[var(--p)]', isOpen && 'animate-[lp-spin_.6s_cubic-bezier(.2,.8,.2,1)]')} strokeWidth={1.8} />
                            {b.title}
                            <ChevronDown className={cn('ms-auto h-6 w-6 text-[#5b6678] transition-transform duration-300', isOpen && 'rotate-180')} strokeWidth={1.8} />
                        </button>
                        <div className={cn('grid transition-[grid-template-rows] [transition-duration:350ms] ease-in-out', isOpen ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]')}>
                            <div className="overflow-hidden"><p className="pb-5 pe-5 ps-[58px] text-[#5b6678]">{b.description}</p></div>
                        </div>
                    </Reveal>
                );
            })}
        </div>
    );
}

// Cards: 3 / 2 / 1 columns, each with a number badge and a large faded number in the corner
function BenefitCards({ benefits }: { benefits: any[] }) {
    return (
        <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            {benefits.map((b, i) => (
                <Reveal key={i} delay={(i % 3) * 90} className="flex">
                    <article className="group relative flex flex-1 flex-col overflow-hidden rounded-[22px] border border-[#e6e8f0] bg-white p-7 transition-[transform,border-color,box-shadow] duration-200 hover:-translate-y-1 hover:border-[color-mix(in_srgb,var(--p)_45%,#e6e8f0)] hover:shadow-[0_26px_48px_-28px_color-mix(in_srgb,var(--a)_45%,transparent)] motion-reduce:transition-none motion-reduce:hover:translate-y-0">
                        <span className="pointer-events-none absolute -end-1 -top-3 text-[88px] font-extrabold leading-none text-[var(--tint)]" aria-hidden>{num(i)}</span>
                        <span className="relative mb-5 grid h-12 w-12 place-items-center rounded-2xl bg-[linear-gradient(135deg,var(--p),var(--s))] text-white shadow-[0_10px_22px_-8px_color-mix(in_srgb,var(--p)_70%,transparent)]">
                            <Check className="h-6 w-6" strokeWidth={2.6} />
                        </span>
                        <h3 className="relative text-xl font-extrabold tracking-tight text-slate-900">{b.title}</h3>
                        <p className="relative mt-2 text-[15px] leading-relaxed text-[#5b6678]">{b.description}</p>
                    </article>
                </Reveal>
            ))}
        </div>
    );
}

// List: a two-column checklist without cards
function BenefitList({ benefits }: { benefits: any[] }) {
    return (
        <div className="mx-auto grid max-w-[980px] gap-x-12 gap-y-8 md:grid-cols-2">
            {benefits.map((b, i) => (
                <Reveal key={i} delay={(i % 2) * 90} className="flex gap-4">
                    <span className="mt-0.5 grid h-8 w-8 flex-none place-items-center rounded-full bg-[var(--tint)] text-[var(--s)]">
                        <Check className="h-[18px] w-[18px]" strokeWidth={3} />
                    </span>
                    <div className="min-w-0">
                        <h3 className="text-lg font-bold text-slate-900">{b.title}</h3>
                        <p className="mt-1.5 text-[15px] leading-relaxed text-[#5b6678]">{b.description}</p>
                    </div>
                </Reveal>
            ))}
        </div>
    );
}

// Timeline: numbered steps along a line; on wide screens they alternate either side of a centre line
function BenefitTimeline({ benefits }: { benefits: any[] }) {
    return (
        <div className="relative mx-auto max-w-[920px] before:absolute before:inset-y-2 before:start-[22px] before:w-0.5 before:bg-[linear-gradient(var(--p),var(--a))] before:opacity-30 before:content-[''] md:before:start-1/2 md:before:-translate-x-1/2 rtl:md:before:translate-x-1/2">
            {benefits.map((b, i) => {
                const end = i % 2 === 1;
                return (
                    <Reveal key={i} delay={90} className="relative grid grid-cols-[44px_minmax(0,1fr)] gap-5 pb-8 last:pb-0 md:grid-cols-[minmax(0,1fr)_44px_minmax(0,1fr)] md:gap-8">
                        <span className={cn('relative z-10 grid h-11 w-11 place-items-center rounded-full bg-[var(--p)] text-sm font-bold text-white shadow-[0_0_0_6px_#fff,0_8px_20px_-6px_color-mix(in_srgb,var(--p)_70%,transparent)]', 'md:col-start-2 md:row-start-1')}>{num(i)}</span>
                        <article className={cn('rounded-[18px] border border-[#e6e8f0] bg-white p-6 shadow-[0_14px_34px_-24px_rgba(15,23,42,.35)]', 'md:row-start-1', end ? 'md:col-start-3' : 'md:col-start-1 md:text-end')}>
                            <h3 className="text-lg font-extrabold tracking-tight text-slate-900">{b.title}</h3>
                            <p className="mt-1.5 text-[15px] leading-relaxed text-[#5b6678]">{b.description}</p>
                        </article>
                    </Reveal>
                );
            })}
        </div>
    );
}

// Tabs: the titles as tabs on one side, the chosen benefit in a panel on the other (a scrolling row of pills on phones)
function BenefitTabs({ benefits }: { benefits: any[] }) {
    const [active, setActive] = useState(0);
    const b = benefits[Math.min(active, benefits.length - 1)];
    return (
        <Reveal className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)] lg:gap-10">
            <div role="tablist" className="-mx-[22px] flex gap-2 overflow-x-auto px-[22px] pb-1 [scrollbar-width:none] lg:mx-0 lg:flex-col lg:overflow-visible lg:px-0 [&::-webkit-scrollbar]:hidden">
                {benefits.map((item, i) => {
                    const on = i === active;
                    return (
                        <button
                            key={i}
                            type="button"
                            role="tab"
                            aria-selected={on}
                            onClick={() => setActive(i)}
                            className={cn(
                                'flex flex-none cursor-pointer items-center gap-3 rounded-2xl border px-4 py-3 text-start text-[15px] font-semibold transition-colors duration-200 lg:px-5 lg:py-4',
                                FOCUS,
                                on ? 'border-[color-mix(in_srgb,var(--p)_45%,#e6e8f0)] bg-[var(--tint)] text-slate-900' : 'border-[#e6e8f0] bg-white text-[#5b6678] hover:text-slate-900',
                            )}
                        >
                            <span className={cn('grid h-8 w-8 flex-none place-items-center rounded-lg text-xs font-bold', on ? 'bg-[var(--p)] text-white' : 'bg-[var(--tint)] text-[var(--s)]')}>{num(i)}</span>
                            <span className="whitespace-nowrap lg:whitespace-normal">{item.title}</span>
                        </button>
                    );
                })}
            </div>
            <article key={active} role="tabpanel" className="relative flex flex-col justify-center overflow-hidden rounded-[26px] bg-[linear-gradient(135deg,var(--p),var(--s))] p-8 text-white animate-[lp-fade_.4s_ease_both] motion-reduce:animate-none sm:p-12">
                <span className="pointer-events-none absolute -bottom-6 -end-2 text-[160px] font-extrabold leading-none text-white/10" aria-hidden>{num(active)}</span>
                <span className="relative mb-6 grid h-14 w-14 place-items-center rounded-2xl bg-white/20">
                    <CheckCircle className="h-7 w-7" strokeWidth={1.9} />
                </span>
                <h3 className="relative text-2xl font-extrabold tracking-tight md:text-[30px]">{b.title}</h3>
                <p className="relative mt-3 max-w-[520px] text-base leading-relaxed text-white/85 md:text-[17px]">{b.description}</p>
            </article>
        </Reveal>
    );
}

export default function Benefits({ settings }: { settings?: any }) {
    const data = settings?.config_sections?.sections?.benefits || {};
    const benefits: any[] = data.benefits || [];
    if (benefits.length === 0) return null;
    // Benefits > Benefits Variant: benefits1 Accordion, benefits2 Cards, benefits3 List, benefits4 Timeline, benefits5 Tabs
    const variant: string = ['benefits2', 'benefits3', 'benefits4', 'benefits5'].includes(data.variant) ? data.variant : 'benefits1';
    return (
        <Scope settings={settings}>
            <section id="benefits" className={SECTION}>
                <div className={WRAP}>
                    <SectionHead title={data.title} subtitle={data.subtitle} />
                    {variant === 'benefits2' ? <BenefitCards benefits={benefits} />
                        : variant === 'benefits3' ? <BenefitList benefits={benefits} />
                        : variant === 'benefits4' ? <BenefitTimeline benefits={benefits} />
                        : variant === 'benefits5' ? <BenefitTabs benefits={benefits} />
                        : <BenefitAccordion benefits={benefits} />}
                </div>
            </section>
        </Scope>
    );
}
