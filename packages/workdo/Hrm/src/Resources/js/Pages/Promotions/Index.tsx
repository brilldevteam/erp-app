import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, CalendarDays, Check, CheckCircle2, ChevronDown, Clock3, Edit3, Eye, Filter, LoaderCircle, Paperclip, Plus, Search, Trash2, TrendingUp, Users, X } from 'lucide-react';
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
import EditPromotion from './Edit';
import View from './View';
import { Promotion, PromotionModalState } from './types';
import { formatDate, getImagePath } from '@/utils/helpers';

const views = [['', 'All promotions'], ['pending', 'Pending'], ['approved', 'Approved'], ['rejected', 'Rejected']];
const sorts = [['created_at', 'Date added'], ['effective_date', 'Effective date']];
const filterKeys = ['employee_id', 'previous_branch_id', 'current_branch_id'];
const statusTone: Record<string, [string, string]> = {
    pending: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    approved: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    rejected: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
};

// Two clear lines: "FROM  Barista · Charger Cafe · Kitchen" and "TO  Shift Supervisor · Paws Cafe · Front of House".
function FromTo({ from, to, fromLabel, toLabel }: { from: Array<string | null | undefined>; to: Array<string | null | undefined>; fromLabel: string; toLabel: string }) {
    const fromText = from.filter(Boolean).join(' · ') || '—';
    const toText = to.filter(Boolean).join(' · ') || '—';
    return <div className="min-w-0 space-y-1 text-sm">
        <p className="flex min-w-0 items-start gap-2" title={fromText}><span className="mt-[3px] w-9 shrink-0 text-[10px] font-semibold uppercase tracking-wider text-slate-400">{fromLabel}</span><span className="line-clamp-2 break-words text-slate-600 dark:text-slate-300">{fromText}</span></p>
        <p className="flex min-w-0 items-start gap-2" title={toText}><span className="mt-[3px] w-9 shrink-0 text-[10px] font-semibold uppercase tracking-wider text-slate-400">{toLabel}</span><span className="line-clamp-2 break-words font-medium text-primary">{toText}</span></p>
    </div>;
}

