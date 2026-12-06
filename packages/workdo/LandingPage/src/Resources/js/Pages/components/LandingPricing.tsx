import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { formatAdminCurrency } from '@/utils/helpers';
import { cn } from '@/lib/utils';
import { Scope, Reveal, BTN, BTN_P, WRAP, SECTION, H2 } from './Header';
import UsagePricing, { getSubscriptionType } from './UsagePricing';
import PlanGetStarted from './PlanGetStarted';

/* ----------------------------------------------------------------- pricing */

// The landing page and settings preview receive the same pricing data in their initial props.
// No additional page request is needed to render this section.
export default function LandingPricing({ settings, preview = false }: { settings?: any; preview?: boolean }) {
    const { t } = useTranslation();
    const { props } = usePage();
    const cfg = settings?.config_sections?.sections?.pricing || {};
    const pricingData = props.pricingData as { plans?: any[]; customPlans?: any[]; activeModules?: any[] } | null;
    const plans = pricingData?.plans ?? [];
    const customPlans = pricingData?.customPlans ?? [];
    const modules = pricingData?.activeModules ?? [];
    const [priceType, setPriceType] = useState<'monthly' | 'yearly'>(cfg.default_price_type === 'yearly' ? 'yearly' : 'monthly');
    const registrationOn = settings?.enable_registration !== false;
    const scrollerRef = useRef<HTMLDivElement>(null);
    const [edge, setEdge] = useState({ start: true, end: false });

    useEffect(() => {
        setPriceType(cfg.default_price_type === 'yearly' ? 'yearly' : 'monthly');
    }, [cfg.default_price_type]);

    const subscriptionType = getSubscriptionType(cfg);
    const displayedPlans = subscriptionType === 'usage' ? customPlans : plans;
    if (!subscriptionType) return null;

    if (displayedPlans.length === 0) {
        if (!preview) return null;
        return <Scope settings={settings}><section id="pricing" className={cn(SECTION, 'md:py-14')}>
            <div className={cn(WRAP, 'text-center')}>
                <h2 className={H2}>{cfg.title || t('Simple Pricing')}</h2>
                {cfg.subtitle && <p className="mt-3 text-slate-500">{cfg.subtitle}</p>}
                <p className="mt-6 text-sm text-slate-500">{cfg.empty_message || t('No plans available. Check back later for new pricing plans.')}</p>
            </div>
        </section></Scope>;
    }

    // The switch only makes sense when plans have both prices; prices come straight from the backend
    const hasBoth = plans.some((p) => !p.free_plan && Number(p.package_price_monthly) > 0 && Number(p.package_price_yearly) > 0);
    const showToggle = cfg.show_monthly_yearly_toggle !== false && (subscriptionType === 'usage' || hasBoth);
    const type = showToggle ? priceType : (cfg.default_price_type === 'yearly' ? 'yearly' : 'monthly');
    // the paid plan with the most orders; the free plan is assigned to everyone, so it never counts
    const paidPlans = plans.filter((p) => !p.free_plan);
    const popularId = plans.length > 1 && paidPlans.length > 0
        ? paidPlans.reduce((a, b) => ((b.orders_count || 0) > (a.orders_count || 0) ? b : a)).id
        : null;
    const ctaHref = settings?.is_authenticated ? route('dashboard') : registrationOn ? route('register') : route('login');

    const manyPlans = plans.length > 3;
    const updateEdge = () => {
        const el = scrollerRef.current;
        if (!el) return;
        setEdge({ start: Math.abs(el.scrollLeft) < 4, end: Math.abs(el.scrollLeft) + el.clientWidth >= el.scrollWidth - 4 });
    };
    const scrollPlans = (dir: 1 | -1) => {
        const el = scrollerRef.current;
        if (el) el.scrollBy({ left: dir * (el.clientWidth * 0.8), behavior: 'smooth' });
    };
    const arrow = 'absolute top-1/2 z-10 grid h-12 w-12 -translate-y-1/2 cursor-pointer place-items-center rounded-full bg-white/95 text-slate-800 shadow-[0_8px_24px_rgba(15,23,42,.18)] transition-transform hover:scale-110 max-sm:h-10 max-sm:w-10';
    const yearly = type === 'yearly';
    return (
        <Scope settings={settings}>
            <section id="pricing" className={cn(SECTION, 'md:py-14')}>
                <div className={WRAP}>
                    <Reveal className="mx-auto mb-7 max-w-[640px] text-center">
                        <span className="mb-4 inline-block rounded-full bg-[var(--tint)] px-3.5 py-1 text-xs font-semibold text-[var(--a)]">{t('Simple Pricing')}</span>
                        {cfg.title && <h2 className={H2}>{cfg.title}</h2>}
                        {cfg.subtitle && <p className="mx-auto mt-3 max-w-[56ch] text-base text-[#5b6678]">{cfg.subtitle}</p>}
                    </Reveal>
                    {showToggle && (
                        <div className="mb-9 flex items-center justify-center gap-3 text-sm font-semibold">
                            <span className={yearly ? 'text-[#5b6678]' : 'text-slate-900'}>{t('Monthly')}</span>
                            <button
                                role="switch"
                                aria-checked={yearly}
                                aria-label={t('Billing period')}
                                onClick={() => setPriceType(yearly ? 'monthly' : 'yearly')}
                                className="relative h-7 w-12 cursor-pointer rounded-full bg-[var(--p)] transition-colors"
                            >
                                <span className={cn('absolute top-1 h-5 w-5 rounded-full bg-white shadow transition-[inset-inline-start] duration-200', yearly ? '[inset-inline-start:24px]' : '[inset-inline-start:4px]')} />
                            </button>
                            <span className={yearly ? 'text-slate-900' : 'text-[#5b6678]'}>{t('Yearly')}</span>
                        </div>
                    )}
                    {subscriptionType === 'usage' ? (
                        <div className="space-y-5">
                            {customPlans.map(plan => <UsagePricing key={plan.id} plan={plan} modules={modules} priceType={type} ctaHref={ctaHref} />)}
                        </div>
                    ) : (
                    <div className="relative mx-auto max-w-[920px]">
                        {manyPlans && !edge.start && (
                            <button className={cn(arrow, 'start-0 -translate-x-1/2')} aria-label={t('Previous')} onClick={() => scrollPlans(-1)}>
                                <ChevronLeft className="h-6 w-6 rtl:rotate-180" strokeWidth={2} />
                            </button>
                        )}
                        {manyPlans && !edge.end && (
                            <button className={cn(arrow, 'end-0 translate-x-1/2')} aria-label={t('Next')} onClick={() => scrollPlans(1)}>
                                <ChevronRight className="h-6 w-6 rtl:rotate-180" strokeWidth={2} />
                            </button>
                        )}
                        <div
                            ref={scrollerRef}
                            onScroll={updateEdge}
                            className={cn(
                                'gap-5',
                                // 3 or fewer plans share the row (popular one is taller); more than 3 become one horizontal scroll row (3 visible on desktop)
                                manyPlans
                                    ? 'flex snap-x snap-mandatory items-stretch overflow-x-auto overflow-y-hidden px-1 pb-4 pt-4 [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden'
                                    : 'grid items-center [grid-template-columns:repeat(auto-fit,minmax(min(100%,260px),1fr))]',
                            )}
                        >
                            {plans.map((plan, i) => {
                                const popular = plan.id === popularId;
                                const enabled = modules.filter((m) => plan.modules?.includes(m.module)).length;
                                return (
                                    <Reveal
                                        key={plan.id}
                                        delay={(i % 3) * 90}
                                        className={cn(
                                            'relative flex flex-col gap-3 overflow-hidden rounded-2xl bg-white p-6 hover:shadow-[0_18px_40px_rgba(15,23,42,.09)]',
                                            popular
                                                ? 'border-2 border-[var(--p)] pt-[46px]'
                                                : 'border border-[#e5e9f0]',
                                            manyPlans && 'min-w-[260px] flex-[0_0_85%] snap-start sm:flex-[0_0_calc((100%-40px)/3)]',
                                        )}
                                    >
                                        {popular && <span className="absolute inset-x-0 top-0 bg-[var(--p)] py-1.5 text-center text-xs font-semibold text-white">{t('Most Popular')}</span>}
                                        <h3 className="text-2xl font-bold leading-[1.15] tracking-[-0.025em]">{plan.name}</h3>
                                        {plan.description && <p className="text-[13px] text-[#5b6678]">{plan.description}</p>}
                                        <div className="mt-1 flex items-baseline gap-1 [direction:ltr]">
                                            {plan.free_plan ? <strong className="text-4xl font-extrabold tracking-[-0.03em]">{t('Free')}</strong> : (
                                                <>
                                                    <strong className="text-4xl font-extrabold tracking-[-0.03em]">{formatAdminCurrency(yearly ? plan.package_price_yearly : plan.package_price_monthly, props)}</strong>
                                                    <span className="text-xs font-semibold text-[#5b6678]">/{yearly ? t('yr') : t('mo')}</span>
                                                </>
                                            )}
                                        </div>
                                        <ul className="mt-1 grid flex-1 gap-2.5">
                                            {[
                                                plan.number_of_users === -1 ? t('Unlimited users') : `${plan.number_of_users} ${t('users')}`,
                                                `${Math.round(plan.storage_limit / (1024 * 1024))} ${t('GB storage')}`,
                                                plan.trial ? `${plan.trial_days} ${t('d trial')}` : null,
                                                modules.length > 0 ? `${enabled}/${modules.length} ${t('Add-Ons Enabled')}` : null,
                                            ].filter(Boolean).map((line, k) => (
                                                <li key={k} className="flex items-start gap-2.5 text-sm text-[#5b6678] before:text-xs before:font-bold before:leading-[1.7] before:text-[var(--p)] before:content-['✓']">{line}</li>
                                            ))}
                                        </ul>
                                        <PlanGetStarted
                                            planId={plan.id}
                                            priceType={type}
                                            fallbackHref={ctaHref}
                                            className={cn(BTN, popular ? BTN_P : 'border-[var(--p)] text-[var(--p)]', 'mt-3 w-full justify-center py-[11px] text-sm')}
                                        />
                                    </Reveal>
                                );
                            })}
                        </div>
                    </div>
                    )}
                </div>
            </section>
        </Scope>
    );
}

