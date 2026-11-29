import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, BellRing, CalendarDays, Check, ChevronDown, Edit3, Eye, FilePen, Filter, LoaderCircle, Megaphone, Plus, Radio, Search, Trash2, X } from 'lucide-react';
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
import EditAnnouncement from './Edit';
import View from './View';
import { Announcement, AnnouncementModalState } from './types';
import { formatDate } from '@/utils/helpers';

const views = [['', 'All announcements'], ['draft', 'Draft'], ['active', 'Active'], ['inactive', 'Inactive']];
const sorts = [['created_at', 'Date added'], ['start_date', 'Start date'], ['title', 'Title']];
const filterKeys = ['announcement_category_id', 'priority'];
const statusTone: Record<string, [string, string]> = {
    draft: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    active: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    inactive: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
};
const priorityTone: Record<string, [string, string]> = {
    low: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
    medium: ['border-sky-200 dark:border-sky-800/60 bg-sky-50/70 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300', 'bg-sky-500'],
    high: ['border-orange-200 dark:border-orange-800/60 bg-orange-50/70 dark:bg-orange-950/40 text-orange-700 dark:text-orange-300', 'bg-orange-500'],
    urgent: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
};

function Pill({ label, tone }: { label: string; tone: [string, string] }) {
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{label}</span>;
}

// Dates come as plain "YYYY-MM-DD"; read them as a local calendar day.
function day(value?: string | null) {
    const raw = String(value || '');
    const plain = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    const parsed = plain ? new Date(Number(plain[1]), Number(plain[2]) - 1, Number(plain[3])) : new Date(raw);
    if (!raw || Number.isNaN(parsed.getTime())) return null;
    return new Date(parsed.getFullYear(), parsed.getMonth(), parsed.getDate());
}
const capital = (value?: string | null) => (value || '').charAt(0).toUpperCase() + (value || '').slice(1);

