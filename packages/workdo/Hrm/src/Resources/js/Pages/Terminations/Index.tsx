import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, CalendarClock, CalendarDays, Check, CheckCircle2, ChevronDown, Clock3, Edit3, Eye, Filter, LoaderCircle, Paperclip, Plus, Search, Trash2, UserX, X } from 'lucide-react';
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
import EditTermination from './Edit';
import View from './View';
import { Termination, TerminationModalState } from './types';
import { formatDate, getImagePath } from '@/utils/helpers';

const views = [['', 'All terminations'], ['pending', 'Pending'], ['approved', 'Approved'], ['rejected', 'Rejected']];
const sorts = [['created_at', 'Date added'], ['termination_date', 'Termination date'], ['notice_date', 'Notice date']];
const filterKeys = ['employee_id', 'termination_type_id'];
const statusTone: Record<string, [string, string]> = {
    pending: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    approved: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    rejected: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
};

// Dates come as plain "YYYY-MM-DD"; read them as a local calendar day.
function day(value?: string | null) {
    const raw = String(value || '');
    const plain = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    const parsed = plain ? new Date(Number(plain[1]), Number(plain[2]) - 1, Number(plain[3])) : new Date(raw);
    if (!raw || Number.isNaN(parsed.getTime())) return null;
    return new Date(parsed.getFullYear(), parsed.getMonth(), parsed.getDate());
}

