import { ArrowRight } from 'lucide-react';
import { Scope, Reveal, BTN, BTN_P, WRAP, H2, imgSrc } from './Header';
import { cn } from '@/lib/utils';

const CIRCLE = 'before:absolute before:-top-20 before:h-[260px] before:w-[260px] before:animate-[lp-fl_9s_ease-in-out_infinite] before:rounded-full before:bg-white/[.12] before:content-[""] before:[inset-inline-start:-60px] after:absolute after:-bottom-[70px] after:h-[200px] after:w-[200px] after:animate-[lp-fl_9s_ease-in-out_infinite] after:rounded-full after:bg-white/[.12] after:content-[""] after:[animation-delay:-4s] after:[inset-inline-end:-40px]';
// white main button for the coloured backgrounds, with the light sweep across it
const PRIMARY_ON_COLOR = 'relative overflow-hidden border-white text-[var(--a)] shadow-[0_8px_20px_rgba(15,23,42,.18)] transition-[transform,box-shadow] hover:shadow-[0_12px_28px_rgba(15,23,42,.25)] after:pointer-events-none after:absolute after:inset-0 after:-translate-x-[120%] after:animate-[lp-sh_3.5s_infinite] after:bg-[linear-gradient(105deg,transparent_30%,color-mix(in_srgb,var(--p)_22%,transparent)_50%,transparent_70%)] after:content-[""] rtl:after:[animation-direction:reverse]';
const SECONDARY_ON_COLOR = 'border-white/55 bg-transparent text-white';

