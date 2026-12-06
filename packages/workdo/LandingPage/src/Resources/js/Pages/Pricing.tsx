import { Head, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ChevronDown, ChevronLeft, ChevronRight, CreditCard, Crown } from 'lucide-react';
import CookieConsent from '@/components/cookie-consent';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { getAdminSetting, getImagePath, formatAdminCurrency } from '@/utils/helpers';
import { cn } from '@/lib/utils';
import Header, { Scope, Reveal, BTN, BTN_P, WRAP } from './components/Header';
import Footer from './components/Footer';
import PlanGetStarted from './components/PlanGetStarted';
import UsagePricing, { getSubscriptionType, type UsagePlan, type UsageModule } from './components/UsagePricing';

interface Plan {
    id: number;
    name: string;
    description?: string;
    package_price_monthly: number;
    package_price_yearly: number;
    price_per_user_monthly: number;
    price_per_user_yearly: number;
    price_per_storage_monthly: number;
    price_per_storage_yearly: number;
    number_of_users: number;
    storage_limit: number;
    modules: string[];
    free_plan: boolean;
    trial: boolean;
    trial_days: number;
    orders_count?: number;
}

interface PricingProps {
    plans?: Plan[];
    activeModules?: UsageModule[];
    customPlans?: UsagePlan[];
    settings?: any;
}

type PriceType = 'monthly' | 'yearly';

// Same look and motion as the home page and the Addons page
const TILE = 'absolute hidden h-14 w-14 place-items-center rounded-2xl border border-[#e5e9f0] bg-white text-[var(--s)] shadow-[0_14px_34px_rgba(15,23,42,.14)] animate-[lp-bob_6s_ease-in-out_infinite] min-[1181px]:grid motion-reduce:animate-none';
const UP = 'animate-[lp-up_.7s_cubic-bezier(.2,.8,.2,1)_both] motion-reduce:animate-none';
const stagger = (i: number) => ({ animationDelay: `${Math.min(i, 8) * 90 + 250}ms` });
const CARD = 'relative flex flex-col gap-3.5 rounded-2xl border border-[#e6e8f0] bg-white p-6 transition-[transform,box-shadow] [transition-duration:250ms] hover:shadow-[0_14px_30px_rgba(15,23,42,.08)]';
const CARD_POPULAR = 'border-[var(--p)] shadow-[0_0_0_1px_var(--p),0_18px_40px_-12px_color-mix(in_srgb,var(--p)_35%,transparent)]';
const PANEL = 'rounded-2xl border border-[#e6e8f0] bg-white p-6';
// the before: strip is page-coloured and covers whatever would show to the left of the pinned column while plans scroll under it
const STICKY_COLUMN = 'sticky z-20 before:absolute before:inset-y-0 before:w-12 before:bg-[#f7f7fb] ltr:before:right-full rtl:before:left-full ltr:left-0 rtl:right-0 ltr:shadow-[4px_0_10px_-2px_rgba(0,0,0,0.05)] rtl:shadow-[-4px_0_10px_-2px_rgba(0,0,0,0.05)]';
const ARROW = 'grid h-10 w-10 cursor-pointer place-items-center rounded-full border border-[#e6e8f0] bg-white text-slate-800 shadow-[0_4px_12px_rgba(15,23,42,.08)] transition-[transform,opacity] hover:enabled:scale-110 disabled:cursor-not-allowed disabled:opacity-40';
const ROW = 'flex h-11 items-center justify-center py-2';
const PREVIEW_ADDONS = 7;

// Desktop grid: one sticky label column followed by one column per plan.
// Up to 3 plans share the width; with more, every plan column is a third of the visible width (3 per row)
// and the rest is reached by scrolling sideways. cqw = width of the scroll container.
const VISIBLE_PLANS = 3;
const LABEL_COLUMN = 260;
const GAP = 20;
const gridStyle = (planCount: number) => planCount <= VISIBLE_PLANS
    ? { gridTemplateColumns: `minmax(220px, ${LABEL_COLUMN}px) repeat(${planCount}, minmax(220px, 1fr))`, minWidth: `${220 + planCount * 220 + planCount * GAP}px` }
    : { gridTemplateColumns: `${LABEL_COLUMN}px repeat(${planCount}, max(220px, calc((100cqw - ${LABEL_COLUMN + VISIBLE_PLANS * GAP}px) / ${VISIBLE_PLANS})))`, width: 'max-content' };

