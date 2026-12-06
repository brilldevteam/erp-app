import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Package, Users, HardDrive, Search } from 'lucide-react';
import { formatAdminCurrency, getPackageFavicon } from '@/utils/helpers';
import { cn } from '@/lib/utils';
import { BTN, BTN_P } from './Header';
import PlanGetStarted from './PlanGetStarted';

export interface UsagePlan {
    id: number;
    name: string;
    description?: string;
    free_plan: boolean;
    package_price_monthly: number | string;
    package_price_yearly: number | string;
    price_per_user_monthly: number | string;
    price_per_user_yearly: number | string;
    price_per_storage_monthly: number | string;
    price_per_storage_yearly: number | string;
}

export interface UsageModule {
    module: string;
    alias: string;
    monthly_price?: number | string;
    yearly_price?: number | string;
    for_admin?: boolean;
}

export function getSubscriptionType(settings: any): 'pre-package' | 'usage' | null {
    const prePackage = settings.show_pre_package !== false;
    const usage = settings.show_usage_subscription !== false;
    return settings.default_subscription_type === 'usage'
        ? (usage ? 'usage' : prePackage ? 'pre-package' : null)
        : (prePackage ? 'pre-package' : usage ? 'usage' : null);
}

// A public estimate of the same base + users + storage + add-ons used by Subscription Setting.
// Checkout and payment still happen through the existing signed-in subscription flow.
export default function UsagePricing({ plan, modules, priceType, ctaHref }: {
    plan: UsagePlan;
    modules: UsageModule[];
    priceType: 'monthly' | 'yearly';
    ctaHref: string;
}) {
    const { t } = useTranslation();
    const { props } = usePage();
    const [users, setUsers] = useState(0);
    const [storage, setStorage] = useState(0);
    const [search, setSearch] = useState('');
    const [selected, setSelected] = useState<string[]>([]);
    const availableModules = modules.filter(module => !module.for_admin);
    const shownModules = availableModules.filter(module => `${module.alias} ${module.module}`.toLowerCase().includes(search.toLowerCase()));
    const nonNegative = (value: number | string) => Number.isFinite(Number(value)) ? Math.max(0, Number(value)) : 0;
    const rate = (monthly: number | string = 0, yearly: number | string = 0) => plan.free_plan ? 0 : nonNegative(priceType === 'monthly' ? monthly : yearly);
    const base = rate(plan.package_price_monthly, plan.package_price_yearly);
    const userRate = rate(plan.price_per_user_monthly, plan.price_per_user_yearly);
    const storageRate = rate(plan.price_per_storage_monthly, plan.price_per_storage_yearly);
    const selectedModules = availableModules.filter(module => selected.includes(module.module));
    const addons = selectedModules.reduce((sum, module) => sum + rate(module.monthly_price, module.yearly_price), 0);
    const total = Math.round((base + users * userRate + storage * storageRate + addons) * 100) / 100;
    const money = (amount: number) => formatAdminCurrency(amount, props);
    const period = priceType === 'monthly' ? t('Monthly') : t('Yearly');
    const inputClass = 'h-10 w-full rounded-lg border border-[#dce2eb] bg-white px-3 text-sm text-slate-900 outline-none focus:border-[var(--p)] focus:ring-1 focus:ring-[var(--p)]';

    return (
        <div className="space-y-5 rounded-2xl border border-[#e5e9f0] bg-white p-4 text-slate-900 sm:p-6">
            <div>
                <h3 className="text-xl font-bold">{plan.name}</h3>
                {plan.description && <p className="mt-1 text-sm text-[#5b6678]">{plan.description}</p>}
            </div>
            <div className="grid gap-3 sm:grid-cols-3">
                {[
                    { label: t('Base Package'), amount: base, icon: Package },
                    { label: t('Per User'), amount: userRate, icon: Users },
                    { label: t('Per Storage (GB)'), amount: storageRate, icon: HardDrive },
                ].map(({ label, amount, icon: Icon }) => (
                    <div key={label} className="rounded-xl border border-[#e5e9f0] bg-[#f8fafc] p-4">
                        <p className="flex items-center gap-2 text-xs text-[#5b6678]"><Icon className="h-4 w-4 shrink-0" />{label}</p>
                        <p className="mt-2 text-xl font-bold">{money(amount)}<span className="ms-1 text-xs font-normal text-[#5b6678]">/ {period}</span></p>
                    </div>
                ))}
            </div>
            <div className="grid items-start gap-5 lg:grid-cols-5">
                <div className="min-w-0 rounded-xl border border-[#e5e9f0] p-4 lg:col-span-3 sm:p-5">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <h4 className="font-semibold">{t('Available Add-Ons')}</h4>
                        <div className="relative sm:w-56">
                            <Search className="pointer-events-none absolute start-3 top-3 h-4 w-4 text-[#5b6678]" />
                            <input aria-label={t('Search add-ons...')} placeholder={t('Search add-ons...')} value={search} onChange={event => setSearch(event.target.value)} className={cn(inputClass, '!ps-9')} />
                        </div>
                    </div>
                    <div className="mt-4 grid max-h-80 gap-3 overflow-y-auto sm:grid-cols-2">
                        {shownModules.map(module => (
                            <label key={module.module} className={cn('flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm', selected.includes(module.module) ? 'border-[var(--p)] bg-[var(--tint)]' : 'border-[#e5e9f0]')}>
                                <img src={getPackageFavicon(module.module)} alt="" className="h-8 w-8 shrink-0 rounded object-contain" />
                                <span className="min-w-0 flex-1 break-words"><span className="block font-medium">{module.alias}</span><span className="mt-1 block text-xs text-[#5b6678]">{money(rate(module.monthly_price, module.yearly_price))} / {period}</span></span>
                                <input type="checkbox" aria-label={module.alias} checked={selected.includes(module.module)} onChange={event => setSelected(current => event.target.checked ? [...current, module.module] : current.filter(id => id !== module.module))} className="mt-0.5 h-4 w-4 shrink-0 rounded border-[#dce2eb] text-[var(--p)] focus:ring-[var(--p)]" />
                            </label>
                        ))}
                    </div>
                    {shownModules.length === 0 && <p className="py-6 text-center text-sm text-[#5b6678]">{t('No add-ons found')}</p>}
                </div>
                <div className="min-w-0 rounded-xl border border-[#e5e9f0] p-4 lg:col-span-2 sm:p-5">
                    <h4 className="font-semibold">{t('Build Your Custom Plan')}</h4>
                    <div className="mt-4 grid grid-cols-2 gap-3">
                        <div>
                            <label htmlFor={`usage-${plan.id}-users`} className="mb-1.5 block text-sm font-medium">{t('Users')}</label>
                            <input id={`usage-${plan.id}-users`} type="number" min="0" step="1" value={users} onChange={event => setUsers(Math.floor(nonNegative(event.target.value)))} className={inputClass} />
                        </div>
                        <div>
                            <label htmlFor={`usage-${plan.id}-storage`} className="mb-1.5 block text-sm font-medium">{t('Storage Limit (GB)')}</label>
                            <input id={`usage-${plan.id}-storage`} type="number" min="0" step="0.1" value={storage} onChange={event => setStorage(nonNegative(event.target.value))} className={inputClass} />
                        </div>
                    </div>
                    <dl className="mt-5 space-y-3 text-sm">
                        {[
                            { label: t('Base Package'), amount: base },
                            { label: `${t('Users')} (${users} × ${money(userRate)})`, amount: users * userRate },
                            { label: `${t('Storage')} (${storage} GB × ${money(storageRate)})`, amount: storage * storageRate },
                            { label: `${t('Add-Ons')} (${selectedModules.length})`, amount: addons },
                        ].map(line => <div key={line.label} className="flex justify-between gap-3"><dt className="min-w-0 text-[#5b6678]">{line.label}</dt><dd className="shrink-0 font-medium tabular-nums">{money(line.amount)}</dd></div>)}
                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-[#e5e9f0] pt-4 text-lg font-bold">
                            <dt>{priceType === 'monthly' ? t('Total Monthly') : t('Total Yearly')}</dt>
                            <dd><output aria-label={priceType === 'monthly' ? t('Total Monthly') : t('Total Yearly')} className="text-[var(--p)] tabular-nums">{money(total)}</output></dd>
                        </div>
                    </dl>
                    <PlanGetStarted planId={plan.id} priceType={priceType} users={users} storage={storage} modules={selectedModules.map(module => module.module)} fallbackHref={ctaHref} className={cn(BTN, BTN_P, 'mt-5 w-full justify-center text-sm')} />
                </div>
            </div>
        </div>
    );
}
