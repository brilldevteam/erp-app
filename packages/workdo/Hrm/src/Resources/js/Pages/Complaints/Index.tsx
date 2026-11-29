import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, CalendarDays, CheckCircle2, ChevronDown, Clock3, Edit3, Eye, Filter, FolderOpen, LoaderCircle, MessageSquareWarning, Paperclip, Plus, Search, Trash2, X } from 'lucide-react';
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
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import Create from './Create';
import EditComplaint from './Edit';
import Show from './Show';
import { Complaint } from './types';
import { formatDate, getImagePath } from '@/utils/helpers';

type Mode = '' | 'add' | 'edit' | 'show';

const statuses: Array<[string, string, [string, string]]> = [
    ['pending', 'Pending', ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500']],
    ['in review', 'In Review', ['border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300', 'bg-blue-500']],
    ['assigned', 'Assigned', ['border-violet-200 dark:border-violet-800/60 bg-violet-50/70 dark:bg-violet-950/40 text-violet-700 dark:text-violet-300', 'bg-violet-500']],
    ['in progress', 'In Progress', ['border-orange-200 dark:border-orange-800/60 bg-orange-50/70 dark:bg-orange-950/40 text-orange-700 dark:text-orange-300', 'bg-orange-500']],
    ['resolved', 'Resolved', ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500']],
];
const statusInfo = (value?: string | null) => statuses.find(([key]) => key === (value || '').toLowerCase()) || statuses[0];
const sorts = [['created_at', 'Date added'], ['complaint_date', 'Complaint date']];
const filterKeys = ['employee_id', 'complaint_type_id'];

export default function Index() {
    const { t } = useTranslation();
    const { complaints, auth, employees = [], complaintTypes = [], summary } = usePage<any>().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.subject || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key] && filters[key] !== 'all').length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [modal, setModal] = useState<{ mode: Mode; data: Complaint | null }>({ mode: '', data: null });

    useFlashMessages();
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.complaints.destroy', defaultMessage: t('Are you sure you want to delete this complaint?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const rows = (complaints?.data || []) as any[];
    const complaintTotal = Number(summary?.total ?? complaints?.total ?? 0);
    const activeView = filters.status && filters.status !== 'all' ? filters.status : '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || (filters.sort ? 'asc' : 'desc');
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.complaints.index'), { ...filters, subject: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ employee_id: '', complaint_type_id: '', page: 1 });
    const open = (mode: Mode, data: Complaint | null = null) => setModal({ mode, data });
    const close = () => setModal({ mode: '', data: null });
    const openView = (complaint: Complaint) => { if (can('view-complaints')) open('show', complaint); };
    const updateStatus = (id: number, status: string) => router.put(route('hrm.complaints.update-status', id), { status }, { preserveScroll: true });
    const views: Array<[string, string]> = [['', 'All complaints'], ...statuses.map(([value, label]) => [value, label] as [string, string])];

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.subject || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.complaints.index'), { ...filters, subject: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['complaints'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const select = (key: string, label: string, options: Array<[string, string]>, anyLabel: string) => (
        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{label}</span><select value={filters[key] && filters[key] !== 'all' ? filters[key] : ''} onChange={e => navigate({ [key]: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{anyLabel}</option>{options.map(([value, text]) => <option key={value} value={value}>{text}</option>)}</select></label>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Complaints') }]}
            pageTitle={t('Complaints')}
            pageActions={can('create-complaints') ? <Button size="sm" onClick={() => open('add')}><Plus className="mr-2 h-4 w-4" />{t('New complaint')}</Button> : undefined}
        >
            <Head title={t('Complaints')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Complaint summary')} cards={[
                    { label: t('Complaints'), value: complaintTotal, icon: MessageSquareWarning, tone: 'blue', show: complaintTotal > 0 },
                    { label: t('Open complaints'), value: summary?.open ?? 0, icon: FolderOpen, tone: 'rose', highlight: true, show: (summary?.open ?? 0) > 0 },
                    { label: t('Not started yet'), value: summary?.pending ?? 0, icon: Clock3, tone: 'amber', highlight: true, show: (summary?.pending ?? 0) > 0 },
                    { label: t('Resolved this year'), value: summary?.resolved_this_year ?? 0, icon: CheckCircle2, tone: 'emerald', show: (summary?.resolved_this_year ?? 0) > 0 },
                ]} />

                <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                    <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                        <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                            <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                            <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search complaints by subject or employee')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                            {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                        </form>
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort complaints')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, label]) => <option key={value} value={value}>{t(`Sort: ${label}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                            <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                            <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                        </div>
                    </div>
                    <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Complaint views')}>{views.map(([value, label]) => <button key={label} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}</div>
                    {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                        {can('manage-employees') && select('employee_id', t('Complaint from'), employees.map((employee: any) => [String(employee.id), employee.name]), t('Any employee'))}
                        {select('complaint_type_id', t('Complaint type'), complaintTypes.map((type: any) => [String(type.id), type.complaint_type]), t('Any type'))}
                        <div className="hidden lg:block" />
                        <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                    </div>}
                </CardContent></Card>

                <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.2fr)_minmax(0,1.4fr)_112px_minmax(0,.9fr)_136px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('From → against')}</span><span>{t('Complaint')}</span><span>{t('Date')}</span><span>{t('Status')}</span><span /></div>
                    <div className="divide-y">
                        {rows.map(row => {
                            const from = row.employee?.name || t('Not an employee');
                            const [statusValue, statusLabel, tone] = statusInfo(row.status);
                            const resolved = statusValue === 'resolved';
                            const pill = <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{t(statusLabel)}</span>;
                            return <div key={row.id} role="button" tabIndex={0} onClick={() => openView(row)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openView(row); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1.4fr)_112px_minmax(0,.9fr)_136px] xl:items-center xl:px-6 xl:py-4 ${can('view-complaints') ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-sm font-semibold text-blue-700 dark:text-blue-300">{from.charAt(0).toUpperCase()}</span><div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary">{from}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400" title={row.against_employee?.name || ''}>{t('Against')} {row.against_employee?.name || '-'}</p></div></div>
                                <div className="min-w-0 text-sm"><p className="truncate font-medium text-slate-700 dark:text-slate-300" title={row.subject || ''}>{row.subject || t('No subject')}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{row.complaint_type?.complaint_type || t('No complaint type')}</p></div>
                                <div className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="whitespace-nowrap">{row.complaint_date ? formatDate(row.complaint_date) : '-'}</span></div>
                                <div className="min-w-0" onClick={e => e.stopPropagation()}>
                                    {can('manage-complaint-status')
                                        ? <DropdownMenu><DropdownMenuTrigger asChild><button type="button" className="inline-flex items-center gap-1 rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary" aria-label={t('Change status')} title={t('Change status')}>{pill}<ChevronDown className="h-3.5 w-3.5 text-slate-400" /></button></DropdownMenuTrigger><DropdownMenuContent align="start">{statuses.map(([value, label]) => <DropdownMenuItem key={value} disabled={value === statusValue} onClick={() => updateStatus(row.id, value)}>{t(label)}</DropdownMenuItem>)}</DropdownMenuContent></DropdownMenu>
                                        : pill}
                                    {resolved && row.resolution_date && <p className="mt-1 truncate text-xs text-slate-500 dark:text-slate-400">{t('Resolved')} {formatDate(row.resolution_date)}</p>}
                                </div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                    {row.document && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Document')} aria-label={t('Open document')} asChild><a href={getImagePath(row.document)} target="_blank" rel="noopener noreferrer"><Paperclip className="h-4 w-4" /></a></Button>}
                                    {can('edit-complaints') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit complaint')} onClick={() => open('edit', row)}><Edit3 className="h-4 w-4" /></Button>}
                                    {can('delete-complaints') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete complaint')} onClick={() => openDeleteDialog(row.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                    {can('view-complaints') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View complaint')} onClick={() => openView(row)}><Eye className="h-4 w-4" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><MessageSquareWarning className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No complaints found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or add a new complaint.')}</p>{can('create-complaints') && <Button size="sm" className="mt-4" onClick={() => open('add')}><Plus className="mr-2 h-4 w-4" />{t('New complaint')}</Button>}</div>}
                    </div>
                    {(complaints?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={complaints} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>

            <Dialog open={modal.mode !== ''} onOpenChange={openState => { if (!openState) close(); }}>
                {modal.mode === 'add' && <Create onSuccess={close} />}
                {modal.mode === 'edit' && modal.data && <EditComplaint complaint={modal.data} onSuccess={close} />}
                {modal.mode === 'show' && modal.data && <Show complaint={modal.data} onClose={close} />}
            </Dialog>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Complaint')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