export default function Index() {
    const { t } = useTranslation();
    const { announcements, auth, announcementcategories = [], summary } = usePage<any>().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.title || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [modalState, setModalState] = useState<AnnouncementModalState>({ isOpen: false, mode: '', data: null });
    const [viewingItem, setViewingItem] = useState<Announcement | null>(null);

    useFlashMessages();
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.announcements.destroy', defaultMessage: t('Are you sure you want to delete this announcement?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const rows = (announcements?.data || []) as any[];
    const announcementTotal = Number(summary?.total ?? announcements?.total ?? 0);
    const activeView = filters.status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || (filters.sort ? 'asc' : 'desc');
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.announcements.index'), { ...filters, title: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ announcement_category_id: '', priority: '', page: 1 });
    const openModal = (mode: 'add' | 'edit', data: Announcement | null = null) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });
    const openView = (item: Announcement) => { if (can('view-announcements')) setViewingItem(item); };
    const updateStatus = (id: number, status: 'active' | 'inactive') => router.put(route('hrm.announcements.update-status', id), { status }, { preserveScroll: true });

    const today = new Date();
    today.setHours(0, 0, 0, 0);

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.title || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.announcements.index'), { ...filters, title: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['announcements'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const select = (key: string, label: string, options: Array<[string, string]>, anyLabel: string) => (
        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{label}</span><select value={filters[key] || ''} onChange={e => navigate({ [key]: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{anyLabel}</option>{options.map(([value, text]) => <option key={value} value={value}>{text}</option>)}</select></label>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Announcements') }]}
            pageTitle={t('Announcements')}
            pageActions={can('create-announcements') ? <Button size="sm" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New announcement')}</Button> : undefined}
        >
            <Head title={t('Announcements')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Announcement summary')} cards={[
                    { label: t('Announcements'), value: announcementTotal, icon: Megaphone, tone: 'blue', show: announcementTotal > 0 },
                    { label: t('Live now'), value: summary?.live ?? 0, icon: Radio, tone: 'emerald', show: (summary?.live ?? 0) > 0 },
                    { label: t('Drafts to publish'), value: summary?.draft ?? 0, icon: FilePen, tone: 'amber', highlight: true, show: (summary?.draft ?? 0) > 0 },
                    { label: t('Urgent'), value: summary?.urgent ?? 0, icon: BellRing, tone: 'rose', highlight: true, show: (summary?.urgent ?? 0) > 0 },
                ]} />

                <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                    <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                        <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                            <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                            <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search announcements by title or text')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                            {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                        </form>
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort announcements')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, label]) => <option key={value} value={value}>{t(`Sort: ${label}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                            <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                            <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                        </div>
                    </div>
                    <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Announcement views')}>{views.map(([value, label]) => <button key={label} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}</div>
                    {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                        {select('announcement_category_id', t('Category'), announcementcategories.map((category: any) => [String(category.id), category.name || category.announcement_category]), t('Any category'))}
                        {select('priority', t('Priority'), [['low', t('Low')], ['medium', t('Medium')], ['high', t('High')], ['urgent', t('Urgent')]], t('Any priority'))}
                        <div className="hidden lg:block" />
                        <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                    </div>}
                </CardContent></Card>

                <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)_96px_minmax(0,.8fr)_136px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Announcement')}</span><span>{t('For')}</span><span>{t('Runs')}</span><span>{t('Priority')}</span><span>{t('Status')}</span><span /></div>
                    <div className="divide-y">
                        {rows.map(row => {
                            const status = statusTone[row.status] ? row.status : 'draft';
                            const end = day(row.end_date);
                            const ended = end ? end < today : false;
                            const departments: any[] = row.departments || [];
                            return <div key={row.id} role="button" tabIndex={0} onClick={() => openView(row)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openView(row); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)_96px_minmax(0,.8fr)_136px] xl:items-center xl:px-6 xl:py-4 ${can('view-announcements') ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300"><Megaphone className="h-5 w-5" /></span><div className="min-w-0"><p className="line-clamp-2 break-words font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary" title={row.title}>{row.title}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{row.announcement_category?.announcement_category || t('No category')}</p></div></div>
                                <div className="flex min-w-0 flex-wrap items-center gap-1">{departments.length ? <>{departments.slice(0, 2).map(dept => <span key={dept.id} className="max-w-full truncate rounded-md bg-slate-100 dark:bg-white/5 px-2 py-0.5 text-xs font-medium text-slate-600 dark:text-slate-300" title={dept.department_name || dept.name}>{dept.department_name || dept.name}</span>)}{departments.length > 2 && <span className="rounded-md bg-slate-100 dark:bg-white/5 px-2 py-0.5 text-xs font-medium text-slate-500 dark:text-slate-400" title={departments.slice(2).map(dept => dept.department_name || dept.name).join(', ')}>+{departments.length - 2}</span>}</> : <span className="text-sm text-slate-500 dark:text-slate-400">{t('No departments')}</span>}</div>
                                <div className="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span><span className="whitespace-nowrap">{row.start_date ? formatDate(row.start_date) : '-'}</span>{' – '}{row.end_date ? <span className={`whitespace-nowrap ${ended ? 'text-rose-600 dark:text-rose-300' : ''}`}>{formatDate(row.end_date)}</span> : <span className="text-slate-500 dark:text-slate-400">{t('no end date')}</span>}{ended && <span className="block text-xs text-rose-600 dark:text-rose-300">{t('Ended')}</span>}</span></div>
                                <div><span className="mr-2 text-sm text-slate-500 dark:text-slate-400 xl:hidden">{t('Priority')}:</span><Pill label={t(capital(row.priority) || 'Low')} tone={priorityTone[row.priority] || priorityTone.low} /></div>
                                <div className="min-w-0"><Pill label={t(capital(status))} tone={statusTone[status]} />{status !== 'draft' && row.approved_by?.name && <p className="mt-1 truncate text-xs text-slate-500 dark:text-slate-400" title={row.approved_by.name}>{t('by')} {row.approved_by.name}</p>}</div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                    {can('manage-announcements-status') && status === 'draft' && <>
                                        <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-950/40" title={t('Publish (make active)')} aria-label={t('Publish announcement')} onClick={() => updateStatus(row.id, 'active')}><Check className="h-4 w-4 text-emerald-600 dark:text-emerald-300" /></Button>
                                        <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Make inactive')} aria-label={t('Make announcement inactive')} onClick={() => updateStatus(row.id, 'inactive')}><X className="h-4 w-4 text-rose-500" /></Button>
                                    </>}
                                    {can('edit-announcements') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit announcement')} onClick={() => openModal('edit', row)}><Edit3 className="h-4 w-4" /></Button>}
                                    {can('delete-announcements') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete announcement')} onClick={() => openDeleteDialog(row.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                    {can('view-announcements') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View announcement')} onClick={() => openView(row)}><Eye className="h-4 w-4" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><Megaphone className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No announcements found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or add a new announcement.')}</p>{can('create-announcements') && <Button size="sm" className="mt-4" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New announcement')}</Button>}</div>}
                    </div>
                    {(announcements?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={announcements} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && <Create onSuccess={closeModal} />}
                {modalState.mode === 'edit' && modalState.data && <EditAnnouncement announcement={modalState.data} onSuccess={closeModal} />}
            </Dialog>
            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View announcement={viewingItem} />}
            </Dialog>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Announcement')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
