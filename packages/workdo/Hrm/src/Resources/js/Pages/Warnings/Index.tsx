import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertOctagon, AlertTriangle, ArrowDownAZ, ArrowUpAZ, CalendarDays, ChevronDown, Clock3, Edit3, Eye, Filter, LoaderCircle, MessageSquareReply, MessageSquareText, Paperclip, Plus, Search, Trash2, X } from 'lucide-react';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '../../Components/SummaryCards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Pagination } from '@/components/ui/pagination';
import Create from './Create';
import EditWarning from './Edit';
import WarningResponse from './Response';
import WarningView from './View';
import { Warning } from './types';
import { formatDate, getImagePath } from '@/utils/helpers';

type Mode = '' | 'add' | 'edit' | 'response' | 'view';

const views = [['', 'All warnings'], ['pending', 'Pending'], ['approved', 'Approved'], ['rejected', 'Rejected']];
const sorts = [['created_at', 'Date added'], ['warning_date', 'Warning date']];
const filterKeys = ['employee_id', 'severity', 'warning_type_id'];
const statusTone: Record<string, [string, string]> = {
    pending: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    approved: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    rejected: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
};
const severityTone: Record<string, [string, string]> = {
    Minor: ['border-sky-200 dark:border-sky-800/60 bg-sky-50/70 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300', 'bg-sky-500'],
    Moderate: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    Major: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
};
const neutral: [string, string] = ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'];

function Pill({ label, tone }: { label: string; tone: [string, string] }) {
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{label}</span>;
}

