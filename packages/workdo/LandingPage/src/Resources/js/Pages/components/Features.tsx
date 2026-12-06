import { useRef, useState } from 'react';
import { Building2, Calculator, Users, CreditCard, UserCheck, FolderOpen, Package, Check, ChevronLeft, ChevronRight } from 'lucide-react';
import { Scope, Reveal, SectionHead, reducedMotion, WRAP, SECTION } from './Header';
import { cn } from '@/lib/utils';

// Keep these icons aligned with the Features List options in settings/Features.tsx.
const ICONS: Record<string, any> = { Building2, Calculator, Users, CreditCard, UserCheck, FolderOpen, Package };

// The admin separates points with <br>: the text before the first <br> is the lead line, every later part a bullet.
// Without a <br> the whole description is the lead line and no bullet list is shown.
function splitDescription(description?: string) {
    const [lead = '', ...rest] = String(description || '').split(/<br\s*\/?>/i).map((part) => part.trim()).filter(Boolean);
    return { lead, bullets: rest.map((point) => point.replace(/\.$/, '')) };
}

function Bullets({ bullets, className }: { bullets: string[]; className?: string }) {
    if (bullets.length === 0) return null;
    return (
        <ul className={cn('flex list-none flex-col gap-2.5', className)}>
            {bullets.map((bullet, i) => (
                <li key={i} className="flex items-start gap-2.5">
                    <span className="mt-px grid h-5 w-5 flex-none place-items-center rounded-full bg-[var(--tint)] text-[var(--s)]" aria-hidden>
                        <Check className="h-3 w-3" strokeWidth={3} />
                    </span>
                    <span className="text-[14.5px] leading-normal text-[#5b6678]">{bullet}</span>
                </li>
            ))}
        </ul>
    );
}

// Grid and Carousel card: icon with the name beside it, the lead line and the bullets under a dashed line
function FeatureCard({ f }: { f: any }) {
    const Icon = ICONS[f.icon] || Building2;
    const { lead, bullets } = splitDescription(f.description);
    return (
        <article className="group flex flex-1 flex-col gap-2.5 rounded-[22px] border border-[#e6e8f0] bg-white dark:bg-card p-[22px] transition-[transform,border-color,box-shadow] duration-200 hover:-translate-y-1 hover:border-[color-mix(in_srgb,var(--p)_45%,#e6e8f0)] hover:shadow-[0_26px_48px_-28px_color-mix(in_srgb,var(--a)_45%,transparent)] motion-reduce:transition-none motion-reduce:hover:translate-y-0 sm:p-7">
            <div className="mb-2.5 flex items-center gap-4">
                <div className="grid h-14 w-14 flex-none place-items-center rounded-2xl bg-[var(--tint)] text-[var(--s)] transition-colors duration-200 group-hover:bg-[color-mix(in_srgb,var(--p)_22%,#fff)] motion-reduce:transition-none">
                    <Icon className="h-[26px] w-[26px]" strokeWidth={1.8} />
                </div>
                <h3 className="min-w-0 text-xl font-extrabold tracking-tight text-slate-900">{f.title}</h3>
            </div>
            {lead && <p className="text-base font-medium leading-relaxed text-slate-900">{lead}</p>}
            <Bullets bullets={bullets} className="mt-1.5 border-t border-dashed border-[#e6e8f0] pt-4" />
        </article>
    );
}

// List: no card, the icon at the start and the text beside it, rows split by a line
function FeatureRow({ f }: { f: any }) {
    const Icon = ICONS[f.icon] || Building2;
    const { lead, bullets } = splitDescription(f.description);
    return (
        <article className="flex flex-1 gap-5 border-b border-[#e6e8f0] py-7">
            <div className="grid h-12 w-12 flex-none place-items-center rounded-xl bg-[var(--tint)] text-[var(--s)]">
                <Icon className="h-6 w-6" strokeWidth={1.8} />
            </div>
            <div className="min-w-0">
                <h3 className="text-lg font-extrabold tracking-tight text-slate-900 dark:text-slate-100">{f.title}</h3>
                {lead && <p className="mt-1.5 text-[15px] leading-relaxed text-[#5b6678]">{lead}</p>}
                <Bullets bullets={bullets} className="mt-3.5" />
            </div>
        </article>
    );
}

