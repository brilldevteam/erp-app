import { Head, Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ChevronRight, Clock, LayoutGrid, Search } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { useWorkspace, useWorkspaceMode } from '@/hooks/use-workspace';
import { toneClasses } from '@/utils/workspace/modules';
import { openPalette } from '@/components/workspace/workspace-nav';

export default function WorkspaceHome() {
    const { t } = useTranslation();
    const { auth } = usePage<{ auth: { user: { name: string } } }>().props;
    const { modules, visibleModules, recent } = useWorkspace();
    const { mode, eligible, setMode } = useWorkspaceMode();

    const byId = new Map(modules.map(module => [module.id, module]));
    const hour = new Date().getHours();
    const greeting = hour < 12 ? t('Good morning') : hour < 18 ? t('Good afternoon') : t('Good evening');

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('Home') }]} hideBreadcrumbs={false}>
            <Head title={t('Home')} />
            <div className="mx-auto max-w-[1600px] space-y-6 pb-8">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold text-slate-950 dark:text-white">{greeting}, {auth.user.name.split(' ')[0]}</h1>
                        <p className="mt-1 text-sm text-muted-foreground">{t('Open an app to see only its pages. Press Ctrl K to jump to any page.')}</p>
                    </div>
                    <Button variant="outline" onClick={openPalette}><Search className="mr-2 h-4 w-4" />{t('Search pages')}<kbd className="ml-3 rounded border px-1.5 text-[10px] font-semibold text-muted-foreground">Ctrl K</kbd></Button>
                </div>

                {eligible && mode === 'classic' && (
                    <Card className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-primary/30 bg-primary/5 p-4">
                        <div className="text-sm">
                            <p className="font-semibold">{t('Try the new workspace menu')}</p>
                            <p className="text-muted-foreground">{t('The sidebar then shows only the app you are in. You can switch back at any time.')}</p>
                        </div>
                        <Button onClick={() => setMode('workspace')}>{t('Use the workspace menu')}</Button>
                    </Card>
                )}

                <div className="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <section>
                        <h2 className="mb-3 text-xs font-semibold uppercase tracking-[0.08em] text-muted-foreground">{t('Apps')}</h2>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {visibleModules.map(module => {
                                const Icon = module.icon;
                                return (
                                    <Link key={module.id} href={module.href} className="group flex flex-col gap-3 rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30 transition-colors hover:border-primary hover:shadow-md">
                                        <span className={`flex h-10 w-10 items-center justify-center rounded-xl ${toneClasses[module.tone]}`}><Icon className="h-5 w-5" /></span>
                                        <div className="min-w-0">
                                            <p className="font-semibold text-slate-900 group-hover:text-primary dark:text-white">{module.name}</p>
                                            <p className="mt-0.5 text-[13px] text-muted-foreground">{module.blurb}</p>
                                        </div>
                                        <p className="mt-auto text-xs text-muted-foreground">{module.pages.length} {t('pages')}</p>
                                    </Link>
                                );
                            })}
                        </div>
                        {visibleModules.length === 0 && <p className="text-sm text-muted-foreground">{t('No apps are available for your role yet.')}</p>}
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
                                            <ChevronRight className="h-4 w-4 text-muted-foreground" />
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
            </div>
        </AuthenticatedLayout>
    );
}
