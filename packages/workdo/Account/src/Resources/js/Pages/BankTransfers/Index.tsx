import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, ArrowDownAZ, ArrowRight, ArrowRightLeft, ArrowUpAZ, CalendarDays, CheckCircle2, ChevronDown, Clock, Edit as EditIcon, Eye, Filter, LoaderCircle, Play, Plus, Search, Trash2, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Dialog } from '@/components/ui/dialog';
import { Pagination } from '@/components/ui/pagination';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { formatCurrency, formatDate } from '@/utils/helpers';
import Create from './Create';
import Edit from './Edit';
import View from './View';
import { BankTransfer } from './types';

const statuses = ['pending', 'completed', 'failed'];
const tones: Record<string, [string, string]> = {
    pending: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    completed: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    failed: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
};
const sorts = [['created_at', 'Date added'], ['transfer_date', 'Transfer date'], ['transfer_amount', 'Amount'], ['transfer_number', 'Transfer number']];
const filterKeys = ['from_account_id', 'to_account_id', 'date_from'];
const label = (value: string) => (value || '').replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());

function Pill({ value, t }: { value: string; t: (key: string) => string }) {
    const tone = tones[value] || tones.pending;
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{t(label(value))}</span>;
}

export default function Index() {
    const { t } = useTranslation();
    const { banktransfers, bankaccounts = [], summary, auth }: any = usePage().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [creating, setCreating] = useState(false);
    const [editingItem, setEditingItem] = useState<BankTransfer | null>(null);
    const [viewingItem, setViewingItem] = useState<BankTransfer | null>(null);
    const [processingId, setProcessingId] = useState<number | null>(null);
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'account.bank-transfers.destroy', defaultMessage: t('Are you sure you want to delete this bank transfer?') });
    useFlashMessages();

    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const rows = (banktransfers?.data || []) as BankTransfer[];
    const total = Number(summary?.total ?? banktransfers?.total ?? 0);
    const activeView = filters.status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || 'desc';
    const navigate = (extra: Record<string, string | number>) => router.get(route('account.bank-transfers.index'), { ...filters, search: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ from_account_id: '', to_account_id: '', date_from: '', date_to: '', page: 1 });
    const views: Array<[string, string]> = [['', 'All transfers'], ...statuses.map(value => [value, label(value)] as [string, string])];
    const dateRange = filters.date_from && filters.date_to ? `${filters.date_from} - ${filters.date_to}` : '';
    const openView = (transfer: BankTransfer) => { if (can('view-bank-transfers')) setViewingItem(transfer); };
    const handleProcess = (transfer: BankTransfer) => {
        setProcessingId(transfer.id);
        router.post(route('account.bank-transfers.process', transfer.id), {}, { preserveScroll: true, onFinish: () => setProcessingId(null) });
    };

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('account.bank-transfers.index'), { ...filters, search: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['banktransfers'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const select = (key: string, text: string, anyLabel: string) => (
        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{text}</span><select value={filters[key] || ''} onChange={e => navigate({ [key]: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{anyLabel}</option>{bankaccounts.map((account: any) => <option key={account.id} value={String(account.id)}>{account.account_name}</option>)}</select></label>
    );

    const newButton = can('create-bank-transfers') ? <Button size="sm" onClick={() => setCreating(true)}><Plus className="mr-2 h-4 w-4" />{t('New transfer')}</Button> : undefined;

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Accounting'), url: route('account.index') }, { label: t('Banking') }, { label: t('Bank Transfers') }]} pageTitle={t('Manage Bank Transfers')} pageActions={newButton}>
        <Head title={t('Bank Transfers')} />
        <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
            <SummaryCards label={t('Bank transfer summary')} cards={[
                { label: t('Transfers'), value: total, icon: ArrowRightLeft, tone: 'blue', show: total > 0 },
                { label: t('Waiting to process'), value: summary?.pending ?? 0, icon: Clock, tone: 'amber', highlight: true, show: (summary?.pending ?? 0) > 0 },
                { label: t('Moved this month'), value: formatCurrency(summary?.completed_this_month ?? 0), icon: CheckCircle2, tone: 'emerald', show: Number(summary?.completed_this_month ?? 0) > 0 },
                { label: t('Failed'), value: summary?.failed ?? 0, icon: AlertTriangle, tone: 'rose', show: (summary?.failed ?? 0) > 0 },
            ]} />

            <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                    <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                        <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                        <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search by transfer number, reference or description')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                        {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                    </form>
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort transfers')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, text]) => <option key={value} value={value}>{t(`Sort: ${text}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                        <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                        <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                    </div>
                </div>
                <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Transfer views')}>{views.map(([value, text]) => <button key={text} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(text)}</button>)}</div>
                {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                    {select('from_account_id', t('From Account'), t('Any account'))}
                    {select('to_account_id', t('To Account'), t('Any account'))}
                    <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Transfer date')}</span><DateRangePicker value={dateRange} onChange={(value: string) => { const [from = '', to = ''] = (value || '').split(' - '); navigate({ date_from: from, date_to: to, page: 1 }); }} placeholder={t('Select date range')} /></label>
                    <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                </div>}
            </CardContent></Card>

            <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                <div className="hidden grid-cols-[minmax(0,1.2fr)_108px_minmax(0,1.8fr)_130px_110px_150px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Transfer')}</span><span>{t('Date')}</span><span>{t('From / To')}</span><span className="text-right">{t('Amount')}</span><span>{t('Status')}</span><span /></div>
                <div className="divide-y">
                    {rows.map(transfer => {
                        const isPending = transfer.status === 'pending';
                        return <div key={transfer.id} role="button" tabIndex={0} onClick={() => openView(transfer)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openView(transfer); }} className="group grid cursor-pointer gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.2fr)_108px_minmax(0,1.8fr)_130px_110px_150px] xl:items-center xl:px-6 xl:py-4">
                            <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300"><ArrowRightLeft className="h-5 w-5" /></span><div className="min-w-0"><p className="break-all font-semibold leading-snug text-slate-900 dark:text-slate-100 group-hover:text-primary">{transfer.transfer_number}</p>{(transfer.reference_number || transfer.description) && <p className="mt-0.5 line-clamp-1 break-words text-xs text-slate-500 dark:text-slate-400" title={[transfer.reference_number, transfer.description].filter(Boolean).join(' · ')}>{transfer.reference_number ? `${t('Ref')} ${transfer.reference_number}` : ''}{transfer.reference_number && transfer.description ? ' · ' : ''}{transfer.description || ''}</p>}</div></div>
                            <div className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="whitespace-nowrap">{transfer.transfer_date ? formatDate(transfer.transfer_date) : '-'}</span></div>
                            <div className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-700 dark:text-slate-300"><span className="min-w-0 break-words"><span className="font-medium">{transfer.from_account?.account_name || '-'}</span> {transfer.from_account?.account_number && <span className="text-xs text-slate-500 dark:text-slate-400">{transfer.from_account.account_number}</span>}</span><ArrowRight className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-words"><span className="font-medium">{transfer.to_account?.account_name || '-'}</span> {transfer.to_account?.account_number && <span className="text-xs text-slate-500 dark:text-slate-400">{transfer.to_account.account_number}</span>}</span></div>
                            <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Amount')}</span><strong className="whitespace-nowrap font-semibold tabular-nums text-slate-900 dark:text-slate-100">{formatCurrency(transfer.transfer_amount)}</strong></div>
                            <div><Pill value={transfer.status} t={t} /></div>
                            <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                {isPending && can('process-bank-transfers') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-950/40" title={t('Process Transfer')} aria-label={t('Process Transfer')} disabled={processingId === transfer.id} onClick={() => handleProcess(transfer)}>{processingId === transfer.id ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <Play className="h-4 w-4 text-emerald-600 dark:text-emerald-300" />}</Button>}
                                {isPending && can('edit-bank-transfers') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit transfer')} onClick={() => setEditingItem(transfer)}><EditIcon className="h-4 w-4" /></Button>}
                                {isPending && can('delete-bank-transfers') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete transfer')} onClick={() => openDeleteDialog(transfer.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                {can('view-bank-transfers') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View transfer')} onClick={() => setViewingItem(transfer)}><Eye className="h-4 w-4" /></Button>}
                            </div>
                        </div>;
                    })}
                    {!rows.length && <div className="p-14 text-center"><ArrowRightLeft className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No Bank Transfers found')}</p><p className="mt-1 text-sm text-muted-foreground">{search || activeView || activeFilterCount ? t('Adjust your search or filters.') : t('Get started by creating your first Bank Transfer.')}</p>{can('create-bank-transfers') && <Button size="sm" className="mt-4" onClick={() => setCreating(true)}><Plus className="mr-2 h-4 w-4" />{t('New transfer')}</Button>}</div>}
                </div>
                {(banktransfers?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={banktransfers} onPageChange={page => navigate({ page })} /></div>}
            </Card>
        </div>

        <Dialog open={creating} onOpenChange={setCreating}>
            {creating && <Create onSuccess={() => setCreating(false)} />}
        </Dialog>
        <Dialog open={!!editingItem} onOpenChange={() => setEditingItem(null)}>
            {editingItem && <Edit banktransfer={editingItem} onSuccess={() => setEditingItem(null)} />}
        </Dialog>
        <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
            {viewingItem && <View banktransfer={viewingItem} />}
        </Dialog>
        <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Bank Transfer')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
    </AuthenticatedLayout>;
}
