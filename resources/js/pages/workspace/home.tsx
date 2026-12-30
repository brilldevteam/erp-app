import { useEffect, useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, ChevronRight, Clock, LayoutGrid, Receipt, Search, Sparkles, Store, Wallet, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import SummaryCards, { type SummaryCard } from '@/components/summary-cards';
import { formatCurrency } from '@/utils/helpers';
import { useWorkspace, useWorkspaceMode, visitWhenReady } from '@/hooks/use-workspace';
import { toneClasses } from '@/utils/workspace/modules';
import { openPalette } from '@/components/workspace/workspace-nav';
import CompanyMenuDefaultPicker, { CompanyMenuDefaultText } from '@/components/workspace/company-menu-default';

interface AttentionItem { key: string; app: string; label: string; count: number; href: string; tone: 'amber' | 'rose' | 'blue' }
interface Figure { key: string; label: string; value: number; kind: 'money' | 'number'; href: string }

const figureStyle: Record<string, { icon: SummaryCard['icon']; tone: SummaryCard['tone'] }> = {
    'pos-today': { icon: Store, tone: 'violet' },
    'invoiced-month': { icon: Receipt, tone: 'blue' },
    'owed-to-us': { icon: Wallet, tone: 'emerald' },
    'we-owe': { icon: Wallet, tone: 'amber' },
};

const HINT_KEY = 'wazely-workspace-hint-seen';

// Home lists the apps in this order, so related apps sit together. Apps not listed follow at the end.
const APP_ORDER = ['sales', 'purchases', 'inventory', 'pos', 'banking', 'accounting', 'reports', 'hr', 'crm', 'projects', 'appointments', 'admin', 'tools'];

const attentionDot = { amber: 'bg-amber-500', rose: 'bg-rose-500', blue: 'bg-blue-500' } as const;

export default function WorkspaceHome({ attention = [], figures = [] }: { attention?: AttentionItem[]; figures?: Figure[] }) {
    const { t } = useTranslation();
    const { auth } = usePage<{ auth: { user: { name: string } } }>().props;
    const { modules, visibleModules, recent } = useWorkspace();
    const { mode, eligible, setMode, canManageDefault } = useWorkspaceMode();
    const rank = (id: string) => { const i = APP_ORDER.indexOf(id); return i === -1 ? APP_ORDER.length : i; };
    const orderedApps = [...visibleModules].sort((x, y) => rank(x.id) - rank(y.id));

    // First-run hint: shown once per browser, in the workspace menu only.
    const [hintSeen, setHintSeen] = useState(() => {
        try {
            return window.localStorage.getItem(HINT_KEY) === '1';
        } catch {
            return true;
        }
    });
    const dismissHint = () => {
        setHintSeen(true);
        try {
            window.localStorage.setItem(HINT_KEY, '1');
        } catch {
            // best effort only
        }
    };

    // Signing in lands here (`landing=1`) when the company default is the workspace. A person who chose the classic menu
    // themselves (kept in their browser) is sent on to the classic dashboard.
    const arrivedBySignIn = typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('landing') === '1';
    const backToClassic = eligible && arrivedBySignIn && mode === 'classic';
    // This is only the fallback: the server normally sends such a person straight to the classic dashboard (it sees their
    // choice in a cookie). On a fresh page load Inertia has not registered the page yet when this first runs, so an Inertia
    // visit would carry no page version and the server would answer 409 and reload anyway; a plain replace is the honest way.
    useEffect(() => {
        if (backToClassic) window.location.replace(route('dashboard', { classic: 1 }));
    }, [backToClassic]);

    const byId = new Map(modules.map(module => [module.id, module]));

    // Someone who can only use one app has nothing to choose from, so when they sign in they land in that app.
    // Only the sign-in landing does this; opening Home yourself always shows Home.
    const onlyApp = eligible && mode === 'workspace' && arrivedBySignIn && visibleModules.length === 1 ? visibleModules[0] : null;
    useEffect(() => {
        if (onlyApp) return visitWhenReady(onlyApp.href);
    }, [onlyApp?.href]);

    const hour = new Date().getHours();
    const greeting = hour < 12 ? t('Good morning') : hour < 18 ? t('Good afternoon') : t('Good evening');

    // Someone who chose the classic menu is only passing through: show a short line, not the whole Home page, until the classic dashboard opens.
    if (backToClassic) {
        return (
            <AuthenticatedLayout breadcrumbs={[]} hideBreadcrumbs={false}>
                <Head title={t('Home')} />
                <p className="text-sm text-muted-foreground" role="status">{t('Opening the classic dashboard...')}</p>
            </AuthenticatedLayout>
        );
    }

    return (
        <AuthenticatedLayout breadcrumbs={[]} hideBreadcrumbs={false}>
            <Head title={t('Home')} />
            <div className="mx-auto max-w-[1600px] space-y-6 pb-8">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold text-slate-950 dark:text-white">{greeting}, {auth.user.name.split(' ')[0]}</h1>
                        <p className="mt-1 text-sm text-muted-foreground">{t('Open an app to see only its pages. Press Ctrl K to jump to any page.')}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" asChild>
                            <Link href={route('whats-new')}><Sparkles className="me-2 h-4 w-4 text-primary" />{t("What's new")}</Link>
                        </Button>
                        <Button variant="outline" onClick={openPalette}><Search className="me-2 h-4 w-4" />{t('Search pages')}<kbd className="ms-3 rounded border px-1.5 text-[10px] font-semibold text-muted-foreground">Ctrl K</kbd></Button>
                    </div>
                </div>

                {eligible && mode === 'workspace' && !hintSeen && (
                    <Card className="relative rounded-2xl border-primary/30 bg-primary/5 p-4 pe-12" role="note">
                        <button type="button" onClick={dismissHint} aria-label={t('Dismiss')} className="absolute end-3 top-3 rounded-md p-1 text-muted-foreground hover:bg-primary/10 hover:text-foreground">
                            <X className="h-4 w-4" />
                        </button>
                        <p className="text-sm font-semibold">{t('What changed')}</p>
                        <ul className="mt-1 list-disc space-y-0.5 ps-5 text-sm text-muted-foreground">
                            <li>{t('The sidebar now shows only the app you are in. Open another app from Home or from the app button at the top.')}</li>
                            <li>{t('Press Ctrl K to jump to any page by name.')}</li>
                            <li>{t('Nothing was removed. You can go back with "Use the classic menu" at the bottom of the sidebar.')}</li>
                            <li>{t('If something is hard to find, tell your manager the page name and what you expected. Nothing is sent from this screen.')}</li>
                        </ul>
                        <Button size="sm" variant="outline" className="mt-3" onClick={dismissHint}>{t('Got it')}</Button>
                    </Card>
                )}

                {onlyApp && <p className="text-sm text-muted-foreground">{t('Opening')} {onlyApp.name}...</p>}

                {eligible && mode === 'classic' && (
                    <Card className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-primary/30 bg-primary/5 p-4">
                        <div className="text-sm">
                            <p className="font-semibold">{t('Try the new workspace menu')}</p>
                            <p className="text-muted-foreground">{t('The sidebar then shows only the app you are in. You can switch back at any time.')}</p>
                        </div>
                        <Button onClick={() => setMode('workspace')}>{t('Use the workspace menu')}</Button>
                    </Card>
                )}

                <section>
                    <h2 className="mb-3 text-xs font-semibold uppercase tracking-[0.08em] text-muted-foreground">{t('Apps')}</h2>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        {orderedApps.map(module => {
                            const Icon = module.icon;
                            return (
                                <Link key={module.id} href={module.href} className="group flex flex-col rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30 transition-all hover:-translate-y-px hover:border-primary/60 hover:shadow-md active:translate-y-0">
                                    <div className="flex items-start gap-3">
                                        <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ${toneClasses[module.tone]}`}><Icon className="h-5 w-5" /></span>
                                        <div className="min-w-0 flex-1">
                                            <p className="break-words font-semibold leading-tight text-slate-900 group-hover:text-primary dark:text-white">{module.name}</p>
                                            <p className="mt-1 text-[13px] leading-snug text-muted-foreground">{module.blurb}</p>
                                        </div>
                                        <span className="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium tabular-nums text-slate-600 dark:bg-slate-800 dark:text-slate-300">{module.pages.length}</span>
                                    </div>
                                    {module.sections.length > 0 && (
                                        <div className="mt-3 flex flex-wrap gap-1.5 border-t pt-3">
                                            {module.sections.slice(0, 4).map(section => (
                                                <span key={section.label} className="rounded-md bg-slate-50 px-2 py-0.5 text-[11px] text-slate-600 dark:bg-slate-900 dark:text-slate-400">{section.label}</span>
                                            ))}
                                            {module.sections.length > 4 && <span className="px-1 py-0.5 text-[11px] text-muted-foreground">+{module.sections.length - 4}</span>}
                                        </div>
                                    )}
                                </Link>
                            );
                        })}
                    </div>
                    {visibleModules.length === 0 && <p className="text-sm text-muted-foreground">{t('No apps are available for your role yet.')}</p>}
                </section>

                <div className="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <section className="space-y-6">
                        {attention.length > 0 && (
                            <div>
                                <h2 className="mb-3 flex items-center gap-1.5 text-xs font-semibold uppercase tracking-[0.08em] text-muted-foreground"><AlertTriangle className="h-3.5 w-3.5" />{t('Needs your attention')}</h2>
                                <Card className="overflow-hidden rounded-2xl">
                                    <div className="divide-y">
                                        {attention.map(item => (
                                            <Link key={item.key} href={item.href} className="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-900">
                                                <span className={`h-2 w-2 shrink-0 rounded-full ${attentionDot[item.tone]}`} />
                                                <p className="min-w-0 flex-1 truncate text-sm font-medium">{t(item.label)}</p>
                                                <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold tabular-nums dark:bg-slate-800">{item.count.toLocaleString()}</span>
                                                <ChevronRight className="h-4 w-4 text-muted-foreground rtl:rotate-180" />
                                            </Link>
                                        ))}
                                    </div>
                                </Card>
                            </div>
                        )}
                    </section>

                    <aside className="space-y-6">
                        <section>
                            <h2 className="mb-3 flex items-center gap-1.5 text-xs font-semibold uppercase tracking-[0.08em] text-muted-foreground"><Clock className="h-3.5 w-3.5" />{t('Recent pages')}</h2>
                            <Card className="overflow-hidden rounded-2xl">
                                {recent.length === 0 && <p className="p-4 text-sm text-muted-foreground">{t('Pages you open will be listed here.')}</p>}
                                <div className="divide-y">
                                    {recent.slice(0, 6).map(page => (
                                        <Link key={page.href} href={page.href} className="flex items-center gap-3 px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-900">
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-sm font-medium">{page.title}</p>
                                                <p className="truncate text-xs text-muted-foreground">{byId.get(page.moduleId)?.name}</p>
                                            </div>
                                            <ChevronRight className="h-4 w-4 text-muted-foreground rtl:rotate-180" />
                                        </Link>
                                    ))}
                                </div>
                            </Card>
                        </section>
                        {eligible && mode === 'workspace' && (
                            <p className="flex items-center gap-2 text-xs text-muted-foreground">
                                <LayoutGrid className="h-3.5 w-3.5" />{t('You are using the workspace menu.')}
                                <button type="button" className="font-medium text-primary hover:underline" onClick={() => setMode('classic')}>{t('Use the classic menu')}</button>
                            </p>
                        )}
                    </aside>
                </div>

                {canManageDefault && (
                    <Card className="flex flex-wrap items-center justify-between gap-3 rounded-2xl p-4">
                        <div className="min-w-0 text-sm">
                            <p className="font-semibold">{t('Menu for your company')}</p>
                            <p className="text-muted-foreground"><CompanyMenuDefaultText /></p>
                        </div>
                        <CompanyMenuDefaultPicker />
                    </Card>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
