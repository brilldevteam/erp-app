import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, CalendarDays, CheckCheck, CheckCircle2, ChevronDown, Clock3, Download, Edit3, Eye, FileSignature, FileText, Filter, LoaderCircle, Plus, Search, Trash2, Users, X } from 'lucide-react';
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
import EditAcknowledgment from './Edit';
import View from './View';
import { Acknowledgment, AcknowledgmentModalState } from './types';
import { formatDate, getImagePath } from '@/utils/helpers';

const views = [['', 'All acknowledgments'], ['pending', 'Pending'], ['acknowledged', 'Acknowledged']];
const sorts = [['created_at', 'Date added'], ['acknowledged_at', 'Acknowledged date']];
const filterKeys = ['employee_id', 'document_id'];
const statusTone: Record<string, [string, string]> = {
    pending: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    acknowledged: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
};

export default function Index() {
    const { t } = useTranslation();
    const { acknowledgments, auth, users = [], hrmdocuments = [], summary } = usePage<any>().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.acknowledgment_note || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [modalState, setModalState] = useState<AcknowledgmentModalState>({ isOpen: false, mode: '', data: null });
    const [viewingItem, setViewingItem] = useState<Acknowledgment | null>(null);

    useFlashMessages();
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.acknowledgments.destroy', defaultMessage: t('Are you sure you want to delete this acknowledgment?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const rows = (acknowledgments?.data || []) as any[];
    const acknowledgmentTotal = Number(summary?.total ?? acknowledgments?.total ?? 0);
    const activeView = filters.status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || (filters.sort ? 'asc' : 'desc');
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.acknowledgments.index'), { ...filters, acknowledgment_note: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ employee_id: '', document_id: '', page: 1 });
    const openModal = (mode: 'add' | 'edit', data: Acknowledgment | null = null) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });
    const openView = (item: Acknowledgment) => { if (can('view-acknowledgments')) setViewingItem(item); };
    const markAcknowledged = (id: number) => router.put(route('hrm.acknowledgments.update-status', id), { status: 'acknowledged' }, { preserveScroll: true });

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.acknowledgment_note || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.acknowledgments.index'), { ...filters, acknowledgment_note: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['acknowledgments'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const select = (key: string, label: string, options: Array<[string, string]>, anyLabel: string) => (
        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{label}</span><select value={filters[key] || ''} onChange={e => navigate({ [key]: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{anyLabel}</option>{options.map(([value, text]) => <option key={value} value={value}>{text}</option>)}</select></label>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Acknowledgments') }]}
            pageTitle={t('Acknowledgments')}
            pageActions={can('create-acknowledgments') ? <Button size="sm" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New acknowledgment')}</Button> : undefined}
        >
            <Head title={t('Acknowledgments')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Acknowledgment summary')} cards={[
                    { label: t('Acknowledgments'), value: acknowledgmentTotal, icon: FileSignature, tone: 'blue', show: acknowledgmentTotal > 0 },
                    { label: t('Waiting for employee'), value: summary?.pending ?? 0, icon: Clock3, tone: 'amber', highlight: true, show: (summary?.pending ?? 0) > 0 },
                    { label: t('Acknowledged'), value: summary?.acknowledged ?? 0, icon: CheckCircle2, tone: 'emerald', show: (summary?.acknowledged ?? 0) > 0 },
                    { label: t('Employees asked'), value: summary?.employees ?? 0, icon: Users, tone: 'violet', show: (summary?.employees ?? 0) > 0 },
                ]} />

                <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                    <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                        <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                            <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                            <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search by employee, document or note')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                            {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                        </form>
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort acknowledgments')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-52">{sorts.map(([value, label]) => <option key={value} value={value}>{t(`Sort: ${label}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                            <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                            <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                        </div>
                    </div>
                    <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Acknowledgment views')}>{views.map(([value, label]) => <button key={label} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}</div>
                    {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                        {can('manage-employees') && select('employee_id', t('Employee'), users.map((user: any) => [String(user.id), user.name]), t('Any employee'))}
                        {select('document_id', t('Document'), hrmdocuments.map((doc: any) => [String(doc.id), doc.title]), t('Any document'))}
                        <div className="hidden lg:block" />
                        <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                    </div>}
                </CardContent></Card>

                <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.1fr)_minmax(0,1.5fr)_112px_minmax(0,.9fr)_168px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Employee')}</span><span>{t('Document')}</span><span>{t('Asked on')}</span><span>{t('Status')}</span><span /></div>
                    <div className="divide-y">
                        {rows.map(row => {
                            const name = row.employee?.name || '-';
                            const status = row.status === 'acknowledged' ? 'acknowledged' : 'pending';
                            const tone = statusTone[status];
                            const fileUrl = row.document?.document ? getImagePath(row.document.document) : '';
                            return <div key={row.id} role="button" tabIndex={0} onClick={() => openView(row)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openView(row); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1.5fr)_112px_minmax(0,.9fr)_168px] xl:items-center xl:px-6 xl:py-4 ${can('view-acknowledgments') ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-sm font-semibold text-blue-700 dark:text-blue-300">{name.charAt(0).toUpperCase()}</span><div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary">{name}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400" title={row.assigned_by?.name || ''}>{t('Asked by')} {row.assigned_by?.name || '-'}</p></div></div>
                                <div className="flex min-w-0 items-center gap-2.5"><span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 dark:bg-white/5 text-slate-500 dark:text-slate-400"><FileText className="h-4 w-4" /></span><div className="min-w-0"><p className="line-clamp-2 break-words text-sm font-medium text-slate-700 dark:text-slate-300" title={row.document?.title || ''}>{row.document?.title || t('Document removed')}</p>{row.acknowledgment_note && <p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400" title={row.acknowledgment_note}>{row.acknowledgment_note}</p>}</div></div>
                                <div className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="whitespace-nowrap">{row.created_at ? formatDate(row.created_at) : '-'}</span></div>
                                <div className="min-w-0"><span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{status === 'acknowledged' ? t('Acknowledged') : t('Pending')}</span>{status === 'acknowledged' && row.acknowledged_at && <p className="mt-1 truncate text-xs text-slate-500 dark:text-slate-400">{t('on')} {formatDate(row.acknowledged_at)}</p>}</div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                    {can('manage-acknowledgment-status') && status === 'pending' && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-950/40" title={t('Mark as acknowledged')} aria-label={t('Mark as acknowledged')} onClick={() => markAcknowledged(row.id)}><CheckCheck className="h-4 w-4 text-emerald-600 dark:text-emerald-300" /></Button>}
                                    {fileUrl && can('download-acknowledgment') && status === 'acknowledged' && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Download')} aria-label={t('Download document')} asChild><a href={fileUrl} download><Download className="h-4 w-4" /></a></Button>}
                                    {can('edit-acknowledgments') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit acknowledgment')} onClick={() => openModal('edit', row)}><Edit3 className="h-4 w-4" /></Button>}
                                    {can('delete-acknowledgments') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete acknowledgment')} onClick={() => openDeleteDialog(row.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                    {can('view-acknowledgments') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View acknowledgment')} onClick={() => openView(row)}><Eye className="h-4 w-4" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><FileSignature className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No acknowledgments found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or ask an employee to acknowledge a document.')}</p>{can('create-acknowledgments') && <Button size="sm" className="mt-4" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New acknowledgment')}</Button>}</div>}
                    </div>
                    {(acknowledgments?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={acknowledgments} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && <Create onSuccess={closeModal} />}
                {modalState.mode === 'edit' && modalState.data && <EditAcknowledgment acknowledgment={modalState.data} onSuccess={closeModal} />}
            </Dialog>
            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View acknowledgment={viewingItem} />}
            </Dialog>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Acknowledgment')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
