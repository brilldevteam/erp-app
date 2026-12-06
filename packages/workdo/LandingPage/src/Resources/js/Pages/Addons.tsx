import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ArrowRight, ChevronDown, ChevronLeft, ChevronRight, LayoutGrid, Puzzle, Search } from 'lucide-react';
import CookieConsent from '@/components/cookie-consent';
import { getAdminSetting, getImagePath, formatAdminCurrency } from '@/utils/helpers';
import { cn } from '@/lib/utils';
import Header, { Scope, BTN, BTN_P, WRAP } from './components/Header';
import Footer from './components/Footer';

interface Addon {
    id: number;
    name: string;
    description?: string;
    image?: string;
    module?: string;
    monthly_price?: number;
    yearly_price?: number;
    package_name: string;
}

interface AddonsProps {
    addons?: {
        data: Addon[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    settings?: any;
    filters?: {
        search?: string;
        price?: string;
        price_type?: string;
        sort?: string;
    };
}

const TILE = 'absolute hidden h-14 w-14 place-items-center rounded-2xl border border-[#e5e9f0] bg-white text-[var(--s)] shadow-[0_14px_34px_rgba(15,23,42,.14)] animate-[lp-bob_6s_ease-in-out_infinite] min-[1181px]:grid motion-reduce:animate-none';
const UP = 'animate-[lp-up_.7s_cubic-bezier(.2,.8,.2,1)_both] motion-reduce:animate-none';
const FIELD = 'h-11 w-full rounded-[11px] border border-transparent bg-[#f7f7fb] text-[15px] transition-[border-color,background-color,box-shadow] hover:border-[#e6e8f0] focus:border-[var(--p)] focus:bg-white focus:outline-none focus:shadow-[0_0_0_4px_color-mix(in_srgb,var(--p)_14%,transparent)]';
const PAGE_BTN = 'inline-flex h-11 min-w-11 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-[#e6e8f0] bg-white px-3.5 text-[15px] font-semibold tabular-nums text-slate-900 transition-colors hover:enabled:border-[var(--p)] hover:enabled:text-[var(--p)] disabled:cursor-not-allowed disabled:bg-[#f7f7fb] disabled:text-[#a0a8b8]';

// One compact row card: icon tile, name (max 3 lines), price and a round arrow; the whole card is the "View details" link
function AddonRowCard({ addon, priceType, index }: { addon: Addon; priceType: 'monthly' | 'yearly'; index: number }) {
    const { t } = useTranslation();
    const fallback = getImagePath(`/packages/workdo/${addon.module}/favicon.png`);
    const monthly = Number(addon.monthly_price) || 0;
    const yearly = Number(addon.yearly_price) || 0;
    // the selected price type wins; if only the other one exists that one is shown with its own label
    const shownYearly = priceType === 'yearly' ? yearly > 0 || monthly <= 0 : monthly <= 0 && yearly > 0;
    const amount = shownYearly ? yearly : monthly;

    return (
        <Link
            href={route('marketplace', { slug: addon.package_name })}
            aria-label={`${t('View Details')}: ${addon.name}`}
            className="group flex min-h-[104px] animate-[lp-up_.5s_cubic-bezier(.2,.8,.2,1)_both] items-center gap-3.5 rounded-2xl border border-[#e6e8f0] bg-white p-3.5 transition-[transform,box-shadow,border-color] [transition-duration:250ms] hover:-translate-y-[3px] hover:border-[color-mix(in_srgb,var(--p)_35%,#fff)] hover:shadow-[0_14px_30px_rgba(15,23,42,.08)] motion-reduce:animate-none max-[560px]:gap-3 max-[560px]:p-3"
            style={{ animationDelay: `${Math.min(index, 11) * 30}ms` }}
        >
            <span className="grid h-[60px] w-[60px] flex-none place-items-center rounded-2xl transition-transform duration-300 group-hover:scale-105 max-[560px]:h-[52px] max-[560px]:w-[52px]" aria-hidden="true">
                <img
                    src={getImagePath(addon.image ?? `/packages/workdo/${addon.module}/favicon.png`)}
                    alt={addon.name}
                    width={46}
                    height={46}
                    loading="lazy"
                    className="h-[46px] w-[46px] rounded-full object-cover max-[560px]:h-10 max-[560px]:w-10"
                    onError={(e) => { if (e.currentTarget.src !== fallback) e.currentTarget.src = fallback; }}
                />
            </span>
            <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                <h3 className="line-clamp-3 text-base font-bold leading-[1.3] tracking-[-0.02em]">{addon.name}</h3>
                {amount > 0 ? (
                    <span className="flex items-baseline gap-[3px] text-[15px] font-extrabold tabular-nums">
                        {formatAdminCurrency(amount)}
                        <small className="text-[13px] font-medium text-[#5b6678]">/{shownYearly ? t('year') : t('month')}</small>
                    </span>
                ) : (
                    <span className="self-start rounded-full bg-[#e7f6ef] px-2.5 py-[3px] text-xs font-bold text-[#047857]">{t('Free')}</span>
                )}
            </div>
            <span className="grid h-[38px] w-[38px] flex-none place-items-center rounded-full bg-[#f7f7fb] text-[#5b6678] transition-[background-color,color,transform] [transition-duration:250ms] group-hover:translate-x-0.5 group-hover:bg-[var(--p)] group-hover:text-white rtl:group-hover:-translate-x-0.5" aria-hidden="true">
                <ArrowRight className="h-[17px] w-[17px] rtl:rotate-180" strokeWidth={1.9} />
            </span>
        </Link>
    );
}

export default function Addons(props: AddonsProps) {
    const { t } = useTranslation();
    const favicon = getAdminSetting('favicon');
    const faviconUrl = favicon ? getImagePath(favicon) : null;
    const { adminAllSetting, auth } = usePage().props as any;
    const addons = props.addons || { data: [], current_page: 1, last_page: 1, per_page: 20, total: 0 };
    const settings = { ...props.settings, is_authenticated: (auth?.user?.id !== undefined && auth?.user?.id !== null) };
    // PHP sends an empty filter list as [] (an array, whose .sort is a function), so only a real object is used
    const filters: NonNullable<AddonsProps['filters']> = props.filters && !Array.isArray(props.filters) ? props.filters : {};
    const addonSettings = settings?.config_sections?.sections?.addons || {};
    const defaultPriceType: 'monthly' | 'yearly' = addonSettings.default_price_type === 'yearly' ? 'yearly' : 'monthly';

    // Filters stay on the server: every change is a GET to the same route with the same query names as before
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const [priceFilter, setPriceFilter] = useState(filters.price || '');
    const [priceType, setPriceType] = useState<'monthly' | 'yearly'>(filters.price_type === 'yearly' ? 'yearly' : filters.price_type === 'monthly' ? 'monthly' : defaultPriceType);
    const [sortBy, setSortBy] = useState(typeof filters.sort === 'string' && filters.sort ? filters.sort : 'name');
    const searchRef = useRef<HTMLInputElement>(null);
    const searchTimer = useRef<ReturnType<typeof setTimeout>>();

    // Follow the URL (back button, Clear filters); do not overwrite the search box while the visitor is typing in it
    useEffect(() => {
        if (document.activeElement !== searchRef.current) setSearchTerm(filters.search || '');
        setPriceFilter(filters.price || '');
        setPriceType(filters.price_type === 'yearly' ? 'yearly' : filters.price_type === 'monthly' ? 'monthly' : defaultPriceType);
        setSortBy(typeof filters.sort === 'string' && filters.sort ? filters.sort : 'name');
    }, [filters.search, filters.price, filters.price_type, filters.sort]);

    useEffect(() => () => clearTimeout(searchTimer.current), []);

    const go = (o: Record<string, any> = {}, page = 1) => {
        const next = { search: searchTerm, price: priceFilter, price_type: priceType, sort: sortBy, ...o };
        router.get(route('addons.page'), {
            search: next.search || undefined,
            price: next.price && next.price !== 'all' ? next.price : undefined,
            price_type: next.price_type,
            sort: next.sort,
            page,
        }, { preserveState: true, preserveScroll: page === 1 });
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        clearTimeout(searchTimer.current);
        go();
    };

    const onSearch = (value: string) => {
        setSearchTerm(value);
        clearTimeout(searchTimer.current);
        searchTimer.current = setTimeout(() => go({ search: value }), 400);
    };

    const filtersActive = !!(filters.search || (filters.price && filters.price !== 'all') || (filters.sort && filters.sort !== 'name'));
    const showToolbar = addonSettings.show_search !== false || addonSettings.show_price !== false || addonSettings.show_sort !== false;

    // Page numbers: a window of up to 5 around the current page
    const last = addons.last_page;
    const start = Math.max(1, Math.min(addons.current_page - 2, last - 4));
    const pages = Array.from({ length: Math.min(5, last) }, (_, i) => start + i);

    return (
        <>
            <Head title="Addons">
                {faviconUrl && <link rel="icon" type="image/x-icon" href={faviconUrl} />}
            </Head>

            <Header settings={settings} />

            <Scope settings={settings}>
                <main className="text-slate-900 dark:text-slate-100">
                    {/* hero: same look as the home page hero (glow, blobs, dots); lp-hero lets landing.css slide it under the transparent header */}
                    <section className="lp-hero relative overflow-hidden bg-[linear-gradient(#fff,#f7f7fb)] pb-7 pt-12 text-center">
                        {/* dotted pattern only (no coloured glow, so nothing tinted shows beside the transparent header); fades out at the bottom */}
                        <div className="lp-dots pointer-events-none absolute inset-0 overflow-hidden [mask-image:linear-gradient(to_bottom,#000_55%,transparent)] [-webkit-mask-image:linear-gradient(to_bottom,#000_55%,transparent)]" aria-hidden="true">
                        </div>
                        <div className={cn(WRAP, 'relative max-w-[1200px]')}>
                            <div aria-hidden="true" className={cn(TILE, 'top-[20px] [inset-inline-start:0]')}><Puzzle className="h-6 w-6" strokeWidth={1.8} /></div>
                            <div aria-hidden="true" className={cn(TILE, 'top-[70px] [animation-delay:-2s] [inset-inline-end:0]')}><LayoutGrid className="h-6 w-6" strokeWidth={1.8} /></div>
                            <h1 className={cn(UP, 'text-[clamp(32px,4.4vw,50px)] font-extrabold leading-[1.15] tracking-[-0.02em] [animation-delay:.08s] [text-wrap:balance]')}>
                                {addonSettings.title || 'Premium Addons'}
                            </h1>
                            <p className={cn(UP, 'mx-auto mt-3 max-w-[56ch] text-[17px] text-[#5b6678] [animation-delay:.16s]')}>
                                {addonSettings.subtitle || 'Extend your wazely.io with powerful premium modules designed to enhance your business operations'}
                            </p>
                        </div>
                    </section>

                    <div className="bg-[#f7f7fb] pb-14">
                        {/* filter toolbar: sticky under the header on desktop, normal on mobile */}
                        {showToolbar && (
                            <div className="z-20 bg-[#f7f7fb] py-2.5 min-[821px]:sticky min-[821px]:top-[68px]">
                                <div className={cn(WRAP, 'max-w-[1200px]')}>
                                    <form
                                        role="search"
                                        aria-label={t('Filter add-ons')}
                                        onSubmit={submit}
                                        className="flex animate-[lp-up_.7s_.2s_cubic-bezier(.2,.8,.2,1)_both] flex-wrap items-center gap-2.5 rounded-2xl border border-[#e6e8f0] bg-white p-2.5 shadow-[0_8px_24px_rgba(15,23,42,.05)] motion-reduce:animate-none"
                                    >
                                        {addonSettings.show_search !== false && (
                                            <div className="relative flex min-w-0 flex-[1_1_240px] items-center max-[820px]:basis-full">
                                                <label className="sr-only" htmlFor="addon-search">{t('Search')}</label>
                                                <Search className="pointer-events-none absolute start-3.5 h-[18px] w-[18px] text-slate-400" strokeWidth={1.9} />
                                                <input
                                                    id="addon-search"
                                                    ref={searchRef}
                                                    name="search"
                                                    type="search"
                                                    autoComplete="off"
                                                    placeholder={t('Search addons...')}
                                                    value={searchTerm}
                                                    onChange={(e) => onSearch(e.target.value)}
                                                    className={cn(FIELD, 'ps-[42px] pe-3.5 placeholder:text-[#8a94a6]')}
                                                />
                                            </div>
                                        )}

                                        {addonSettings.show_price !== false && (
                                            <div className="relative flex min-w-0 flex-[0_1_180px] items-center max-[820px]:flex-[1_1_calc(50%-5px)]">
                                                <label className="sr-only" htmlFor="addon-price">{t('Price')}</label>
                                                <select
                                                    id="addon-price"
                                                    name="price"
                                                    value={priceFilter || 'all'}
                                                    onChange={(e) => { const v = e.target.value === 'all' ? '' : e.target.value; setPriceFilter(v); go({ price: v }); }}
                                                    className={cn(FIELD, 'cursor-pointer appearance-none ps-3.5 pe-[38px] font-medium')}
                                                >
                                                    <option value="all">{t('All Prices')}</option>
                                                    <option value="free">{t('Free')}</option>
                                                    <option value="0-50">{formatAdminCurrency(0)} - {formatAdminCurrency(50)}</option>
                                                    <option value="50-100">{formatAdminCurrency(50)} - {formatAdminCurrency(100)}</option>
                                                    <option value="100+">{formatAdminCurrency(100)}+</option>
                                                </select>
                                                <ChevronDown className="pointer-events-none absolute end-3 h-[17px] w-[17px] text-slate-500" strokeWidth={1.9} />
                                            </div>
                                        )}

                                        {addonSettings.show_sort !== false && (
                                            <div className="relative flex min-w-0 flex-[0_1_180px] items-center max-[820px]:flex-[1_1_calc(50%-5px)]">
                                                <label className="sr-only" htmlFor="addon-sort">{t('Sort By')}</label>
                                                <select
                                                    id="addon-sort"
                                                    name="sort"
                                                    value={sortBy}
                                                    onChange={(e) => { setSortBy(e.target.value); go({ sort: e.target.value }); }}
                                                    className={cn(FIELD, 'cursor-pointer appearance-none ps-3.5 pe-[38px] font-medium')}
                                                >
                                                    <option value="name">{t('Name')}</option>
                                                    <option value="price_low">{t('Price: Low to High')}</option>
                                                    <option value="price_high">{t('Price: High to Low')}</option>
                                                    <option value="newest">{t('Newest')}</option>
                                                </select>
                                                <ChevronDown className="pointer-events-none absolute end-3 h-[17px] w-[17px] text-slate-500" strokeWidth={1.9} />
                                            </div>
                                        )}

                                        {/* Monthly / Yearly: same field name (price_type) and values as the old select */}
                                        <fieldset className="relative m-0 inline-flex h-11 rounded-[11px] border-0 bg-[#f7f7fb] p-1 max-[820px]:flex-auto">
                                            <legend className="sr-only">{t('Price Type')}</legend>
                                            {(['monthly', 'yearly'] as const).map((type) => (
                                                <span key={type} className="contents">
                                                    <input
                                                        className="peer sr-only"
                                                        type="radio"
                                                        name="price_type"
                                                        id={`addon-pt-${type}`}
                                                        value={type}
                                                        checked={priceType === type}
                                                        onChange={() => { setPriceType(type); go({ price_type: type }); }}
                                                    />
                                                    <label
                                                        htmlFor={`addon-pt-${type}`}
                                                        className="flex flex-1 cursor-pointer items-center justify-center rounded-lg px-4 text-sm font-semibold text-[#5b6678] transition-[background-color,color,box-shadow] peer-checked:bg-white peer-checked:text-slate-900 peer-checked:shadow-[0_2px_8px_rgba(15,23,42,.1)] peer-focus-visible:outline peer-focus-visible:outline-[3px] peer-focus-visible:outline-offset-1 peer-focus-visible:outline-[color-mix(in_srgb,var(--p)_55%,#fff)]"
                                                    >
                                                        {type === 'monthly' ? t('Monthly') : t('Yearly')}
                                                    </label>
                                                </span>
                                            ))}
                                        </fieldset>

                                    </form>
                                </div>
                            </div>
                        )}

                        <section className={cn(WRAP, 'max-w-[1200px]')} aria-labelledby="addon-results">
                            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 pb-4 pt-2 text-[15px] text-[#5b6678]">
                                <span id="addon-results" aria-live="polite">
                                    {t('Showing')} <strong className="font-bold tabular-nums text-slate-900 dark:text-slate-100">{addons.data.length}</strong> {t('of')} <strong className="font-bold tabular-nums text-slate-900">{addons.total}</strong> {t('addons')}
                                </span>
                                {filtersActive && (
                                    <Link href={route('addons.page')} className="py-1.5 text-sm font-semibold text-[var(--p)] hover:text-[var(--a)] hover:underline">{t('Clear filters')}</Link>
                                )}
                            </div>

                            {addons.data.length > 0 ? (
                                <div className="grid gap-3.5 [grid-template-columns:repeat(auto-fill,minmax(min(100%,270px),1fr))] max-[560px]:gap-2.5">
                                    {addons.data.map((addon, i) => (
                                        <AddonRowCard key={addon.id} addon={addon} priceType={priceType} index={i} />
                                    ))}
                                </div>
                            ) : (
                                <div className="rounded-[18px] border border-dashed border-[#cfd4e2] bg-[#f7f7fb] px-5 py-14 text-center">
                                    {filtersActive ? (
                                        <>
                                            <h2 className="text-xl font-bold tracking-[-0.02em]">{t('No add-ons match your filters')}</h2>
                                            <p className="mb-5 mt-2 text-[#5b6678]">{t('Try a different name or clear the filters to see every add-on.')}</p>
                                            <Link href={route('addons.page')} className={BTN}>{t('Clear filters')}</Link>
                                        </>
                                    ) : (
                                        <>
                                            <h2 className="text-xl font-bold tracking-[-0.02em]">{t('No Addons Available')}</h2>
                                            <p className="mt-2 text-[#5b6678]">{addonSettings.empty_message || t('Check back later for new premium addons and modules.')}</p>
                                        </>
                                    )}
                                </div>
                            )}

                            {/* Pagination: same query as the filters, so page 2 keeps them */}
                            {last > 1 && (
                                <nav className="flex flex-wrap justify-center gap-2 pb-2 pt-7" aria-label={t('Pagination')}>
                                    <button type="button" className={PAGE_BTN} disabled={addons.current_page === 1} onClick={() => go({}, addons.current_page - 1)}>
                                        <ChevronLeft className="h-4 w-4 rtl:rotate-180" strokeWidth={1.9} />{t('Previous')}
                                    </button>
                                    {pages.map((p) => (
                                        <button
                                            key={p}
                                            type="button"
                                            aria-label={`${t('Page')} ${p}`}
                                            aria-current={p === addons.current_page ? 'page' : undefined}
                                            className={cn(PAGE_BTN, p === addons.current_page && 'border-[var(--p)] bg-[var(--p)] text-white')}
                                            onClick={() => go({}, p)}
                                        >
                                            {p}
                                        </button>
                                    ))}
                                    <button type="button" className={PAGE_BTN} disabled={addons.current_page === last} onClick={() => go({}, addons.current_page + 1)}>
                                        {t('Next')}<ChevronRight className="h-4 w-4 rtl:rotate-180" strokeWidth={1.9} />
                                    </button>
                                </nav>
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
