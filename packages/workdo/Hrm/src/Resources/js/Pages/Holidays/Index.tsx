import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, CalendarDays, CalendarHeart, CalendarRange, ChevronDown, Edit3, Eye, Filter, LoaderCircle, Plus, Search, Sun, Trash2, X } from 'lucide-react';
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
import { DatePicker } from '@/components/ui/date-picker';
import Create from './Create';
import EditHoliday from './Edit';
import View from './View';
import { Holiday, HolidaysIndexProps, HolidayModalState } from './types';
import { formatDate } from '@/utils/helpers';

const views = [['', 'All holidays'], ['1', 'Paid'], ['0', 'Unpaid']];
const sorts = [['created_at', 'Date added'], ['start_date', 'Holiday date'], ['name', 'Name']];
const filterKeys = ['holiday_type_id', 'start_date', 'end_date'];
const tones: Record<string, [string, string]> = {
    upcoming: ['border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300', 'bg-blue-500'],
    ongoing: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    past: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
    paid: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    unpaid: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
};

function Pill({ label, tone }: { label: string; tone: [string, string] }) {
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{label}</span>;
}

// Dates arrive either as plain "YYYY-MM-DD" or as a UTC timestamp of local midnight
// (e.g. "2026-11-23T18:30:00.000000Z" for 24 Nov). Read both as the local calendar day,
// the same way formatDate() shows them.
function day(value?: string | null) {
    const raw = String(value || '');
    const plain = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    const parsed = plain ? new Date(Number(plain[1]), Number(plain[2]) - 1, Number(plain[3])) : new Date(raw);
    if (!raw || Number.isNaN(parsed.getTime())) return null;
    return new Date(parsed.getFullYear(), parsed.getMonth(), parsed.getDate());
}

function length(start: Date | null, end: Date | null) {
    if (!start) return 0;
    const last = end && end >= start ? end : start;
    return Math.round((last.getTime() - start.getTime()) / 86400000) + 1;
}

function stage(start: Date | null, end: Date | null): 'upcoming' | 'ongoing' | 'past' {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    if (!start) return 'upcoming';
    const last = end && end >= start ? end : start;
    if (start > today) return 'upcoming';
    return last >= today ? 'ongoing' : 'past';
}