// Cards: brand accent along the top, a gradient icon badge above the name
function FeatureTile({ f }: { f: any }) {
    const Icon = ICONS[f.icon] || Building2;
    const { lead, bullets } = splitDescription(f.description);
    return (
        <article className="relative flex flex-1 flex-col overflow-hidden rounded-[22px] bg-[color-mix(in_srgb,var(--tint)_55%,#fff)] p-7 transition-[transform,box-shadow] duration-200 before:absolute before:inset-x-0 before:top-0 before:h-1 before:bg-[linear-gradient(90deg,var(--p),var(--a))] before:content-[''] hover:-translate-y-1 hover:shadow-[0_26px_48px_-28px_color-mix(in_srgb,var(--a)_45%,transparent)] motion-reduce:transition-none motion-reduce:hover:translate-y-0">
            <div className="mb-5 grid h-14 w-14 place-items-center rounded-full bg-[linear-gradient(135deg,var(--p),var(--s))] text-white shadow-[0_10px_22px_-8px_color-mix(in_srgb,var(--p)_70%,transparent)]">
                <Icon className="h-[26px] w-[26px]" strokeWidth={1.8} />
            </div>
            <h3 className="text-xl font-extrabold tracking-tight text-slate-900 dark:text-slate-100">{f.title}</h3>
            {lead && <p className="mt-2 text-[15px] leading-relaxed text-[#5b6678]">{lead}</p>}
            <Bullets bullets={bullets} className="mt-4" />
        </article>
    );
}

// Split: the names as tabs on one side, the chosen feature in a large panel on the other
function FeatureTabs({ features }: { features: any[] }) {
    const [active, setActive] = useState(0);
    const f = features[Math.min(active, features.length - 1)];
    const Icon = ICONS[f.icon] || Building2;
    const { lead, bullets } = splitDescription(f.description);
    return (
        <Reveal className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)] lg:gap-10">
            {/* a scrolling row of pills on phones, a column of tabs from 1024px */}
            <div role="tablist" className="-mx-[22px] flex gap-2 overflow-x-auto px-[22px] pb-1 [scrollbar-width:none] lg:mx-0 lg:flex-col lg:overflow-visible lg:px-0 [&::-webkit-scrollbar]:hidden">
                {features.map((item, i) => {
                    const TabIcon = ICONS[item.icon] || Building2;
                    const on = i === active;
                    return (
                        <button
                            key={i}
                            type="button"
                            role="tab"
                            aria-selected={on}
                            onClick={() => setActive(i)}
                            className={cn(
                                'flex flex-none cursor-pointer items-center gap-3 rounded-2xl border px-4 py-3 text-start text-[15px] font-semibold transition-colors duration-200 focus-visible:outline focus-visible:outline-[3px] focus-visible:outline-offset-[3px] focus-visible:outline-[var(--s)] lg:px-5 lg:py-4',
                                on ? 'border-[color-mix(in_srgb,var(--p)_45%,#e6e8f0)] bg-[var(--tint)] text-slate-900 dark:text-slate-100' : 'border-[#e6e8f0] bg-white dark:bg-card text-[#5b6678] hover:text-slate-900',
                            )}
                        >
                            <span className={cn('grid h-9 w-9 flex-none place-items-center rounded-xl', on ? 'bg-[var(--p)] text-white' : 'bg-[var(--tint)] text-[var(--s)]')}>
                                <TabIcon className="h-[18px] w-[18px]" strokeWidth={1.9} />
                            </span>
                            <span className="whitespace-nowrap lg:whitespace-normal">{item.title}</span>
                        </button>
                    );
                })}
            </div>
            <article key={active} role="tabpanel" className="relative overflow-hidden rounded-[26px] border border-[#e6e8f0] bg-white p-7 animate-[lp-fade_.4s_ease_both] motion-reduce:animate-none sm:p-10">
                <div className="pointer-events-none absolute -end-16 -top-16 h-56 w-56 rounded-full bg-[radial-gradient(closest-side,var(--tint),transparent)]" aria-hidden />
                <div className="relative mb-6 grid h-16 w-16 place-items-center rounded-2xl bg-[linear-gradient(135deg,var(--p),var(--s))] text-white">
                    <Icon className="h-8 w-8" strokeWidth={1.8} />
                </div>
                <h3 className="relative text-2xl font-extrabold tracking-tight text-slate-900 md:text-[28px]">{f.title}</h3>
                {lead && <p className="relative mt-3 text-base leading-relaxed text-[#5b6678]">{lead}</p>}
                <Bullets bullets={bullets} className="relative mt-6 border-t border-dashed border-[#e6e8f0] pt-6 sm:grid sm:grid-cols-2 sm:gap-x-6" />
            </article>
        </Reveal>
    );
}