export default function Index() {
    const { t } = useTranslation();
    const { terminations, auth, users = [], terminationtypes = [], summary } = usePage<any>().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.name || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key] && filters[key] !== 'all').length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [modalState, setModalState] = useState<TerminationModalState>({ isOpen: false, mode: '', data: null });
    const [viewingItem, setViewingItem] = useState<Termination | null>(null);

    useFlashMessages();
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.terminations.destroy', defaultMessage: t('Are you sure you want to delete this termination?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const rows = (terminations?.data || []) as any[];
    const terminationTotal = Number(summary?.total ?? terminations?.total ?? 0);
    const activeView = filters.status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || (filters.sort ? 'asc' : 'desc');
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.terminations.index'), { ...filters, name: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ employee_id: '', termination_type_id: '', page: 1 });
    const openModal = (mode: 'add' | 'edit', data: Termination | null = null) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });
    const openView = (termination: Termination) => { if (can('view-terminations')) setViewingItem(termination); };
    const updateStatus = (id: number, status: 'approved' | 'rejected') => router.put(route('hrm.terminations.update-status', id), { status }, { preserveScroll: true });

    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const countdown = (value?: string | null) => {
        const last = day(value);
        if (!last) return '';
        const days = Math.round((last.getTime() - today.getTime()) / 86400000);
        if (days === 0) return t('Last day is today');
        if (days === 1) return t('Tomorrow');
        if (days > 1) return `${t('In')} ${days} ${t('days')}`;
        return days === -1 ? t('Left yesterday') : `${t('Left')} ${-days} ${t('days ago')}`;
    };

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.name || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.terminations.index'), { ...filters, name: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['terminations'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Terminations') }]}
            pageTitle={t('Terminations')}
            pageActions={can('create-terminations') ? <Button size="sm" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New termination')}</Button> : undefined}
        >
            <Head title={t('Terminations')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Termination summary')} cards={[
                    { label: t('Terminations'), value: terminationTotal, icon: UserX, tone: 'blue', show: terminationTotal > 0 },
                    { label: t('Waiting for approval'), value: summary?.pending ?? 0, icon: Clock3, tone: 'amber', highlight: true, show: (summary?.pending ?? 0) > 0 },
                    { label: t('Leaving within 30 days'), value: summary?.leaving_soon ?? 0, icon: CalendarClock, tone: 'rose', highlight: true, show: (summary?.leaving_soon ?? 0) > 0 },
                    { label: t('Approved this year'), value: summary?.approved_this_year ?? 0, icon: CheckCircle2, tone: 'emerald', show: (summary?.approved_this_year ?? 0) > 0 },
                ]} />

                <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                    <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                        <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                            <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                            <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search terminations by employee name')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                            {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                        </form>
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort terminations')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-52">{sorts.map(([value, label]) => <option key={value} value={value}>{t(`Sort: ${label}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                            <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                            <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                        </div>
                    </div>
                    <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Termination views')}>{views.map(([value, label]) => <button key={label} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}</div>
                    {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                        {can('manage-employees') && <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Employee')}</span><select value={filters.employee_id && filters.employee_id !== 'all' ? filters.employee_id : ''} onChange={e => navigate({ employee_id: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{t('Any employee')}</option>{users.map((user: any) => <option key={user.id} value={String(user.id)}>{user.name}</option>)}</select></label>}
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Termination type')}</span><select value={filters.termination_type_id || ''} onChange={e => navigate({ termination_type_id: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{t('Any type')}</option>{terminationtypes.map((type: any) => <option key={type.id} value={String(type.id)}>{type.termination_type}</option>)}</select></label>
                        <div className="hidden lg:block" />
                        <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                    </div>}
                </CardContent></Card>

                <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.1fr)_minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,.9fr)_200px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Employee')}</span><span>{t('Type & reason')}</span><span>{t('Notice → last day')}</span><span>{t('Status')}</span><span /></div>
                    <div className="divide-y">
                        {rows.map(row => {
                            const name = row.employee?.name || '-';
                            const status = row.status || 'pending';
                            const pending = status === 'pending';
                            const tone = statusTone[status] || statusTone.pending;
                            return <div key={row.id} role="button" tabIndex={0} onClick={() => openView(row)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openView(row); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,.9fr)_200px] xl:items-center xl:px-6 xl:py-4 ${can('view-terminations') ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-sm font-semibold text-blue-700 dark:text-blue-300">{name.charAt(0).toUpperCase()}</span><div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary">{name}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{t('Added')} {row.created_at ? formatDate(row.created_at) : '-'}</p></div></div>
                                <div className="min-w-0 text-sm"><p className="truncate font-medium text-slate-700 dark:text-slate-300">{row.termination_type?.termination_type || t('No type')}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400" title={row.reason || ''}>{row.reason || t('No reason given')}</p></div>
                                <div className="min-w-0 text-sm">
                                    <p className="flex items-start gap-2 text-slate-700 dark:text-slate-300"><CalendarDays className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span><span className="whitespace-nowrap">{row.notice_date ? formatDate(row.notice_date) : '-'}</span> → <span className="whitespace-nowrap font-medium">{row.termination_date ? formatDate(row.termination_date) : '-'}</span></span></p>
                                    {row.termination_date && status !== 'rejected' && <p className="mt-0.5 pl-[22px] text-xs text-slate-500 dark:text-slate-400">{countdown(row.termination_date)}</p>}
                                </div>
                                <div className="min-w-0"><span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{t(status.charAt(0).toUpperCase() + status.slice(1))}</span>{row.approved_by?.name && status === 'approved' && <p className="mt-1 truncate text-xs text-slate-500 dark:text-slate-400">{t('by')} {row.approved_by.name}</p>}</div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                    {can('manage-termination-status') && pending && <>
                                        <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-950/40" title={t('Approve')} aria-label={t('Approve termination')} onClick={() => updateStatus(row.id, 'approved')}><Check className="h-4 w-4 text-emerald-600 dark:text-emerald-300" /></Button>
                                        <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Reject')} aria-label={t('Reject termination')} onClick={() => updateStatus(row.id, 'rejected')}><X className="h-4 w-4 text-rose-500" /></Button>
                                    </>}
                                    {row.document && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Document')} aria-label={t('Open document')} asChild><a href={getImagePath(row.document)} target="_blank" rel="noopener noreferrer"><Paperclip className="h-4 w-4" /></a></Button>}
                                    {can('edit-terminations') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit termination')} onClick={() => openModal('edit', row)}><Edit3 className="h-4 w-4" /></Button>}
                                    {can('delete-terminations') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete termination')} onClick={() => openDeleteDialog(row.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                    {can('view-terminations') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View termination')} onClick={() => openView(row)}><Eye className="h-4 w-4" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><UserX className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No terminations found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or add a new termination.')}</p>{can('create-terminations') && <Button size="sm" className="mt-4" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New termination')}</Button>}</div>}
                    </div>
                    {(terminations?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={terminations} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && <Create onSuccess={closeModal} />}
                {modalState.mode === 'edit' && modalState.data && <EditTermination termination={modalState.data} onSuccess={closeModal} />}
            </Dialog>
            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View termination={viewingItem} />}
            </Dialog>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Termination')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