export default function Index() {
    const { t } = useTranslation();
    const { promotions, auth, employees = [], branches = [], summary } = usePage<any>().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.name || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [modalState, setModalState] = useState<PromotionModalState>({ isOpen: false, mode: '', data: null });
    const [viewingItem, setViewingItem] = useState<Promotion | null>(null);

    useFlashMessages();
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.promotions.destroy', defaultMessage: t('Are you sure you want to delete this promotion?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const rows = (promotions?.data || []) as any[];
    const promotionTotal = Number(summary?.total ?? promotions?.total ?? 0);
    const activeView = filters.status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || (filters.sort ? 'asc' : 'desc');
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.promotions.index'), { ...filters, name: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ employee_id: '', previous_branch_id: '', current_branch_id: '', page: 1 });
    const openModal = (mode: 'add' | 'edit', data: Promotion | null = null) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });
    const openView = (promotion: Promotion) => { if (can('view-promotions')) setViewingItem(promotion); };
    const updateStatus = (id: number, status: 'approved' | 'rejected') => router.put(route('hrm.promotions.update-status', id), { status }, { preserveScroll: true });

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.name || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.promotions.index'), { ...filters, name: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['promotions'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const branchSelect = (key: string, label: string, anyLabel: string) => (
        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{label}</span><select value={filters[key] || ''} onChange={e => navigate({ [key]: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{anyLabel}</option>{branches.map((branch: any) => <option key={branch.id} value={String(branch.id)}>{branch.branch_name}</option>)}</select></label>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Promotions') }]}
            pageTitle={t('Promotions')}
            pageActions={can('create-promotions') ? <Button size="sm" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New promotion')}</Button> : undefined}
        >
            <Head title={t('Promotions')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Promotion summary')} cards={[
                    { label: t('Promotions'), value: promotionTotal, icon: TrendingUp, tone: 'blue', show: promotionTotal > 0 },
                    { label: t('Waiting for approval'), value: summary?.pending ?? 0, icon: Clock3, tone: 'amber', highlight: true, show: (summary?.pending ?? 0) > 0 },
                    { label: t('Approved this year'), value: summary?.approved_this_year ?? 0, icon: CheckCircle2, tone: 'emerald', show: (summary?.approved_this_year ?? 0) > 0 },
                    { label: t('Employees promoted'), value: summary?.employees_promoted ?? 0, icon: Users, tone: 'violet', show: (summary?.employees_promoted ?? 0) > 0 },
                ]} />

                <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                    <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                        <form onSubmit={e => { e.preventDefault(); navigate({ name: search.trim(), page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                            <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                            <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search promotions by employee name')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                            {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                        </form>
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort promotions')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, label]) => <option key={value} value={value}>{t(`Sort: ${label}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                            <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                            <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                        </div>
                    </div>
                    <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Promotion views')}>{views.map(([value, label]) => <button key={label} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}</div>
                    {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Employee')}</span><select value={filters.employee_id || ''} onChange={e => navigate({ employee_id: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{t('Any employee')}</option>{employees.map((employee: any) => <option key={employee.id} value={String(employee.id)}>{employee.name}</option>)}</select></label>
                        {branchSelect('previous_branch_id', t('From branch'), t('Any branch'))}
                        {branchSelect('current_branch_id', t('To branch'), t('Any branch'))}
                        <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                    </div>}
                </CardContent></Card>

                <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.1fr)_minmax(0,1.8fr)_minmax(0,.7fr)_minmax(0,.9fr)_200px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Employee')}</span><span>{t('Promotion (from → to)')}</span><span>{t('Effective date')}</span><span>{t('Status')}</span><span /></div>
                    <div className="divide-y">
                        {rows.map(row => {
                            const name = row.employee?.name || '-';
                            const status = row.status || 'pending';
                            const pending = status === 'pending';
                            return <div key={row.id} role="button" tabIndex={0} onClick={() => openView(row)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openView(row); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1.8fr)_minmax(0,.7fr)_minmax(0,.9fr)_200px] xl:items-center xl:px-6 xl:py-4 ${can('view-promotions') ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-sm font-semibold text-blue-700 dark:text-blue-300">{name.charAt(0).toUpperCase()}</span><div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary">{name}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{t('Added')} {row.created_at ? formatDate(row.created_at) : '-'}</p></div></div>
                                <FromTo fromLabel={t('From')} toLabel={t('To')} from={[row.previous_designation?.designation_name, row.previous_branch?.branch_name, row.previous_department?.department_name]} to={[row.current_designation?.designation_name, row.current_branch?.branch_name, row.current_department?.department_name]} />
                                <div className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="whitespace-nowrap">{row.effective_date ? formatDate(row.effective_date) : '-'}</span></div>
                                <div className="min-w-0"><span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${(statusTone[status] || statusTone.pending)[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${(statusTone[status] || statusTone.pending)[1]}`} />{t(status.charAt(0).toUpperCase() + status.slice(1))}</span>{row.approved_by?.name && !pending && <p className="mt-1 truncate text-xs text-slate-500 dark:text-slate-400">{t('by')} {row.approved_by.name}</p>}</div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                    {can('manage-promotions-status') && pending && <>
                                        <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-950/40" title={t('Approve')} aria-label={t('Approve promotion')} onClick={() => updateStatus(row.id, 'approved')}><Check className="h-4 w-4 text-emerald-600 dark:text-emerald-300" /></Button>
                                        <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Reject')} aria-label={t('Reject promotion')} onClick={() => updateStatus(row.id, 'rejected')}><X className="h-4 w-4 text-rose-500" /></Button>
                                    </>}
                                    {row.document && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Document')} aria-label={t('Open document')} asChild><a href={getImagePath(row.document)} target="_blank" rel="noopener noreferrer"><Paperclip className="h-4 w-4" /></a></Button>}
                                    {can('edit-promotions') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit promotion')} onClick={() => openModal('edit', row)}><Edit3 className="h-4 w-4" /></Button>}
                                    {can('delete-promotions') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete promotion')} onClick={() => openDeleteDialog(row.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                    {can('view-promotions') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View promotion')} onClick={() => openView(row)}><Eye className="h-4 w-4" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><TrendingUp className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No promotions found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or add a new promotion.')}</p>{can('create-promotions') && <Button size="sm" className="mt-4" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New promotion')}</Button>}</div>}
                    </div>
                    {(promotions?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={promotions} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && <Create onSuccess={closeModal} />}
                {modalState.mode === 'edit' && modalState.data && <EditPromotion promotion={modalState.data} onSuccess={closeModal} />}
            </Dialog>
            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View promotion={viewingItem} />}
            </Dialog>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Promotion')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
