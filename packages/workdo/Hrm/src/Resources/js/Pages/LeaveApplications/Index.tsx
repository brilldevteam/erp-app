import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, CalendarCheck, CalendarDays, CheckCircle2, ChevronDown, ClipboardCheck, Clock3, Edit3, Eye, FileText, Filter, LoaderCircle, Paperclip, Plus, Search, Trash2, X } from 'lucide-react';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '../../Components/SummaryCards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { TooltipProvider } from '@/components/ui/tooltip';
import { Pagination } from '@/components/ui/pagination';
import { DatePicker } from '@/components/ui/date-picker';
import Create from './Create';
import EditLeaveApplication from './Edit';
import View from './View';
import StatusUpdate from './StatusUpdate';
import { LeaveApplication, LeaveApplicationsIndexProps, LeaveApplicationModalState } from './types';
import { formatDate, getImagePath } from '@/utils/helpers';
import { usePageButtons } from '@/hooks/usePageButtons';

const views = [['', 'All applications'], ['pending', 'Pending'], ['approved', 'Approved'], ['rejected', 'Rejected']];
const sorts = [['created_at', 'Applied date'], ['start_date', 'Start date'], ['total_days', 'Days']];
const filterKeys = ['employee_id', 'leave_type_id', 'start_date', 'end_date'];
const statusTone: Record<string, [string, string]> = {
    pending: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    approved: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    rejected: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
};
const neutral: [string, string] = ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'];

function Pill({ label, tone = neutral }: { label: string; tone?: [string, string] }) {
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{label}</span>;
}

const safeColor = (value?: string) => /^#[0-9a-f]{6}$/i.test(String(value || '')) ? String(value) : '#64748b';