export default function CTA({ settings }: { settings?: any }) {
    const data = settings?.config_sections?.sections?.cta || {};
    if (!data.title && !data.subtitle) return null;
    // CTA > CTA Variant: cta1 Banner, cta6 Centered, cta2 Split, cta3 Card, cta4 Gradient, cta5 Minimal
    const variant: string = ['cta2', 'cta3', 'cta4', 'cta5', 'cta6'].includes(data.variant) ? data.variant : 'cta1';
    const onColor = variant === 'cta1' || variant === 'cta4' || variant === 'cta6';
    const image = variant === 'cta2' ? imgSrc(data.image) : '';

    const buttons = (cls?: string) => (data.primary_button || data.secondary_button) && (
        <div className={cn('relative z-10 flex flex-wrap gap-3', cls)}>
            {data.primary_button && <a className={cn(BTN, onColor ? PRIMARY_ON_COLOR : BTN_P)} href={data.primary_button_link || '#'}>{data.primary_button}</a>}
            {data.secondary_button && (variant === 'cta5'
                // Minimal: the second action is a plain text link
                ? <a className="group inline-flex items-center gap-2 px-2 py-[13px] font-semibold text-[var(--p)]" href={data.secondary_button_link || '#'}>{data.secondary_button}<ArrowRight className="h-4 w-4 transition-transform duration-200 group-hover:translate-x-1 rtl:rotate-180 rtl:group-hover:-translate-x-1" /></a>
                : <a className={cn(BTN, onColor && SECONDARY_ON_COLOR)} href={data.secondary_button_link || '#'}>{data.secondary_button}</a>)}
        </div>
    );
    const title = data.title && <h2 className={H2}>{data.title}</h2>;
    const subtitle = (cls: string) => data.subtitle && <p className={cn('mt-3 text-lg', cls)}>{data.subtitle}</p>;

    let body: React.ReactNode;
    if (variant === 'cta6') {
        // Centered: the brand band with everything in the middle
        body = (
            <Reveal className={cn('relative overflow-hidden rounded-[28px] bg-[var(--p)] px-6 py-12 text-center text-white md:px-12 md:py-16', CIRCLE)}>
                <div className="relative z-10 mx-auto max-w-[680px]">
                    {title}
                    {subtitle('mx-auto max-w-[52ch] text-white/90')}
                </div>
                {buttons('mt-8 justify-center')}
            </Reveal>
        );
    } else if (variant === 'cta2') {
        // Split: text and buttons beside the CTA image on a tinted panel
        body = (
            <Reveal className={cn('grid items-center gap-10 overflow-hidden rounded-[28px] bg-[var(--tint)] px-6 py-10 md:px-12 md:py-12', image && 'lg:grid-cols-2')}>
                <div className={cn(!image && 'mx-auto max-w-[680px] text-center')}>
                    {title}
                    {subtitle('max-w-[52ch] text-[#5b6678]')}
                    {buttons(cn('mt-7', !image && 'justify-center'))}
                </div>
                {image && (
                    <div className="relative rounded-2xl border border-white bg-white/60 p-3 shadow-[0_30px_60px_-34px_rgba(15,23,42,.45)] lg:-me-20 lg:translate-y-6">
                        <img src={image} alt={data.title || ''} width={640} height={400} loading="lazy" className="h-auto w-full rounded-[10px]" />
                    </div>
                )}
            </Reveal>
        );
    } else if (variant === 'cta3') {
        // Card: a white card floating on a dotted tint backdrop
        body = (
            <Reveal className="rounded-[32px] bg-[radial-gradient(color-mix(in_srgb,var(--p)_22%,transparent)_1.2px,transparent_1.2px)] [background-size:18px_18px] p-4 sm:p-8 md:p-12">
                <div className="relative mx-auto max-w-[760px] overflow-hidden rounded-[24px] border border-[#e6e8f0] bg-white px-6 py-10 text-center shadow-[0_30px_70px_-36px_rgba(15,23,42,.4)] before:absolute before:inset-x-0 before:top-0 before:h-1 before:bg-[linear-gradient(90deg,var(--p),var(--a))] before:content-[''] md:px-12 md:py-12">
                    {title}
                    {subtitle('mx-auto max-w-[52ch] text-[#5b6678]')}
                    {buttons('mt-8 justify-center')}
                </div>
            </Reveal>
        );
    } else if (variant === 'cta4') {
        // Gradient: a full-width brand gradient band
        return (
            <Scope settings={settings}>
                <section id="cta" className="relative overflow-hidden bg-[linear-gradient(120deg,var(--p),var(--s)_55%,var(--a))] py-16 text-white md:py-20">
                    <div className="pointer-events-none absolute -end-24 -top-24 h-72 w-72 rounded-full bg-white/10" aria-hidden />
                    <div className="pointer-events-none absolute -bottom-28 -start-20 h-64 w-64 rounded-full bg-white/10" aria-hidden />
                    <Reveal className={cn(WRAP, 'relative text-center')}>
                        <div className="mx-auto max-w-[720px]">
                            {title}
                            {subtitle('mx-auto max-w-[52ch] text-white/90')}
                        </div>
                        {buttons('mt-8 justify-center')}
                    </Reveal>
                </section>
            </Scope>
        );
    } else if (variant === 'cta5') {
        // Minimal: no box, just the text and the actions under a thin line
        body = (
            <Reveal className="border-t border-[#e6e8f0] pt-14 text-center">
                <div className="mx-auto max-w-[680px]">
                    {title}
                    {subtitle('mx-auto max-w-[52ch] text-[#5b6678]')}
                </div>
                {buttons('mt-8 items-center justify-center')}
            </Reveal>
        );
    } else {
        // Banner: horizontal band, text on the left and buttons on the right; stacks on phones
        body = (
            <Reveal className={cn('relative flex flex-col items-start justify-between gap-7 overflow-hidden rounded-[28px] bg-[var(--p)] px-6 py-8 text-white md:flex-row md:items-center md:px-12 md:py-11', CIRCLE)}>
                <div className="relative z-10">
                    {title}
                    {subtitle('max-w-[52ch] text-white/90')}
                </div>
                {buttons('shrink-0 md:justify-end')}
            </Reveal>
        );
    }

    return (
        <Scope settings={settings}>
            <section id="cta" className="text-slate-900">
                <div className={WRAP}>{body}</div>
            </section>
        </Scope>
    );
}