export default function Index() {
    const { t } = useTranslation();
    const { holidays, auth, holidayTypes = [], summary } = usePage<HolidaysIndexProps>().props as any;
    const holidayTotal = Number(summary?.total ?? holidays?.total ?? 0);
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.name || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key] && filters[key] !== 'all').length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [modalState, setModalState] = useState<HolidayModalState>({ isOpen: false, mode: '', data: null });
    const [viewingItem, setViewingItem] = useState<Holiday | null>(null);

    useFlashMessages();
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.holidays.destroy', defaultMessage: t('Are you sure you want to delete this holiday?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const rows = (holidays?.data || []) as any[];
    const activeView = filters.is_paid && filters.is_paid !== 'all' ? filters.is_paid : '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || (filters.sort ? 'asc' : 'desc');
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.holidays.index'), { ...filters, name: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ holiday_type_id: '', start_date: '', end_date: '', page: 1 });
    const openModal = (mode: 'add' | 'edit', data: Holiday | null = null) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });
    const openView = (holiday: Holiday) => { if (can('view-holidays')) setViewingItem(holiday); };

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.name || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.holidays.index'), { ...filters, name: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['holidays'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Holidays') }]}
            pageTitle={t('Holidays')}
            pageActions={can('create-holidays') ? <Button size="sm" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New holiday')}</Button> : undefined}
        >
            <Head title={t('Holidays')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Holiday summary')} cards={[
                    { label: t('Holidays'), value: holidayTotal, icon: CalendarHeart, tone: 'blue', show: holidayTotal > 0 },
                    { label: t('Holiday today'), value: summary?.today ?? 0, icon: Sun, tone: 'amber', highlight: true, show: (summary?.today ?? 0) > 0 },
                    { label: t('Upcoming'), value: summary?.upcoming ?? 0, icon: CalendarDays, tone: 'violet', show: (summary?.upcoming ?? 0) > 0 },
                    { label: t('Days off this year'), value: summary?.days_off_this_year ?? 0, icon: CalendarRange, tone: 'emerald', show: (summary?.days_off_this_year ?? 0) > 0 },
                ]} />

                <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                    <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                        <form onSubmit={e => { e.preventDefault(); navigate({ name: search.trim(), page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                            <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                            <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search holidays by name or type')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                            {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                        </form>
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort holidays')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, label]) => <option key={value} value={value}>{t(`Sort: ${label}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                            <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                            <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                        </div>
                    </div>
                    <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Holiday views')}>{views.map(([value, label]) => <button key={label} role="tab" aria-selected={activeView === value} onClick={() => navigate({ is_paid: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}</div>
                    {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Holiday type')}</span><select value={filters.holiday_type_id && filters.holiday_type_id !== 'all' ? filters.holiday_type_id : ''} onChange={e => navigate({ holiday_type_id: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{t('Any holiday type')}</option>{holidayTypes.map((type: any) => <option key={type.id} value={String(type.id)}>{type.holiday_type}</option>)}</select></label>
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Starting from')}</span><DatePicker value={filters.start_date || ''} onChange={value => navigate({ start_date: value || '', page: 1 })} placeholder={t('Start date')} ariaLabel={t('Starting from')} /></label>
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Ending by')}</span><DatePicker value={filters.end_date || ''} onChange={value => navigate({ end_date: value || '', page: 1 })} placeholder={t('End date')} ariaLabel={t('Ending by')} /></label>
                        <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                    </div>}
                </CardContent></Card>

                <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1.2fr)_96px_104px_104px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Holiday')}</span><span>{t('Type')}</span><span>{t('Dates')}</span><span>{t('Pay')}</span><span>{t('When')}</span><span /></div>
                    <div className="divide-y">
                        {rows.map(row => {
                            const start = day(row.start_date);
                            const end = day(row.end_date);
                            const days = length(start, end);
                            const when = stage(start, end);
                            const paid = Boolean(Number(row.is_paid));
                            return <div key={row.id} role="button" tabIndex={0} onClick={() => openView(row)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openView(row); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1.2fr)_96px_104px_104px] xl:items-center xl:px-6 xl:py-4 ${can('view-holidays') ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5">
                                    <span className="flex h-11 w-11 shrink-0 flex-col items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 leading-none text-blue-700 dark:text-blue-300">{start ? <><span className="text-[9px] font-semibold uppercase tracking-wide">{start.toLocaleDateString(undefined, { month: 'short' })}</span><span className="mt-0.5 text-base font-semibold">{start.getDate()}</span></> : <CalendarDays className="h-5 w-5" />}</span>
                                    <div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary">{row.name}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{row.description || t('No description')}</p></div>
                                </div>
                                <div className="min-w-0 text-sm"><span className="mr-2 text-slate-500 dark:text-slate-400 xl:hidden">{t('Type')}:</span><span className="font-medium text-slate-700 dark:text-slate-300">{row.holiday_type?.holiday_type || t('No type')}</span></div>
                                <div className="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span><span className="whitespace-nowrap">{row.start_date ? formatDate(row.start_date) : '-'}</span>{days > 1 && <> – <span className="whitespace-nowrap">{formatDate(row.end_date)}</span></>}<span className="block text-xs text-slate-500 dark:text-slate-400">{days} {days === 1 ? t('day') : t('days')}</span></span></div>
                                <div><Pill label={paid ? t('Paid') : t('Unpaid')} tone={paid ? tones.paid : tones.unpaid} /></div>
                                <div><Pill label={t(when.charAt(0).toUpperCase() + when.slice(1))} tone={tones[when]} /></div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                    {can('edit-holidays') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit holiday')} onClick={() => openModal('edit', row)}><Edit3 className="h-4 w-4" /></Button>}
                                    {can('delete-holidays') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete holiday')} onClick={() => openDeleteDialog(row.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                    {can('view-holidays') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View holiday')} onClick={() => openView(row)}><Eye className="h-4 w-4" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><CalendarHeart className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No holidays found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or add a new holiday.')}</p>{can('create-holidays') && <Button size="sm" className="mt-4" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New holiday')}</Button>}</div>}
                    </div>
                    {(holidays?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={holidays} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && <Create onSuccess={closeModal} />}
                {modalState.mode === 'edit' && modalState.data && <EditHoliday holiday={modalState.data} onSuccess={closeModal} />}
            </Dialog>
            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View holiday={viewingItem} />}
            </Dialog>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Holiday')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