export default function Index() {
    const { t } = useTranslation();
    const { leaveapplications, auth, leavetypes = [], employees = [], summary } = usePage<LeaveApplicationsIndexProps>().props as any;
    const leaveTotal = Number(summary?.total ?? leaveapplications?.total ?? 0);
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.reason || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [modalState, setModalState] = useState<LeaveApplicationModalState>({ isOpen: false, mode: '', data: null });
    const [viewingItem, setViewingItem] = useState<LeaveApplication | null>(null);
    const [statusModalItem, setStatusModalItem] = useState<LeaveApplication | null>(null);

    useFlashMessages();
    const dropboxButtons = usePageButtons('dropboxBtn', { module: 'Leave', settingKey: 'Dropbox Leave' });
    const boxButtons = usePageButtons('boxBtn', { module: 'Leave', settingKey: 'Box Leave' });
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.leave-applications.destroy', defaultMessage: t('Are you sure you want to delete this leave application?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const rows = (leaveapplications?.data || []) as any[];
    const activeView = filters.status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || (filters.sort ? 'asc' : 'desc');
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.leave-applications.index'), { ...filters, reason: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ employee_id: '', leave_type_id: '', start_date: '', end_date: '', page: 1 });
    const openModal = (mode: 'add' | 'edit', data: LeaveApplication | null = null) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });
    const openView = (row: LeaveApplication) => { if (can('view-leave-applications')) setViewingItem(row); };

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.reason || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.leave-applications.index'), { ...filters, reason: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['leaveapplications'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Leave Management') }, { label: t('Leave Applications') }]}
            pageTitle={t('Leave Applications')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>{[...dropboxButtons, ...boxButtons].map(button => <div key={button.id}>{button.component}</div>)}</TooltipProvider>
                    {can('create-leave-applications') && <Button size="sm" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New leave application')}</Button>}
                </div>
            }
        >
            <Head title={t('Leave Applications')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Leave summary')} cards={[
                    { label: t('Leave applications'), value: leaveTotal, icon: FileText, tone: 'blue', show: leaveTotal > 0 },
                    { label: t('Waiting for approval'), value: summary?.pending ?? 0, icon: Clock3, tone: 'amber', highlight: true, show: (summary?.pending ?? 0) > 0 },
                    { label: t('On leave today'), value: summary?.on_leave_today ?? 0, icon: CalendarCheck, tone: 'violet', show: (summary?.on_leave_today ?? 0) > 0 },
                    { label: t('Approved days this year'), value: summary?.approved_days_this_year ?? 0, icon: CheckCircle2, tone: 'emerald', show: (summary?.approved_days_this_year ?? 0) > 0 },
                ]} />

                <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                    <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                        <form onSubmit={e => { e.preventDefault(); navigate({ reason: search.trim(), page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                            <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                            <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search by employee, leave type or reason')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                            {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                        </form>
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort leave applications')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, label]) => <option key={value} value={value}>{t(`Sort: ${label}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                            <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                            <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                        </div>
                    </div>
                    <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Leave application views')}>{views.map(([value, label]) => <button key={label} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}</div>
                    {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_1fr_auto]">
                        {can('manage-employees') && <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Employee')}</span><select value={filters.employee_id || ''} onChange={e => navigate({ employee_id: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{t('Any employee')}</option>{employees.map((employee: any) => <option key={employee.id} value={String(employee.id)}>{employee.name || employee.user?.name}</option>)}</select></label>}
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Leave type')}</span><select value={filters.leave_type_id || ''} onChange={e => navigate({ leave_type_id: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{t('Any leave type')}</option>{leavetypes.map((type: any) => <option key={type.id} value={String(type.id)}>{type.name}</option>)}</select></label>
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Starting from')}</span><DatePicker value={filters.start_date || ''} onChange={value => navigate({ start_date: value, page: 1 })} placeholder={t('Start date')} ariaLabel={t('Starting from')} /></label>
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Ending by')}</span><DatePicker value={filters.end_date || ''} onChange={value => navigate({ end_date: value, page: 1 })} placeholder={t('End date')} ariaLabel={t('Ending by')} /></label>
                        <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                    </div>}
                </CardContent></Card>

                <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,1.1fr)_56px_104px_168px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Employee')}</span><span>{t('Leave type')}</span><span>{t('Leave dates')}</span><span className="text-right">{t('Days')}</span><span>{t('Status')}</span><span /></div>
                    <div className="divide-y">
                        {rows.map(row => {
                            const name = row.employee?.name || '-';
                            const color = safeColor(row.leave_type?.color);
                            const status = row.status || 'pending';
                            const paid = Boolean(Number(row.leave_type?.is_paid));
                            const pending = status === 'pending';
                            return <div key={row.id} role="button" tabIndex={0} onClick={() => openView(row)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openView(row); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,1.1fr)_56px_104px_168px] xl:items-center xl:px-6 xl:py-4 ${can('view-leave-applications') ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-sm font-semibold text-blue-700 dark:text-blue-300">{name.charAt(0).toUpperCase()}</span><div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary">{name}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{t('Applied')} {row.created_at ? formatDate(row.created_at) : '-'}</p></div></div>
                                <div className="min-w-0 text-sm"><p className="flex items-center gap-2 truncate font-medium text-slate-700 dark:text-slate-300"><span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ backgroundColor: color }} />{row.leave_type?.name || '-'}</p><p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{paid ? t('Paid leave') : t('Unpaid leave')}</p></div>
                                <div className="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span><span className="whitespace-nowrap">{row.start_date ? formatDate(row.start_date) : '-'}</span> – <span className="whitespace-nowrap">{row.end_date ? formatDate(row.end_date) : '-'}</span></span></div>
                                <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Days')}</span><strong className="font-semibold tabular-nums text-slate-900 dark:text-slate-100">{row.total_days || 0}</strong></div>
                                <div><Pill label={t(status.charAt(0).toUpperCase() + status.slice(1))} tone={statusTone[status] || neutral} /></div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                    {row.attachment && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Document')} aria-label={t('Open document')} asChild><a href={getImagePath(row.attachment)} target="_blank" rel="noopener noreferrer"><Paperclip className="h-4 w-4" /></a></Button>}
                                    {can('manage-leave-status') && pending && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Approve or reject')} aria-label={t('Approve or reject')} onClick={() => setStatusModalItem(row)}><ClipboardCheck className="h-4 w-4 text-primary" /></Button>}
                                    {can('edit-leave-applications') && pending && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit leave application')} onClick={() => openModal('edit', row)}><Edit3 className="h-4 w-4" /></Button>}
                                    {can('delete-leave-applications') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete leave application')} onClick={() => openDeleteDialog(row.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                    {can('view-leave-applications') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View leave application')} onClick={() => openView(row)}><Eye className="h-4 w-4" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><CalendarCheck className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No leave applications found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or add a new leave application.')}</p>{can('create-leave-applications') && <Button size="sm" className="mt-4" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New leave application')}</Button>}</div>}
                    </div>
                    {(leaveapplications?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={leaveapplications} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && <Create onSuccess={closeModal} />}
                {modalState.mode === 'edit' && modalState.data && <EditLeaveApplication leaveapplication={modalState.data} onSuccess={closeModal} />}
            </Dialog>
            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View leaveapplication={viewingItem} />}
            </Dialog>
            <Dialog open={!!statusModalItem} onOpenChange={() => setStatusModalItem(null)}>
                {statusModalItem && <StatusUpdate leaveapplication={statusModalItem} onSuccess={() => setStatusModalItem(null)} />}
            </Dialog>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Leave Application')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
