import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { CalendarDays, Eye, LoaderCircle, Pencil, Plus, Search, Trash2, X } from 'lucide-react';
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
import EditLeaveType from './Edit';
import View from './View';
import { LeaveType, LeaveTypesIndexProps, LeaveTypeModalState } from './types';

const views = [['', 'All leave types'], ['1', 'Paid'], ['0', 'Unpaid']];

export default function Index() {
    const { t } = useTranslation();
    const { leavetypes, auth } = usePage<LeaveTypesIndexProps>().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.name || '');
    const [isSearching, setIsSearching] = useState(false);
    const [modalState, setModalState] = useState<LeaveTypeModalState>({ isOpen: false, mode: '', data: null });
    const [viewingItem, setViewingItem] = useState<LeaveType | null>(null);

    useFlashMessages();
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.leave-types.destroy', defaultMessage: t('Are you sure you want to delete this leave type?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const rows = (leavetypes?.data || []) as LeaveType[];
    const activeView = filters.is_paid ?? '';
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.leave-types.index'), { ...filters, name: search.trim(), ...extra }, { preserveState: true, replace: true });
    const openModal = (mode: 'add' | 'edit', data: LeaveType | null = null) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });
    const openView = (leavetype: LeaveType) => { if (can('view-leave-types')) setViewingItem(leavetype); };

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.name || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.leave-types.index'), { ...filters, name: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['leavetypes'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Leave Management') }, { label: t('Leave Types') }]}
            pageTitle={t('Leave Types')}
            pageActions={can('create-leave-types') ? <Button size="sm" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New leave type')}</Button> : undefined}
        >
            <Head title={t('Leave Types')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <CardContent className="p-0">
                        <div className="p-4 sm:p-5">
                            <form className="relative" role="search" onSubmit={event => { event.preventDefault(); navigate({ name: search.trim(), page: 1 }); }}>
                                <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                                <Input className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" value={search} onChange={event => setSearch(event.target.value)} autoComplete="off" placeholder={t('Search leave types by name')} />
                                {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                            </form>
                        </div>
                        <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Leave type views')}>
                            {views.map(([value, label]) => <button key={label} type="button" role="tab" aria-selected={activeView === value} onClick={() => navigate({ is_paid: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}
                        </div>
                    </CardContent>
                </Card>

                <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.4fr)_minmax(0,.7fr)_112px_120px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 md:grid">
                        <span>{t('Leave type')}</span><span>{t('Days per year')}</span><span>{t('Pay')}</span><span />
                    </div>
                    <div className="divide-y">
                        {rows.map(leavetype => {
                            const color = /^#[0-9a-f]{6}$/i.test(String(leavetype.color || '')) ? leavetype.color : '#64748b';
                            const paid = Boolean(Number(leavetype.is_paid));
                            return <div key={leavetype.id} role="button" tabIndex={0} onClick={() => openView(leavetype)} onKeyDown={event => { if (event.key === 'Enter' || event.key === ' ') openView(leavetype); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary md:grid-cols-[minmax(0,1.4fr)_minmax(0,.7fr)_112px_120px] md:items-center md:px-6 md:py-4 ${can('view-leave-types') ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5">
                                    <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border" style={{ backgroundColor: `${color}1a`, borderColor: `${color}33`, color }}><CalendarDays className="h-5 w-5" /></span>
                                    <div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100">{leavetype.name}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{leavetype.description || t('No description')}</p></div>
                                </div>
                                <div className="text-sm"><span className="mr-2 text-slate-500 dark:text-slate-400 md:hidden">{t('Days per year')}:</span><strong className="font-semibold tabular-nums text-slate-900 dark:text-slate-100">{leavetype.max_days_per_year || 0}</strong> <span className="text-slate-500 dark:text-slate-400">{t('days')}</span></div>
                                <div><span className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium ${paid ? 'border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300'}`}><span className={`h-1.5 w-1.5 rounded-full ${paid ? 'bg-emerald-500' : 'bg-slate-400'}`} />{paid ? t('Paid') : t('Unpaid')}</span></div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity md:opacity-20 md:group-hover:opacity-100 md:group-focus-within:opacity-100" onClick={event => event.stopPropagation()}>
                                    {can('edit-leave-types') && <Button type="button" size="icon" variant="ghost" title={t('Edit')} aria-label={t('Edit leave type')} onClick={() => openModal('edit', leavetype)}><Pencil className="h-4 w-4" /></Button>}
                                    {can('delete-leave-types') && <Button type="button" size="icon" variant="ghost" className="hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete leave type')} onClick={() => openDeleteDialog(leavetype.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                    {can('view-leave-types') && <Button type="button" size="icon" variant="ghost" title={t('View')} aria-label={t('View leave type')} onClick={() => openView(leavetype)}><Eye className="h-4 w-4" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><CalendarDays className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No leave types found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or add a new leave type.')}</p>{can('create-leave-types') && <Button size="sm" className="mt-4" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New leave type')}</Button>}</div>}
                    </div>
                    {(leavetypes?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={leavetypes} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && <Create onSuccess={closeModal} />}
                {modalState.mode === 'edit' && modalState.data && <EditLeaveType leavetype={modalState.data} onSuccess={closeModal} />}
            </Dialog>
            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View leavetype={viewingItem} />}
            </Dialog>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Leave Type')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