export default function Index() {
    const { t } = useTranslation();
    const { warnings, auth, users = [], warningtypes = [], summary } = usePage<any>().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.subject || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key] && filters[key] !== 'all').length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [modal, setModal] = useState<{ mode: Mode; data: Warning | null }>({ mode: '', data: null });

    useFlashMessages();
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.warnings.destroy', defaultMessage: t('Are you sure you want to delete this warning?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const rows = (warnings?.data || []) as any[];
    const warningTotal = Number(summary?.total ?? warnings?.total ?? 0);
    const activeView = filters.status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || (filters.sort ? 'asc' : 'desc');
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.warnings.index'), { ...filters, subject: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ employee_id: '', severity: '', warning_type_id: '', page: 1 });
    const open = (mode: Mode, data: Warning | null = null) => setModal({ mode, data });
    const close = () => setModal({ mode: '', data: null });
    const openView = (warning: Warning) => { if (can('view-warnings')) open('view', warning); };

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.subject || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.warnings.index'), { ...filters, subject: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['warnings'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const select = (key: string, label: string, options: Array<[string, string]>, anyLabel: string) => (
        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{label}</span><select value={filters[key] && filters[key] !== 'all' ? filters[key] : ''} onChange={e => navigate({ [key]: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{anyLabel}</option>{options.map(([value, text]) => <option key={value} value={value}>{text}</option>)}</select></label>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Warnings') }]}
            pageTitle={t('Warnings')}
            pageActions={can('create-warnings') ? <Button size="sm" onClick={() => open('add')}><Plus className="mr-2 h-4 w-4" />{t('New warning')}</Button> : undefined}
        >
            <Head title={t('Warnings')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Warning summary')} cards={[
                    { label: t('Warnings'), value: warningTotal, icon: AlertTriangle, tone: 'blue', show: warningTotal > 0 },
                    { label: t('Waiting for response'), value: summary?.pending ?? 0, icon: Clock3, tone: 'amber', highlight: true, show: (summary?.pending ?? 0) > 0 },
                    { label: t('Major warnings'), value: summary?.major ?? 0, icon: AlertOctagon, tone: 'rose', highlight: true, show: (summary?.major ?? 0) > 0 },
                    { label: t('Given this year'), value: summary?.this_year ?? 0, icon: CalendarDays, tone: 'violet', show: (summary?.this_year ?? 0) > 0 },
                ]} />

                <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                    <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                        <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                            <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                            <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search warnings by subject or employee')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                            {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                        </form>
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort warnings')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, label]) => <option key={value} value={value}>{t(`Sort: ${label}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                            <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                            <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                        </div>
                    </div>
                    <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Warning views')}>{views.map(([value, label]) => <button key={label} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}</div>
                    {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                        {can('manage-employees') && select('employee_id', t('Employee'), users.map((user: any) => [String(user.id), user.name]), t('Any employee'))}
                        {select('severity', t('Severity'), [['Minor', t('Minor')], ['Moderate', t('Moderate')], ['Major', t('Major')]], t('Any severity'))}
                        {select('warning_type_id', t('Warning type'), warningtypes.map((type: any) => [String(type.id), type.warning_type_name]), t('Any type'))}
                        <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                    </div>}
                </CardContent></Card>

                <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.2fr)_minmax(0,1.3fr)_96px_104px_minmax(0,.8fr)_168px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Employee')}</span><span>{t('Warning')}</span><span>{t('Severity')}</span><span>{t('Date')}</span><span>{t('Status')}</span><span /></div>
                    <div className="divide-y">
                        {rows.map(row => {
                            const name = row.employee?.name || '-';
                            const status = row.status || 'pending';
                            return <div key={row.id} role="button" tabIndex={0} onClick={() => openView(row)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openView(row); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1.3fr)_96px_104px_minmax(0,.8fr)_168px] xl:items-center xl:px-6 xl:py-4 ${can('view-warnings') ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-sm font-semibold text-blue-700 dark:text-blue-300">{name.charAt(0).toUpperCase()}</span><div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary">{name}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400" title={row.warning_by?.name || ''}>{t('Given by')} {row.warning_by?.name || '-'}</p></div></div>
                                <div className="min-w-0 text-sm"><p className="truncate font-medium text-slate-700 dark:text-slate-300" title={row.subject || ''}>{row.subject || t('No subject')}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{row.warning_type?.warning_type_name || t('No warning type')}</p></div>
                                <div><span className="mr-2 text-sm text-slate-500 dark:text-slate-400 xl:hidden">{t('Severity')}:</span><Pill label={t(row.severity || 'Not set')} tone={severityTone[row.severity] || neutral} /></div>
                                <div className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="whitespace-nowrap">{row.warning_date ? formatDate(row.warning_date) : '-'}</span></div>
                                <div className="min-w-0"><Pill label={t(status.charAt(0).toUpperCase() + status.slice(1))} tone={statusTone[status] || statusTone.pending} />{row.employee_response && <p className="mt-1 flex items-center gap-1 truncate text-xs text-slate-500 dark:text-slate-400" title={row.employee_response}><MessageSquareText className="h-3 w-3 shrink-0" />{t('Responded')}</p>}</div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                    {status === 'pending' && can('manage-warning-response') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Response')} aria-label={t('Record response')} onClick={() => open('response', row)}><MessageSquareReply className="h-4 w-4 text-primary" /></Button>}
                                    {row.document && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Document')} aria-label={t('Open document')} asChild><a href={getImagePath(row.document)} target="_blank" rel="noopener noreferrer"><Paperclip className="h-4 w-4" /></a></Button>}
                                    {can('edit-warnings') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit warning')} onClick={() => open('edit', row)}><Edit3 className="h-4 w-4" /></Button>}
                                    {can('delete-warnings') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete warning')} onClick={() => openDeleteDialog(row.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                    {can('view-warnings') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View warning')} onClick={() => openView(row)}><Eye className="h-4 w-4" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><AlertTriangle className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No warnings found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or add a new warning.')}</p>{can('create-warnings') && <Button size="sm" className="mt-4" onClick={() => open('add')}><Plus className="mr-2 h-4 w-4" />{t('New warning')}</Button>}</div>}
                    </div>
                    {(warnings?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={warnings} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>

            <Dialog open={modal.mode !== ''} onOpenChange={openState => { if (!openState) close(); }}>
                {modal.mode === 'add' && <Create onSuccess={close} />}
                {modal.mode === 'edit' && modal.data && <EditWarning warning={modal.data} onSuccess={close} />}
                {modal.mode === 'response' && modal.data && <WarningResponse warning={modal.data} onSuccess={close} />}
                {modal.mode === 'view' && modal.data && <WarningView warning={modal.data} onClose={close} />}
            </Dialog>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Warning')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
