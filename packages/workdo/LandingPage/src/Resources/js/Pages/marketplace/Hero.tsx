import { ArrowRight, Package, Sparkles } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import { Reveal, BTN, BTN_P, WRAP, imgSrc, pageHref } from '../components/Header';

interface MarketplaceHeroProps {
    settings?: any;
    title?: string;
    subtitle?: string;
    primaryButton?: string;
    secondaryButton?: string;
}

// floating icon tiles (same as the Addons / Pricing heroes); they only show on wide screens, hidden from assistive tech
const TILE = 'pointer-events-none absolute z-20 hidden h-14 w-14 place-items-center rounded-2xl border border-[#e5e9f0] bg-white dark:bg-card text-[var(--s)] shadow-[0_14px_34px_rgba(15,23,42,.14)] animate-[lp-bob_6s_ease-in-out_infinite] min-[1181px]:grid motion-reduce:animate-none';
const UP = 'animate-[lp-up_.7s_cubic-bezier(.2,.8,.2,1)_both] motion-reduce:animate-none';

// Marketplace hero: same look as the home hero (dots, headline, two buttons); the image sits in a browser-style frame
export default function MarketplaceHero({ settings, title: propTitle, subtitle: propSubtitle, primaryButton, secondaryButton }: MarketplaceHeroProps) {
    const { t } = useTranslation();
    const data = settings?.config_sections?.sections?.hero || {};
    const title: string = propTitle || data.title || 'Discover Premium Business Packages';
    const subtitle = propSubtitle || data.subtitle || 'Extend your wazely.io with powerful premium modules. From advanced CRM to specialized industry solutions.';
    const primaryText = primaryButton || data.primary_button_text || 'Browse Packages';
    const primaryLink = data.primary_button_link || '#packages';
    const secondaryText = secondaryButton || data.secondary_button_text || 'View Categories';
    const secondaryLink = data.secondary_button_link || '#categories';
    const image = data.image ? imgSrc(data.image) : '';
    const highlight: string | undefined = data.highlight_text;
    const parts = highlight && title.includes(highlight) ? title.split(highlight) : null;

    const variant = ['hero1', 'hero2', 'hero3', 'hero4'].includes(data.variant) ? data.variant : 'hero1';
    const split = variant === 'hero1' || variant === 'hero2';
    const background = variant === 'hero3';
    const imageLeft = variant === 'hero1';

    const content = (
        <div className={cn('relative z-10 min-w-0', split && image ? 'text-start' : 'text-center')}>
            <h1 className={cn(UP, 'mx-auto max-w-[900px] text-[clamp(32px,4.6vw,54px)] font-extrabold leading-[1.12] tracking-[-0.025em] [animation-delay:.08s] [text-wrap:balance]')}>
                {parts ? parts.map((part, index) => <span key={index}>{index > 0 && <span className={background ? 'text-white underline decoration-white/50 underline-offset-4' : 'text-[var(--p)]'}>{highlight}</span>}{part}</span>) : title}
            </h1>
            <p className={cn(UP, 'mt-4 max-w-[62ch] text-lg [animation-delay:.16s]', background ? 'text-white/85' : 'text-[#5b6678]', !(split && image) && 'mx-auto')}>{subtitle}</p>
            <div className={cn(UP, 'mt-7 flex flex-wrap gap-3 [animation-delay:.24s]', !(split && image) && 'justify-center')}>
                <a href={pageHref(primaryLink)} className={cn(BTN, BTN_P)}>{primaryText}<ArrowRight className="h-5 w-5 rtl:rotate-180" strokeWidth={2} /></a>
                <a href={pageHref(secondaryLink)} className={cn(BTN, background && 'border-white/40 bg-white/10 text-white hover:bg-white/20')}>{secondaryText}</a>
            </div>
        </div>
    );

    const framedImage = image && (
        <Reveal className="relative z-10 min-w-0">
            <div className="overflow-hidden rounded-[18px] border border-[#e5e9f0] bg-white text-start shadow-[0_30px_70px_-20px_rgba(15,23,42,.25)]">
                <div className="flex items-center gap-1.5 border-b border-[#e5e9f0] bg-[#f7f7fb] px-4 py-3" aria-hidden="true">
                    <i className="h-2.5 w-2.5 rounded-full bg-slate-300" /><i className="h-2.5 w-2.5 rounded-full bg-slate-300" /><i className="h-2.5 w-2.5 rounded-full bg-slate-300" />
                </div>
                <img src={image} alt={t('Hero Image')} className="block h-auto w-full object-contain" />
            </div>
        </Reveal>
    );

    return (
        <section data-hero-variant={variant} className={cn('relative overflow-hidden pb-10 pt-12 md:pb-14', !background && 'lp-hero', background ? 'bg-slate-900 text-white' : 'bg-[linear-gradient(#fff,#f7f7fb)] text-slate-900')}>
            {background ? <>
                {image && <img src={image} alt="" aria-hidden="true" className="absolute inset-0 h-full w-full object-cover" />}
                <div className="absolute inset-0 bg-slate-950/70" aria-hidden="true" />
            </> : <div className="lp-dots pointer-events-none absolute inset-0 overflow-hidden [mask-image:linear-gradient(to_bottom,#000_55%,transparent)]" aria-hidden="true" />}
            <div className={cn(WRAP, 'relative max-w-[1200px]')}>
                {variant !== 'hero4' && !background && <>
                    <div aria-hidden="true" className={cn(TILE, 'top-[20px]', imageLeft && image ? '[inset-inline-start:-40px]' : '[inset-inline-start:0]')}><Package className="h-6 w-6" strokeWidth={1.8} /></div>
                    <div aria-hidden="true" className={cn(TILE, 'top-[70px] [animation-delay:-2s]', split && !imageLeft && image ? '[inset-inline-end:-40px]' : '[inset-inline-end:0]')}><Sparkles className="h-6 w-6" strokeWidth={1.8} /></div>
                </>}
                {split && image ? (
                    <div className="relative z-10 grid items-center gap-8 lg:grid-cols-2 lg:gap-12">
                        <div className={cn('min-w-0', imageLeft ? 'lg:order-2' : 'lg:order-1')}>{content}</div>
                        <div className={cn('min-w-0', imageLeft ? 'lg:order-1' : 'lg:order-2')}>{framedImage}</div>
                    </div>
                ) : <div className={cn('relative mx-auto max-w-[900px]', background && 'py-12 md:py-20')}>{content}</div>}
            </div>
        </section>
    );
}