/* ---------------------------------------------------------------- pieces */

function AddOnMark({ enabled }: { enabled: boolean }) {
    return enabled ? (
        <div className="inline-flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-[#dcfce7]">
            <svg className="h-4 w-4 text-[#16a34a]" fill="currentColor" viewBox="0 0 20 20"><path fillRule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clipRule="evenodd" /></svg>
        </div>
    ) : (
        <div className="inline-flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-[#f1f5f9]">
            <svg className="h-4 w-4 text-[#94a3b8]" fill="currentColor" viewBox="0 0 20 20"><path fillRule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clipRule="evenodd" /></svg>
        </div>
    );
}

// Name, description, price, facts and the Get Started button of one plan
function PlanBody({ plan, priceType, popular, ctaHref, clampDescription }: { plan: Plan; priceType: PriceType; popular: boolean; ctaHref: string; clampDescription?: boolean }) {
    const { t } = useTranslation();
    const facts = [
        plan.number_of_users === -1 ? t('Unlimited users') : `${plan.number_of_users} ${t('users')}`,
        `${Math.round(plan.storage_limit / (1024 * 1024))} ${t('GB storage')}`,
        plan.trial ? `${plan.trial_days} ${t('d trial')}` : null,
    ].filter(Boolean);

    return (
        <>
            {popular && <span className="absolute -top-3 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-[var(--p)] px-3.5 py-1 text-xs font-bold text-white shadow-[0_6px_14px_color-mix(in_srgb,var(--p)_35%,transparent)] rtl:translate-x-1/2">{t('Most Popular')}</span>}
            <div>
                <h3 className="truncate text-xl font-bold leading-[1.2] tracking-[-0.025em] min-[1200px]:text-2xl" title={plan.name}>{plan.name}</h3>
                {plan.description && <p className={cn('mt-1.5 text-[13px] leading-[1.5] text-[#5b6678]', clampDescription && 'line-clamp-2 min-h-[39px]')}>{plan.description}</p>}
            </div>
            {plan.free_plan ? (
                <div className="mt-1 min-h-[70px] border-t border-[#eef0f6] pt-3">
                    <strong className="block text-4xl font-extrabold tracking-[-0.03em] text-[var(--p)]">{t('Free')}</strong>
                    <span className="text-xs font-semibold text-[var(--p)]">{t('Forever')}</span>
                </div>
            ) : (
                <div className="mt-1 flex min-h-[70px] items-baseline gap-1 border-t border-[#eef0f6] pt-3 [direction:ltr]">
                    <strong className="text-4xl font-extrabold tracking-[-0.03em]">
                        {formatAdminCurrency(priceType === 'monthly' ? plan.package_price_monthly : plan.package_price_yearly)}
                    </strong>
                    <span className="text-xs font-semibold text-[#5b6678]">/{priceType === 'monthly' ? t('mo') : t('yr')}</span>
                </div>
            )}
            <ul className="mt-1 grid flex-1 gap-2.5">
                {facts.map((line, k) => (
                    <li key={k} className="flex items-start gap-2.5 text-sm text-[#5b6678] before:text-xs before:font-bold before:leading-[1.7] before:text-[var(--p)] before:content-['✓']">{line}</li>
                ))}
            </ul>
            <PlanGetStarted planId={plan.id} priceType={priceType} fallbackHref={ctaHref} className={cn(BTN, popular ? BTN_P : 'border-[var(--p)] text-[var(--p)]', 'mt-3 w-full justify-center py-[11px] text-sm')} />
        </>
    );
}

function PriceToggle({ priceType, onChange }: { priceType: PriceType; onChange: (type: PriceType) => void }) {
    const { t } = useTranslation();
    const option = (type: PriceType, label: string) => (
        <button
            type="button"
            aria-pressed={priceType === type}
            onClick={() => onChange(type)}
            className={cn(
                'rounded-lg px-5 text-sm font-semibold transition-[background-color,color,box-shadow] duration-200',
                priceType === type ? 'bg-[var(--p)] text-white shadow-[0_6px_16px_color-mix(in_srgb,var(--p)_30%,transparent)]' : 'text-[#5b6678] hover:text-slate-900',
            )}
        >
            {label}
        </button>
    );
    return (
        <div className={cn(UP, 'mt-6 inline-flex h-11 rounded-[11px] border border-[#e6e8f0] bg-white p-1 shadow-[0_2px_8px_rgba(15,23,42,.04)] [animation-delay:.24s]')} role="group" aria-label={t('Billing period')}>
            {option('monthly', t('Monthly'))}
            {option('yearly', t('Yearly'))}
        </div>
    );
}