// Carousel: a swipeable row of cards with previous / next buttons
function FeatureCarousel({ features }: { features: any[] }) {
    const track = useRef<HTMLDivElement>(null);
    const move = (step: 1 | -1) => {
        const el = track.current;
        if (!el) return;
        const card = el.firstElementChild as HTMLElement | null;
        // in RTL the row runs the other way, so "next" scrolls towards negative scrollLeft
        const dir = getComputedStyle(el).direction === 'rtl' ? -1 : 1;
        el.scrollBy({ left: step * dir * (card ? card.offsetWidth : el.clientWidth), behavior: reducedMotion() ? 'auto' : 'smooth' });
    };
    const arrow = 'grid h-11 w-11 cursor-pointer place-items-center rounded-full border border-[#e6e8f0] bg-white text-slate-900 transition-colors duration-200 hover:border-[var(--p)] hover:bg-[var(--p)] hover:text-white focus-visible:outline focus-visible:outline-[3px] focus-visible:outline-offset-[3px] focus-visible:outline-[var(--s)]';
    return (
        <Reveal>
            <div ref={track} className="-mx-3 flex snap-x snap-mandatory overflow-x-auto pb-4 pt-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                {features.map((f, i) => (
                    <div key={i} className="flex w-[86%] flex-none snap-start px-3 sm:w-1/2 lg:w-1/3">
                        <FeatureCard f={f} />
                    </div>
                ))}
            </div>
            {features.length > 1 && (
                <div className="mt-6 flex justify-center gap-3">
                    <button type="button" className={arrow} onClick={() => move(-1)} aria-label="Previous"><ChevronLeft className="h-5 w-5 rtl:rotate-180" /></button>
                    <button type="button" className={arrow} onClick={() => move(1)} aria-label="Next"><ChevronRight className="h-5 w-5 rtl:rotate-180" /></button>
                </div>
            )}
        </Reveal>
    );
}

export default function Features({ settings }: { settings?: any }) {
    const data = settings?.config_sections?.sections?.features || {};
    const features: any[] = data.features || [];
    if (features.length === 0) return null;
    // Features > Features Variant: features1 Grid, features2 List, features3 Cards, features4 Split, features5 Carousel
    const variant: string = ['features2', 'features3', 'features4', 'features5'].includes(data.variant) ? data.variant : 'features1';
    return (
        <Scope settings={settings}>
            <section id="features" className={SECTION}>
                <div className={WRAP}>
                    <SectionHead title={data.title} subtitle={data.subtitle} />
                    {variant === 'features4' ? (
                        <FeatureTabs features={features} />
                    ) : variant === 'features5' ? (
                        <FeatureCarousel features={features} />
                    ) : variant === 'features2' ? (
                        // List: 2 columns of rows from 768px
                        <div className="grid gap-x-12 md:grid-cols-2">
                            {features.map((f, i) => (
                                <Reveal key={i} delay={(i % 2) * 90} className="flex">
                                    <FeatureRow f={f} />
                                </Reveal>
                            ))}
                        </div>
                    ) : (
                        // Grid and Cards: 1 column on phones, 2 under 960px, 3 above; the Reveal wrappers stretch so cards in a row match in height
                        <div className="grid gap-5 min-[640px]:grid-cols-2 min-[960px]:grid-cols-3">
                            {features.map((f, i) => (
                                <Reveal key={i} delay={(i % 3) * 90} className="flex">
                                    {variant === 'features3' ? <FeatureTile f={f} /> : <FeatureCard f={f} />}
                                </Reveal>
                            ))}
                        </div>
                    )}
                </div>
            </section>
        </Scope>
    );
}
