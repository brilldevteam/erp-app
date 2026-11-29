import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Clock, Coffee, LoaderCircle, Moon, Pencil, Plus, Search, Sun, Trash2, X } from 'lucide-react';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Pagination } from '@/components/ui/pagination';
import Create from './Create';
import EditShift from './Edit';
import { Shift, ShiftsIndexProps, ShiftModalState } from './types';
import { formatTime } from '@/utils/helpers';

const views = [['', 'All shifts'], ['0', 'Day shifts'], ['1', 'Night shifts']];

// Length between two "HH:MM(:SS)" times, wrapping past midnight for night shifts.
function length(start?: string, end?: string) {
    if (!start || !end) return null;
    const toMinutes = (value: string) => { const [h, m] = value.split(':').map(Number); return h * 60 + m; };
    let minutes = toMinutes(end) - toMinutes(start);
    if (minutes <= 0) minutes += 24 * 60;
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    if (!h) return `${m}m`;
    return m ? `${h}h ${m}m` : `${h}h`;
}

export default function Index() {
    const { t } = useTranslation();
    const { shifts, auth } = usePage<ShiftsIndexProps>().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.shift_name || '');
    const [isSearching, setIsSearching] = useState(false);
    const [modalState, setModalState] = useState<ShiftModalState>({ isOpen: false, mode: '', data: null });

    useFlashMessages();
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.shifts.destroy', defaultMessage: t('Are you sure you want to delete this shift?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const rows = (shifts?.data || []) as Shift[];
    const activeView = filters.night || '';
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.shifts.index'), { ...filters, shift_name: search.trim(), ...extra }, { preserveState: true, replace: true });
    const openModal = (mode: 'add' | 'edit', data: Shift | null = null) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.shift_name || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.shifts.index'), { ...filters, shift_name: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['shifts'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Attendance') }, { label: t('Shifts') }]}
            pageTitle={t('Shifts')}
            pageActions={can('create-shifts') ? <Button size="sm" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New shift')}</Button> : undefined}
        >
            <Head title={t('Shifts')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <CardContent className="p-0">
                        <div className="p-4 sm:p-5">
                            <form className="relative" role="search" onSubmit={event => { event.preventDefault(); navigate({ shift_name: search.trim(), page: 1 }); }}>
                                <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                                <Input className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" value={search} onChange={event => setSearch(event.target.value)} autoComplete="off" placeholder={t('Search shifts by name')} />
                                {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                            </form>
                        </div>
                        <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Shift views')}>
                            {views.map(([value, label]) => <button key={label} type="button" role="tab" aria-selected={activeView === value} onClick={() => navigate({ night: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}
                        </div>
                    </CardContent>
                </Card>

                <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,1.1fr)_128px_88px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 md:grid">
                        <span>{t('Shift')}</span><span>{t('Working hours')}</span><span>{t('Break')}</span><span>{t('Type')}</span><span />
                    </div>
                    <div className="divide-y">
                        {rows.map(shift => {
                            const night = Boolean(Number(shift.is_night_shift));
                            const workLength = length(shift.start_time, shift.end_time);
                            const breakLength = length(shift.break_start_time, shift.break_end_time);
                            return <div key={shift.id} className="group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 md:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,1.1fr)_128px_88px] md:items-center md:px-6 md:py-4">
                                <div className="flex min-w-0 items-center gap-3.5">
                                    <span className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border ${night ? 'border-indigo-100 dark:border-indigo-800/60 bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300' : 'border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300'}`}>{night ? <Moon className="h-5 w-5" /> : <Sun className="h-5 w-5" />}</span>
                                    <div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100">{shift.shift_name}</p><p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{workLength ? `${workLength} ${t('shift')}` : t('Shift')}</p></div>
                                </div>
                                <div className="flex items-center gap-2 text-sm tabular-nums text-slate-700 dark:text-slate-300"><Clock className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="mr-1 text-slate-500 dark:text-slate-400 md:hidden">{t('Hours')}:</span>{shift.start_time ? formatTime(shift.start_time) : '—'} → {shift.end_time ? formatTime(shift.end_time) : '—'}</div>
                                <div className="flex items-center gap-2 text-sm tabular-nums text-slate-700 dark:text-slate-300"><Coffee className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="mr-1 text-slate-500 dark:text-slate-400 md:hidden">{t('Break')}:</span>{shift.break_start_time ? `${formatTime(shift.break_start_time)} → ${formatTime(shift.break_end_time)}` : t('No break')}{breakLength && shift.break_start_time && <span className="text-xs text-slate-500 dark:text-slate-400">({breakLength})</span>}</div>
                                <div><span className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium ${night ? 'border-indigo-200 dark:border-indigo-800/60 bg-indigo-50/70 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300' : 'border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300'}`}><span className={`h-1.5 w-1.5 rounded-full ${night ? 'bg-indigo-500' : 'bg-emerald-500'}`} />{night ? t('Night shift') : t('Day shift')}</span></div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity md:opacity-20 md:group-hover:opacity-100 md:group-focus-within:opacity-100">
                                    {can('edit-shifts') && <Button type="button" size="icon" variant="ghost" title={t('Edit')} aria-label={t('Edit shift')} onClick={() => openModal('edit', shift)}><Pencil className="h-4 w-4" /></Button>}
                                    {can('delete-shifts') && <Button type="button" size="icon" variant="ghost" className="hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete shift')} onClick={() => openDeleteDialog(shift.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><Clock className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No shifts found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or add a new shift.')}</p>{can('create-shifts') && <Button size="sm" className="mt-4" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New shift')}</Button>}</div>}
                    </div>
                    {(shifts?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={shifts} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && <Create onSuccess={closeModal} />}
                {modalState.mode === 'edit' && modalState.data && <EditShift shift={modalState.data} onSuccess={closeModal} />}
            </Dialog>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Shift')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