function ShowMore({ expanded, total, onToggle }: { expanded: boolean; total: number; onToggle: () => void }) {
    const { t } = useTranslation();
    if (total <= PREVIEW_ADDONS) return null;
    return (
        <div className="flex justify-center pt-2">
            <button
                type="button"
                aria-expanded={expanded}
                onClick={onToggle}
                className="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-[#e6e8f0] bg-white px-5 py-2 text-sm font-semibold text-[var(--p)] shadow-[0_4px_12px_rgba(15,23,42,.05)] transition-colors hover:border-[var(--p)]"
            >
                {expanded ? t('Show less') : `${t('Show more')} (${total - PREVIEW_ADDONS})`}
                <ChevronDown className={cn('h-4 w-4 transition-transform duration-200', expanded && 'rotate-180')} strokeWidth={2} />
            </button>
        </div>
    );
}

function EmptyPlans({ message }: { message?: string }) {
    const { t } = useTranslation();
    return (
        <div className="rounded-[18px] border border-dashed border-[#cfd4e2] bg-[#f7f7fb] px-5 py-14 text-center">
            <h2 className="text-xl font-bold tracking-[-0.02em]">{t('No Plans Available')}</h2>
            <p className="mx-auto mt-2 max-w-md text-[#5b6678]">{message || t('Check back later for new pricing plans.')}</p>
        </div>
    );
}

/* ------------------------------------------------------------------ page */

