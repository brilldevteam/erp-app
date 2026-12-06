import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowRight, ChevronDown } from 'lucide-react';
import { getImagePath, formatAdminCurrency } from '@/utils/helpers';
import { Reveal, SectionHead, WRAP, SECTION } from '../components/Header';

interface ModulesProps {
    settings?: any;
    packages?: any[];
    title?: string;
    subtitle?: string;
}

const PAGE_SIZE = 20;

// Same row card as the Addons page: icon, name, price (or Free) and a round arrow; the whole card links to the package
function PackageCard({ addon, index }: { addon: any; index: number }) {
    const { t } = useTranslation();
    const fallback = getImagePath(`/packages/workdo/${addon.module}/favicon.png`);
    const monthly = Number(addon.monthly_price) || 0;
    const yearly = Number(addon.yearly_price) || 0;
    const amount = monthly > 0 ? monthly : yearly;
    return (
        <Reveal delay={(index % 4) * 60} className="h-full">
            <Link
                href={route('marketplace', { slug: addon.package_name })}
                aria-label={`${t('View Details')}: ${addon.name}`}
                className="group flex h-full min-h-[104px] items-center gap-3.5 rounded-2xl border border-[#e6e8f0] bg-white p-3.5 transition-[transform,box-shadow,border-color] [transition-duration:250ms] hover:-translate-y-[3px] hover:border-[color-mix(in_srgb,var(--p)_35%,#fff)] hover:shadow-[0_14px_30px_rgba(15,23,42,.08)] max-[560px]:gap-3 max-[560px]:p-3"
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
                            <small className="text-[13px] font-medium text-[#5b6678]">/{monthly > 0 ? t('month') : t('year')}</small>
                        </span>
                    ) : (
                        <span className="self-start rounded-full bg-[#e7f6ef] px-2.5 py-[3px] text-xs font-bold text-[#047857]">{t('Free')}</span>
                    )}
                </div>
                <span className="grid h-[38px] w-[38px] flex-none place-items-center rounded-full bg-[#f7f7fb] text-[#5b6678] transition-[background-color,color,transform] [transition-duration:250ms] group-hover:translate-x-0.5 group-hover:bg-[var(--p)] group-hover:text-white rtl:group-hover:-translate-x-0.5" aria-hidden="true">
                    <ArrowRight className="h-[17px] w-[17px] rtl:rotate-180" strokeWidth={1.9} />
                </span>
            </Link>
        </Reveal>
    );
}

export default function Modules({ settings, packages, title, subtitle }: ModulesProps) {
    const { t } = useTranslation();
    const data = settings?.config_sections?.sections?.modules || {};
    const [visible, setVisible] = useState(PAGE_SIZE);
    if (!packages?.length) return null;
    const shown = packages.slice(0, visible);
    const rest = packages.length - shown.length;
    const variant = ['modules2', 'modules3', 'modules4', 'modules5'].includes(data.variant) ? data.variant : 'modules1';
    const layout = variant === 'modules2'
        ? 'grid grid-cols-1 max-w-[900px] mx-auto'
        : variant === 'modules3'
            ? 'grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3'
            : variant === 'modules4'
                ? 'flex overflow-x-auto snap-x snap-mandatory pb-4 [&>*]:min-w-[300px] [&>*]:snap-start'
                : variant === 'modules5'
                    ? 'columns-1 sm:columns-2 lg:columns-3 block [&>*]:mb-3.5 [&>*]:break-inside-avoid'
                    : 'grid grid-cols-1 [grid-template-columns:repeat(auto-fill,minmax(min(100%,270px),1fr))]';
    return (
        <section id="packages" className={`${SECTION} !py-12`}>
            <div className={`${WRAP} max-w-[1200px]`}>
                <SectionHead title={title || data.title || 'Premium Packages'} subtitle={subtitle || data.subtitle || 'Discover powerful extensions for your business'} />
                <div data-modules-variant={variant} className={`gap-3.5 max-[560px]:gap-2.5 ${layout}`}>
                    {shown.map((addon, i) => <PackageCard key={addon.id} addon={addon} index={i} />)}
                </div>
                {/* long lists (hundreds of packages) are revealed 20 at a time instead of one endless page */}
                {packages.length > PAGE_SIZE && (
                    <div className="flex justify-center gap-3 pt-7">
                        {rest > 0 && (
                            <button
                                type="button"
                                onClick={() => setVisible((v) => v + PAGE_SIZE)}
                                className="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-[#e6e8f0] bg-white px-5 py-2 text-sm font-semibold text-[var(--p)] shadow-[0_4px_12px_rgba(15,23,42,.05)] transition-colors hover:border-[var(--p)]"
                            >
                                {t('Show more')} ({Math.min(rest, PAGE_SIZE)}) <ChevronDown className="h-4 w-4" strokeWidth={2} />
                            </button>
                        )}
                        {visible > PAGE_SIZE && (
                            <button
                                type="button"
                                onClick={() => setVisible(PAGE_SIZE)}
                                className="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-[#e6e8f0] bg-white px-5 py-2 text-sm font-semibold text-slate-600 transition-colors hover:border-[var(--p)] hover:text-[var(--p)]"
                            >
                                {t('Show less')} <ChevronDown className="h-4 w-4 rotate-180" strokeWidth={2} />
                            </button>
                        )}
                    </div>
                )}
            </div>
        </section>
    );
}
