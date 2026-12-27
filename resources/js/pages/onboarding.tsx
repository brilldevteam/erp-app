import { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import {
    ArrowLeft, ArrowRight, BarChart3, Boxes, Briefcase, Building2, Calculator, Check, Clock, FileSignature, FileText, FolderKanban,
    HardHat, LayoutGrid, Loader2, Lock, Pencil, PiggyBank, Receipt, Repeat, ShoppingBag, ShoppingCart, Store, Target, Truck, Utensils, UsersRound, Wallet,
    type LucideIcon,
} from 'lucide-react';
import { CountrySelect } from '@/components/country-select';
import { BrandProvider, useBrand } from '@/contexts/brand-context';
import { getImagePath } from '@/utils/helpers';
import { useFavicon } from '@/hooks/use-favicon';
import { cn } from '@/lib/utils';

/*
 * First-sign-in setup of a company. Mostly taps, almost no typing: the company name is pre-filled, everything else is a
 * choice. It uses the ERP's own look: the company logo, brand colour, cards and buttons, so it matches the rest of the app.
 * The server decides which needs the company's plan can switch on; this page only shows what it is given.
 */

interface Need { key: string; label: string; hint: string; available: boolean }
interface Profile { key: string; name: string; description: string; needs: Need[] }
interface Props {
    /** 'edit' = opened again from Settings (cancel instead of skip, saves to the update route). */
    mode?: 'edit';
    profiles: Profile[];
    current: { company_name: string; company_country: string; industry: string; needs: string[] | null; staff_size: string | null; branches: string | null };
}

const INDUSTRY_ICON: Record<string, LucideIcon> = { restaurant: Utensils, construction: HardHat, accounting: Calculator, retail: ShoppingBag, trading: Truck, general: LayoutGrid };
const NEED_ICON: Record<string, LucideIcon> = {
    counter: Store, stock: Boxes, purchasing: ShoppingCart, staff: UsersRound, quotes: FileText, petty: Wallet,
    projects: FolderKanban, timesheets: Clock, leads: Target, budgets: PiggyBank, billing: Receipt, engagements: Briefcase,
    contracts: FileSignature, reports: BarChart3, recurring: Repeat,
};
const COUNTRIES = ['Qatar', 'United Arab Emirates', 'Saudi Arabia', 'Kuwait', 'Bahrain', 'Oman'];
const STAFF = [['1-5', 'Just a few'], ['6-20', 'Small team'], ['21-50', 'Growing'], ['51-200', 'Large'], ['200+', 'Enterprise']] as const;
const BRANCHES = [['1', 'One location'], ['2-3', '2 to 3'], ['4-10', '4 to 10'], ['10+', 'More than 10']] as const;

const card = (on: boolean, disabled = false) =>
    cn(
        'group relative w-full rounded-2xl border p-5 text-start transition-all duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2',
        on
            ? 'border-primary bg-primary/5 shadow-lg shadow-primary/10 ring-1 ring-primary'
            : 'border-border bg-card hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md',
        disabled && 'cursor-not-allowed opacity-50 hover:translate-y-0 hover:border-border hover:shadow-none',
    );

const tile = (on: boolean) =>
    cn('flex size-11 shrink-0 items-center justify-center rounded-xl transition', on ? 'bg-primary text-primary-foreground' : 'bg-muted text-foreground/70');

const chip = (on: boolean) =>
    cn(
        'rounded-full border px-5 py-2.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary',
        on ? 'border-primary bg-primary text-primary-foreground' : 'border-border bg-card hover:border-primary/50',
    );

function Pick({ on, onClick, children }: { on: boolean; onClick: () => void; children: React.ReactNode }) {
    return (
        <button type="button" className={chip(on)} onClick={onClick} aria-pressed={on}>{children}</button>
    );
}

export default function OnboardingPage(props: Props) {
    return (
        <BrandProvider>
            <Onboarding {...props} />
        </BrandProvider>
    );
}

function Onboarding({ profiles, current, mode }: Props) {
    const editing = mode === 'edit';
    const { t, i18n } = useTranslation();
    // The wizard has no app menu, which normally switches the texts to the user's language.
    const lang = (usePage().props as { auth?: { user?: { lang?: string | null } } }).auth?.user?.lang;
    useEffect(() => { if (lang) i18n.changeLanguage(lang); }, [lang]);
    const { settings, getLogoSrc } = useBrand();
    const appName = settings.titleText || 'Wazely ERP';
    const logoSrc = getLogoSrc();
    const [logoFailed, setLogoFailed] = useState(false);
    useFavicon();

    const defaultsFor = (key: string) => profiles.find(p => p.key === key)?.needs.filter(n => n.available).map(n => n.key) ?? [];
    const form = useForm({
        company_name: current.company_name,
        company_country: current.company_country,
        industry: current.industry === 'general' && !editing ? '' : current.industry,
        needs: current.needs ?? (editing ? defaultsFor(current.industry) : ([] as string[])),
        staff_size: current.staff_size ?? '',
        branches: current.branches ?? '',
    });
    const { data, setData, processing } = form;

    const [step, setStep] = useState(0);
    const [editName, setEditName] = useState(false);
    const [otherCountry, setOtherCountry] = useState(!COUNTRIES.includes(current.company_country));
    const timer = useRef<number>();
    useEffect(() => () => window.clearTimeout(timer.current), []);

    const profile = useMemo(() => profiles.find(p => p.key === data.industry) ?? null, [profiles, data.industry]);
    const hasNeeds = (profile?.needs.length ?? 0) > 0;
    const steps = useMemo(() => [
        { id: 'company', title: 'Your company', line: 'Let us get to know you' },
        { id: 'industry', title: 'Your industry', line: 'So we show only what fits' },
        ...(hasNeeds ? [{ id: 'needs', title: 'What you need', line: 'Pick the tools you will use' }] : []),
        { id: 'size', title: 'Your team', line: 'Almost there' },
    ], [hasNeeds]);
    const current_ = steps[Math.min(step, steps.length - 1)];
    const last = step >= steps.length - 1;
    const canNext = current_.id === 'company' ? data.company_name.trim() !== '' : current_.id === 'industry' ? data.industry !== '' : true;

    const next = () => { if (canNext && !last) setStep(s => s + 1); };
    const back = () => setStep(s => Math.max(0, s - 1));
    const submit = () => { if (!processing) form.post(route(editing ? 'onboarding.update' : 'onboarding.store')); };

    const pickIndustry = (key: string) => {
        setData(d => ({ ...d, industry: key, needs: defaultsFor(key) }));
        // One tap is enough: move on by itself.
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => setStep(s => (s === 1 ? 2 : s)), 260);
    };
    const toggleNeed = (key: string) => setData('needs', data.needs.includes(key) ? data.needs.filter(k => k !== key) : [...data.needs, key]);
    const allKeys = profile?.needs.filter(n => n.available).map(n => n.key) ?? [];

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if (e.key !== 'Enter' || (e.target as HTMLElement)?.tagName === 'BUTTON') return;
            e.preventDefault();
            if (last) submit(); else next();
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });

    return (
        <>
            <Head title={t('Set up your company')} />
            <style>{`
                @keyframes onb-in { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
                .onb-in { animation: onb-in .35s ease both; }
                .onb-in > * { animation: onb-in .4s ease both; }
                .onb-in > *:nth-child(2) { animation-delay: .04s; } .onb-in > *:nth-child(3) { animation-delay: .08s; }
                @media (prefers-reduced-motion: reduce) { .onb-in, .onb-in > * { animation: none; } }
            `}</style>

            <div className="min-h-[100dvh] bg-muted/40 text-foreground lg:grid lg:grid-cols-[360px_1fr]">
                {/* Left: brand and progress */}
                <aside className="hidden flex-col justify-between bg-neutral-950 p-10 text-white lg:flex">
                    <span className="flex h-11 w-fit min-w-11 items-center justify-center rounded-xl bg-white px-3 shadow-sm" aria-label={appName}>
                        {logoSrc && !logoFailed ? (
                            <img src={getImagePath(logoSrc)} alt={appName} className="max-h-7 w-auto max-w-36 object-contain" onError={() => setLogoFailed(true)} />
                        ) : (
                            <span className="flex items-center text-[18px] font-bold tracking-[-0.045em] text-neutral-950">wazely<span className="ms-1 rounded bg-primary px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-normal text-primary-foreground">erp</span></span>
                        )}
                    </span>
                    <div>
                        <p className="text-3xl font-semibold leading-tight tracking-tight">{editing ? t('Update your setup.') : t('Set up in about a minute.')}</p>
                        <p className="mt-3 text-sm text-white/60">{t('A few taps and we show only the tools your business needs.')}</p>
                        <ol className="mt-10 space-y-5">
                            {steps.map((s, i) => (
                                <li key={s.id} className="flex items-center gap-4">
                                    <span className={cn('flex size-8 items-center justify-center rounded-full border text-sm transition', i < step ? 'border-primary bg-primary text-primary-foreground' : i === step ? 'border-primary text-white' : 'border-white/25 text-white/40')}>
                                        {i < step ? <Check className="size-4" /> : i + 1}
                                    </span>
                                    <span className={cn('text-sm transition', i === step ? 'font-medium text-white' : 'text-white/50')}>{t(s.title)}</span>
                                </li>
                            ))}
                        </ol>
                    </div>
                    <p className="text-xs text-white/40">{t('You can change all of this later in Settings.')}</p>
                </aside>

                {/* Right: the step */}
                <div className="flex min-h-[100dvh] flex-col">
                    <header className="flex items-center justify-between px-6 py-5 sm:px-10">
                        <span className="flex h-10 min-w-10 items-center justify-center rounded-xl border bg-card px-2 shadow-sm lg:hidden" aria-label={appName}>
                            {logoSrc && !logoFailed ? (
                                <img src={getImagePath(logoSrc)} alt={appName} className="max-h-7 w-auto max-w-32 object-contain" onError={() => setLogoFailed(true)} />
                            ) : (
                                <span className="flex items-center px-1 text-[17px] font-bold tracking-[-0.045em]">wazely<span className="ms-1 rounded bg-primary px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-normal text-primary-foreground">erp</span></span>
                            )}
                        </span>
                        <span className="hidden text-xs font-medium uppercase tracking-wider text-muted-foreground lg:block">{t('Step')} {step + 1} {t('of')} {steps.length}</span>
                        {editing ? (
                            <Link href={route('settings.index')} className="text-sm text-muted-foreground underline-offset-4 transition hover:text-foreground hover:underline">{t('Cancel')}</Link>
                        ) : (
                            <button type="button" className="text-sm text-muted-foreground underline-offset-4 transition hover:text-foreground hover:underline" onClick={() => router.post(route('onboarding.skip'))}>
                                {t('Skip for now')}
                            </button>
                        )}
                    </header>
                    <div className="mx-6 h-1 overflow-hidden rounded-full bg-border sm:mx-10 lg:hidden">
                        <div className="h-full rounded-full bg-primary transition-all duration-300" style={{ width: `${((step + 1) / steps.length) * 100}%` }} />
                    </div>

                    <main className="mx-auto flex w-full max-w-2xl flex-1 flex-col justify-center px-6 py-8 sm:px-10">
                        <div key={current_.id} className="onb-in space-y-8">
                            {current_.id === 'company' && (<>
                                <div>
                                    <h1 className="text-3xl font-semibold tracking-tight">{t('Welcome! Is this your company?')}</h1>
                                    <p className="mt-2 text-muted-foreground">{t('This appears on your invoices and documents.')}</p>
                                </div>
                                <div className="rounded-2xl border bg-card p-5">
                                    {editName ? (
                                        <input
                                            autoFocus
                                            value={data.company_name}
                                            onChange={e => setData('company_name', e.target.value)}
                                            onBlur={() => data.company_name.trim() && setEditName(false)}
                                            className="w-full rounded-md border border-input bg-background px-3 py-2.5 text-lg font-medium outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                            aria-label={t('Company name')}
                                        />
                                    ) : (
                                        <div className="flex items-center justify-between gap-4">
                                            <span className="flex items-center gap-3 text-lg font-medium"><span className={tile(false)}><Building2 className="size-5" /></span>{data.company_name}</span>
                                            <button type="button" className="flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground" onClick={() => setEditName(true)}>
                                                <Pencil className="size-3.5" />{t('Edit')}
                                            </button>
                                        </div>
                                    )}
                                </div>
                                <div className="space-y-3">
                                    <p className="text-sm font-medium">{t('Where are you based?')}</p>
                                    <div className="flex flex-wrap gap-2">
                                        {COUNTRIES.map(c => (
                                            <Pick key={c} on={!otherCountry && data.company_country === c} onClick={() => { setOtherCountry(false); setData('company_country', c); }}>{t(c)}</Pick>
                                        ))}
                                        <Pick on={otherCountry} onClick={() => setOtherCountry(true)}>{t('Other')}</Pick>
                                    </div>
                                    {otherCountry && <CountrySelect countryName={data.company_country} onChange={({ name }) => setData('company_country', name)} />}
                                </div>
                            </>)}

                            {current_.id === 'industry' && (<>
                                <div>
                                    <h1 className="text-3xl font-semibold tracking-tight">{t('What kind of business is it?')}</h1>
                                    <p className="mt-2 text-muted-foreground">{t('Tap one. We will show the tools that fit and hide the rest.')}</p>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {profiles.map(p => {
                                        const Icon = INDUSTRY_ICON[p.key] ?? LayoutGrid;
                                        const on = data.industry === p.key;
                                        return (
                                            <button key={p.key} type="button" className={card(on)} onClick={() => pickIndustry(p.key)} aria-pressed={on}>
                                                <span className={tile(on)}><Icon className="size-5" /></span>
                                                <span className="mt-4 block text-base font-semibold">{t(p.name)}</span>
                                                <span className="mt-1 block text-sm leading-snug text-muted-foreground">{t(p.description)}</span>
                                                {on && <span className="absolute end-4 top-4 flex size-6 items-center justify-center rounded-full bg-primary text-primary-foreground"><Check className="size-3.5" /></span>}
                                            </button>
                                        );
                                    })}
                                </div>
                            </>)}

                            {current_.id === 'needs' && profile && (<>
                                <div className="flex items-end justify-between gap-4">
                                    <div>
                                        <h1 className="text-3xl font-semibold tracking-tight">{t('What will you use?')}</h1>
                                        <p className="mt-2 text-muted-foreground">{t('Tap to switch off what you do not need. You can add it back later.')}</p>
                                    </div>
                                    <button type="button" className="shrink-0 text-sm font-medium text-primary underline-offset-4 hover:underline" onClick={() => setData('needs', data.needs.length >= allKeys.length ? [] : allKeys)}>
                                        {data.needs.length >= allKeys.length ? t('Clear all') : t('Select all')}
                                    </button>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {profile.needs.map(need => {
                                        const Icon = NEED_ICON[need.key] ?? LayoutGrid;
                                        const on = need.available && data.needs.includes(need.key);
                                        return (
                                            <button key={need.key} type="button" disabled={!need.available} className={card(on, !need.available)} onClick={() => toggleNeed(need.key)} aria-pressed={on}>
                                                <span className="flex items-start justify-between">
                                                    <span className={tile(on)}><Icon className="size-5" /></span>
                                                    {need.available ? (
                                                        <span className={cn('flex size-6 items-center justify-center rounded-full border transition', on ? 'border-primary bg-primary text-primary-foreground' : 'border-input')}>{on && <Check className="size-3.5" />}</span>
                                                    ) : <Lock className="size-4" />}
                                                </span>
                                                <span className="mt-4 block font-semibold">{t(need.label)}</span>
                                                <span className="mt-1 block text-sm leading-snug text-muted-foreground">{need.available ? t(need.hint) : t('Not in your plan')}</span>
                                            </button>
                                        );
                                    })}
                                </div>
                            </>)}

                            {current_.id === 'size' && (<>
                                <div>
                                    <h1 className="text-3xl font-semibold tracking-tight">{t('How big is the team?')}</h1>
                                    <p className="mt-2 text-muted-foreground">{t('Optional. It helps us suggest the right plan.')}</p>
                                </div>
                                <div className="space-y-3">
                                    <p className="text-sm font-medium">{t('People working in the company')}</p>
                                    <div className="flex flex-wrap gap-2">
                                        {STAFF.map(([v, label]) => <Pick key={v} on={data.staff_size === v} onClick={() => setData('staff_size', data.staff_size === v ? '' : v)}>{v} <span className="opacity-60">· {t(label)}</span></Pick>)}
                                    </div>
                                </div>
                                <div className="space-y-3">
                                    <p className="text-sm font-medium">{t('Branches or sites')}</p>
                                    <div className="flex flex-wrap gap-2">
                                        {BRANCHES.map(([v, label]) => <Pick key={v} on={data.branches === v} onClick={() => setData('branches', data.branches === v ? '' : v)}>{t(label)}</Pick>)}
                                    </div>
                                </div>
                            </>)}
                        </div>

                    </main>

                    <footer className="mx-auto flex w-full max-w-2xl items-center justify-between px-6 pb-8 sm:px-10">
                        <button type="button" disabled={step === 0 || processing} onClick={back} className="flex items-center gap-2 rounded-full px-4 py-2.5 text-sm text-muted-foreground transition hover:bg-muted disabled:invisible">
                            <ArrowLeft className="size-4 rtl:rotate-180" />{t('Back')}
                        </button>
                        {last ? (
                            <button type="button" disabled={processing} onClick={submit} className="flex items-center gap-2 rounded-full bg-primary px-7 py-3 text-sm font-semibold text-primary-foreground shadow-lg shadow-primary/25 transition hover:opacity-90 disabled:opacity-70">
                                {processing ? <><Loader2 className="size-4 animate-spin" />{t('Setting up your workspace...')}</> : <>{editing ? t('Save changes') : t('Finish setup')}<Check className="size-4" /></>}
                            </button>
                        ) : (
                            <button type="button" disabled={!canNext} onClick={next} className="flex items-center gap-2 rounded-full bg-primary px-7 py-3 text-sm font-semibold text-primary-foreground shadow-lg shadow-primary/25 transition hover:opacity-90 disabled:opacity-40">
                                {t('Continue')}<ArrowRight className="size-4 rtl:rotate-180" />
                            </button>
                        )}
                    </footer>
                </div>
            </div>
        </>
    );
}