export default function Pricing(props: PricingProps) {
    const { t } = useTranslation();
    useFlashMessages();
    const favicon = getAdminSetting('favicon');
    const faviconUrl = favicon ? getImagePath(favicon) : null;
    const { adminAllSetting, auth } = usePage().props as any;
    const plans = props.plans || [];
    const activeModules = props.activeModules || [];
    const customPlans = props.customPlans || [];
    const settings = { ...props.settings, is_authenticated: (auth?.user?.id !== undefined && auth?.user?.id !== null) };
    const pricingSettings = settings?.config_sections?.sections?.pricing || {};

    const showBillingToggle = pricingSettings.show_monthly_yearly_toggle !== false;
    const defaultPriceType: PriceType = pricingSettings.default_price_type === 'yearly' ? 'yearly' : 'monthly';
    const subscriptionType = getSubscriptionType(pricingSettings);

    const scrollerRef = useRef<HTMLDivElement>(null);
    const [edge, setEdge] = useState({ start: true, end: false });
    const [showAll, setShowAll] = useState(false);
    const [selectedPriceType, setPriceType] = useState<PriceType>(defaultPriceType);
    const priceType = showBillingToggle ? selectedPriceType : defaultPriceType;

    // "Most Popular" = the paid plan with the most orders (the free plan is assigned to everyone, so it never counts),
    // and only when there is more than one plan. The plans come from the backend as they are, so this is decided here.
    const paidPlans = plans.filter((plan) => !plan.free_plan);
    const mostPopularPlanId = plans.length > 1 && paidPlans.length > 0
        ? paidPlans.reduce((prev, current) => ((current.orders_count || 0) > (prev.orders_count || 0) ? current : prev)).id
        : null;
    const isPopular = (plan: Plan) => plan.id === mostPopularPlanId;
    const enabledCount = (plan: Plan) => activeModules.filter((module) => plan.modules?.includes(module.module)).length;
    const shownModules = showAll ? activeModules : activeModules.slice(0, PREVIEW_ADDONS);
    const manyPlans = plans.length > VISIBLE_PLANS;
    const updateEdge = () => {
        const el = scrollerRef.current;
        if (el) setEdge({ start: Math.abs(el.scrollLeft) < 4, end: Math.abs(el.scrollLeft) + el.clientWidth >= el.scrollWidth - 4 });
    };
    // one plan column per click
    const scrollPlans = (dir: 1 | -1) => {
        const el = scrollerRef.current;
        if (el) el.scrollBy({ left: dir * (getComputedStyle(el).direction === 'rtl' ? -1 : 1) * ((el.clientWidth - LABEL_COLUMN - VISIBLE_PLANS * GAP) / VISIBLE_PLANS + GAP), behavior: 'smooth' });
    };
    const ctaHref = settings.is_authenticated ? route('dashboard') : settings.enable_registration !== false ? route('register') : route('login');

    return (
        <>
            <Head title="Pricing">
                {faviconUrl && <link rel="icon" type="image/x-icon" href={faviconUrl} />}
            </Head>

            <Header settings={settings} />

            <Scope settings={settings}>
                <main className="text-slate-900">
                    {/* hero: same as the home page and Addons page (lp-hero slides it under the transparent header) */}
                    <section className="lp-hero relative overflow-hidden bg-[linear-gradient(#fff,#f7f7fb)] pb-7 pt-12 text-center">
                        {/* dotted pattern only (no coloured glow, so nothing tinted shows beside the transparent header); fades out at the bottom */}
                        <div className="lp-dots pointer-events-none absolute inset-0 overflow-hidden [mask-image:linear-gradient(to_bottom,#000_55%,transparent)] [-webkit-mask-image:linear-gradient(to_bottom,#000_55%,transparent)]" aria-hidden="true" />
                        <div className={cn(WRAP, 'relative max-w-[1200px]')}>
                            <div aria-hidden="true" className={cn(TILE, 'top-[20px] [inset-inline-start:0]')}><CreditCard className="h-6 w-6" strokeWidth={1.8} /></div>
                            <div aria-hidden="true" className={cn(TILE, 'top-[70px] [animation-delay:-2s] [inset-inline-end:0]')}><Crown className="h-6 w-6" strokeWidth={1.8} /></div>
                            <h1 className={cn(UP, 'text-[clamp(32px,4.4vw,50px)] font-extrabold leading-[1.15] tracking-[-0.02em] [animation-delay:.08s] [text-wrap:balance]')}>
                                {pricingSettings.title || 'Subscription Setting'}
                            </h1>
                            <p className={cn(UP, 'mx-auto mt-3 max-w-[56ch] text-[17px] text-[#5b6678] [animation-delay:.16s]')}>
                                {pricingSettings.subtitle || t('Choose the perfect subscription plan for your business needs')}
                            </p>
                            {subscriptionType && showBillingToggle && <PriceToggle priceType={priceType} onChange={setPriceType} />}
                        </div>
                    </section>

                    <div className="bg-[#f7f7fb] pb-14">
                        <section className={cn(WRAP, 'max-w-[1280px]')}>
                            {subscriptionType === 'usage' && customPlans.length > 0 ? (
                                <div className="space-y-5 pt-4">
                                    {customPlans.map(plan => <UsagePricing key={plan.id} plan={plan} modules={activeModules} priceType={priceType} ctaHref={ctaHref} />)}
                                </div>
                            ) : subscriptionType === 'pre-package' && plans.length > 0 ? (
                                <>
                                    {/* Mobile: stacked cards, each with its add-on list */}
                                    <div className="mx-auto block max-w-lg space-y-5 md:hidden">
                                        {plans.map((plan, i) => (
                                            <Reveal key={plan.id} delay={(i % 3) * 90} className={cn(CARD, isPopular(plan) && CARD_POPULAR)}>
                                                <PlanBody plan={plan} priceType={priceType} popular={isPopular(plan)} ctaHref={ctaHref} />
                                                {activeModules.length > 0 && (
                                                    <div className="border-t border-[#e6e8f0] pt-4">
                                                        <p className="mb-3 text-start text-sm font-semibold">
                                                            {enabledCount(plan)}/{activeModules.length} {t('Add-Ons Enabled')}
                                                        </p>
                                                        <div className="space-y-2">
                                                            {shownModules.map((module) => (
                                                                <div key={module.module} className="flex items-center justify-between gap-2">
                                                                    <span className="truncate text-start text-sm capitalize text-[#5b6678]" title={module.alias}>{module.alias}</span>
                                                                    <AddOnMark enabled={!!plan.modules?.includes(module.module)} />
                                                                </div>
                                                            ))}
                                                        </div>
                                                        <ShowMore expanded={showAll} total={activeModules.length} onToggle={() => setShowAll((v) => !v)} />
                                                    </div>
                                                )}
                                            </Reveal>
                                        ))}
                                    </div>

                                    {/* Desktop and tablet: plan cards, then the add-on table; the first column stays visible while scrolling sideways */}
                                    <div className="relative hidden md:block">
                                        {manyPlans && (
                                            <div className="absolute -top-[52px] z-10 flex gap-2 [inset-inline-end:4px]">
                                                <button type="button" aria-label={t('Previous')} disabled={edge.start} onClick={() => scrollPlans(-1)} className={ARROW}>
                                                    <ChevronLeft className="h-5 w-5 rtl:rotate-180" strokeWidth={2} />
                                                </button>
                                                <button type="button" aria-label={t('Next')} disabled={edge.end} onClick={() => scrollPlans(1)} className={ARROW}>
                                                    <ChevronRight className="h-5 w-5 rtl:rotate-180" strokeWidth={2} />
                                                </button>
                                            </div>
                                        )}
                                    <div
                                        ref={scrollerRef}
                                        onScroll={updateEdge}
                                        className={cn('space-y-5 overflow-x-auto overflow-y-hidden px-1 pb-4 pt-4 [container-type:inline-size]', manyPlans && '[-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden')}
                                    >
                                        <div className="grid items-stretch gap-5" style={gridStyle(plans.length)}>
                                            <div className={cn(UP, PANEL, 'flex items-center justify-center', STICKY_COLUMN)} style={stagger(0)}>
                                                <div className="text-center">
                                                    <h3 className="text-xl font-bold tracking-[-0.02em]">{t('Features & Add-Ons')}</h3>
                                                    <p className="mt-1.5 text-[13px] text-[#5b6678]">{t('Compare what each plan includes')}</p>
                                                </div>
                                            </div>
                                            {plans.map((plan, i) => (
                                                <div
                                                    key={plan.id}
                                                    className={cn(UP, CARD, 'hover:-translate-y-[3px]', isPopular(plan) && CARD_POPULAR)}
                                                    style={stagger(i + 1)}
                                                >
                                                    <PlanBody plan={plan} priceType={priceType} popular={isPopular(plan)} ctaHref={ctaHref} clampDescription />
                                                </div>
                                            ))}
                                        </div>

                                        {activeModules.length > 0 && (
                                            <Reveal>
                                                <div className="grid gap-5" style={gridStyle(plans.length)}>
                                                    <div className={cn(PANEL, STICKY_COLUMN)}>
                                                        <div>
                                                            <div className={cn(ROW, 'mb-1 border-b border-[#e6e8f0] bg-transparent')}>
                                                                <span className="text-sm font-semibold">{t('Add-Ons')}</span>
                                                            </div>
                                                            {shownModules.map((module) => (
                                                                <div key={module.module} className={cn(ROW, 'px-2')}>
                                                                    <span className="truncate text-center text-sm capitalize text-[#5b6678]" title={module.alias}>{module.alias}</span>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    </div>
                                                    {plans.map((plan) => (
                                                        <div key={plan.id} className={PANEL}>
                                                            <div>
                                                                <div className={cn(ROW, 'mb-1 border-b border-[#e6e8f0] bg-transparent')}>
                                                                    <span className="text-sm font-semibold">{enabledCount(plan)}/{activeModules.length} {t('Enabled')}</span>
                                                                </div>
                                                                {shownModules.map((module) => (
                                                                    <div key={module.module} className={ROW}>
                                                                        <AddOnMark enabled={!!plan.modules?.includes(module.module)} />
                                                                    </div>
                                                                ))}
                                                            </div>
                                                        </div>
                                                    ))}
                                                </div>
                                            </Reveal>
                                        )}
                                    </div>
                                    <ShowMore expanded={showAll} total={activeModules.length} onToggle={() => setShowAll((v) => !v)} />
                                    </div>
                                </>
                            ) : (
                                <EmptyPlans message={pricingSettings.empty_message} />
                            )}
                        </section>
                    </div>
                </main>
            </Scope>

            <Footer settings={settings} />

            <CookieConsent settings={adminAllSetting || {}} />
        </>
    );
}
