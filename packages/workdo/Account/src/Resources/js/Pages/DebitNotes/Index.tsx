import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, Building2, CalendarDays, CheckCircle2, ChevronDown, Eye, FileMinus2, Filter, LoaderCircle, Plus, Search, Trash2, Undo2, Users, Wallet, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { usePageButtons } from '@/hooks/usePageButtons';
import { formatCurrency, formatDate } from '@/utils/helpers';

// Stored statuses, with the words people use for them.
const statuses: Array<[string, string]> = [['draft', 'Draft'], ['approved', 'Approved'], ['partial', 'Partly used'], ['applied', 'Fully used']];
const tones: Record<string, [string, string]> = {
    draft: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
    approved: ['border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300', 'bg-blue-500'],
    partial: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    applied: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
};
const statusLabel = (value: string) => statuses.find(([key]) => key === value)?.[1] || value.replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());
const sorts = [['created_at', 'Date added'], ['debit_note_date', 'Credit date'], ['total_amount', 'Amount'], ['balance_amount', 'Balance'], ['debit_note_number', 'Credit number']];
const filterKeys = ['vendor_id', 'purchase_return_id', 'date_range'];
// Amount in the credit's own currency when it has one, otherwise in the company currency.
const amountText = (value: any, currency?: string | null) => currency
    ? `${Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`
    : formatCurrency(value);
// Reasons made from a purchase return read "Purchase return - wrong_item"; show them as words.
const reasonText = (value?: string) => String(value || '').replace(/\b(defective|wrong_item|damaged|excess_quantity|other)\b/, match => match.replaceAll('_', ' '));

function Pill({ value, t }: { value: string; t: (key: string) => string }) {
    const tone = tones[value] || tones.draft;
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{t(statusLabel(value))}</span>;
}

// Extra per-row buttons other modules add (for example accounting sync).
function RowButtons({ note, auth }: { note: any; auth: any }) {
    const buttons = usePageButtons('xeroSyncDebitNoteBtn', { debit_note_id: note.id, auth, status: note.status });
    return <>{buttons.map((button: any) => <div key={button.id}>{button.component}</div>)}</>;
}

export default function Index() {
    const { t } = useTranslation();
    const { debitNotes, vendors = [], purchaseReturns = [], summary, auth }: any = usePage().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'account.debit-notes.destroy', defaultMessage: t('Are you sure you want to delete this vendor credit?') });
    const pageButtons = usePageButtons('debitNoteBtn', 'Debit Note data');
    useFlashMessages();

    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const rows = (debitNotes?.data || []) as any[];
    const total = Number(summary?.total ?? debitNotes?.total ?? 0);
    const activeView = filters.status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || 'desc';
    const navigate = (extra: Record<string, string | number>) => router.get(route('account.debit-notes.index'), { ...filters, search: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ vendor_id: '', purchase_return_id: '', date_range: '', page: 1 });
    const views: Array<[string, string]> = [['', 'All credits'], ...statuses];
    const open = (note: any) => { if (can('view-debit-notes')) router.get(route('account.debit-notes.show', note.id)); };

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('account.debit-notes.index'), { ...filters, search: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['debitNotes'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const select = (key: string, text: string, options: Array<[string, string]>, anyLabel: string) => (
        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{text}</span><select value={filters[key] || ''} onChange={e => navigate({ [key]: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{anyLabel}</option>{options.map(([value, name]) => <option key={value} value={value}>{name}</option>)}</select></label>
    );

    const pageActions = (can('create-debit-notes') || pageButtons.length > 0) ? <div className="flex gap-2">
        {pageButtons.map((button: any) => <div key={button.id}>{button.component}</div>)}
        {can('create-debit-notes') && <Button size="sm" onClick={() => router.visit(route('account.debit-notes.create'))}><Plus className="mr-2 h-4 w-4" />{t('New vendor credit')}</Button>}
    </div> : undefined;

    const grid = 'xl:grid-cols-[minmax(0,1.25fr)_minmax(0,1.3fr)_104px_124px_124px_minmax(0,.9fr)_100px]';

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Accounting'), url: route('account.index') }, { label: t('Vendor Credits') }]} pageTitle={t('Vendor Credits')} pageActions={pageActions}>
        <Head title={t('Vendor Credits')} />
        <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
            <SummaryCards label={t('Vendor credit summary')} cards={[
                { label: t('Vendor credits'), value: total, icon: FileMinus2, tone: 'blue', show: total > 0 },
                { label: t('Waiting for approval'), value: summary?.to_approve ?? 0, icon: CheckCircle2, tone: 'amber', highlight: true, show: (summary?.to_approve ?? 0) > 0 },
                { label: t('Credit left to use'), value: formatCurrency(summary?.open_credit ?? 0), icon: Wallet, tone: 'emerald', show: Number(summary?.open_credit ?? 0) > 0 },
                { label: t('Vendors with credit'), value: summary?.vendors_with_credit ?? 0, icon: Users, tone: 'violet', show: (summary?.vendors_with_credit ?? 0) > 0 },
            ]} />

            <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                    <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                        <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                        <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search by credit number, vendor, return number or reason')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                        {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                    </form>
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort vendor credits')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, text]) => <option key={value} value={value}>{t(`Sort: ${text}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                        <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                        <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                    </div>
                </div>
                <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Vendor credit views')}>{views.map(([value, text]) => <button key={text} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(text)}</button>)}</div>
                {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                    {select('vendor_id', t('Vendor'), vendors.map((vendor: any) => [String(vendor.id), vendor.name]), t('Any vendor'))}
                    {select('purchase_return_id', t('Purchase return'), purchaseReturns.map((item: any) => [String(item.id), item.return_number]), t('Any purchase return'))}
                    <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Credit date')}</span><DateRangePicker value={filters.date_range || ''} onChange={(value: string) => navigate({ date_range: value || '', page: 1 })} placeholder={t('Select date range')} /></label>
                    <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                </div>}
            </CardContent></Card>

            <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                <div className={`hidden gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid ${grid}`}><span>{t('Credit')}</span><span>{t('Vendor')}</span><span>{t('Date')}</span><span className="text-right">{t('Amount')}</span><span className="text-right">{t('Left to use')}</span><span>{t('Status')}</span><span /></div>
                <div className="divide-y">
                    {rows.map(note => {
                        const isDraft = note.status === 'draft';
                        const vendorName = note.vendor_details?.company_name || note.vendor?.name || t('Unknown vendor');
                        const used = Number(note.applied_amount || 0);
                        return <div key={note.id} role="button" tabIndex={0} onClick={() => open(note)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') open(note); }} className={`group grid cursor-pointer gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:items-center xl:px-6 xl:py-4 ${grid}`}>
                            <div className="flex min-w-0 items-center gap-3"><span className="flex xl:hidden 2xl:flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300"><FileMinus2 className="h-4 w-4" /></span><div className="min-w-0"><p className="break-words font-semibold leading-snug text-slate-900 dark:text-slate-100 group-hover:text-primary">{note.debit_note_number}</p>{note.reason && <p className="mt-0.5 line-clamp-2 break-words text-xs text-slate-600 dark:text-slate-300" title={note.reason}>{reasonText(note.reason)}</p>}</div></div>
                            <div className="min-w-0 space-y-1 text-sm text-slate-700 dark:text-slate-300"><p className="flex min-w-0 items-start gap-2"><Building2 className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-words font-medium text-slate-800 dark:text-slate-100">{vendorName}</span></p>{note.purchase_return?.return_number && <p className="flex min-w-0 items-start gap-2 text-xs text-slate-500 dark:text-slate-400" onClick={e => { if (can('view-purchase-return-invoices')) { e.stopPropagation(); router.get(route('purchase-returns.show', note.purchase_return.id)); } }}><Undo2 className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span className={`min-w-0 break-words ${can('view-purchase-return-invoices') ? 'hover:text-primary hover:underline' : ''}`}>{t('Return')} {note.purchase_return.return_number}</span></p>}</div>
                            <div className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="whitespace-nowrap">{note.debit_note_date ? formatDate(note.debit_note_date) : '-'}</span></div>
                            <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Amount')}</span><span><strong className="block whitespace-nowrap font-semibold tabular-nums text-slate-900 dark:text-slate-100">{amountText(note.total_amount, note.currency_code)}</strong>{used > 0 && <span className="block whitespace-nowrap text-xs text-slate-500 dark:text-slate-400">{t('Used')} {amountText(used, note.currency_code)}</span>}</span></div>
                            <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Left to use')}</span><strong className={`whitespace-nowrap font-semibold tabular-nums ${Number(note.balance_amount) > 0 && !isDraft ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-500 dark:text-slate-400'}`}>{amountText(note.balance_amount, note.currency_code)}</strong></div>
                            <div className="min-w-0"><Pill value={note.status || 'draft'} t={t} />{note.approved_by?.name && <p className="mt-1 truncate text-xs text-slate-500 dark:text-slate-400" title={note.approved_by.name}>{t('by')} {note.approved_by.name}</p>}</div>
                            <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                <RowButtons note={note} auth={auth} />
                                {isDraft && can('approve-debit-notes') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-950/40" title={t('Approve')} aria-label={t('Approve vendor credit')} onClick={() => router.post(route('account.debit-notes.approve', note.id), {}, { preserveScroll: true })}><CheckCircle2 className="h-4 w-4 text-emerald-600 dark:text-emerald-300" /></Button>}
                                {isDraft && can('delete-debit-notes') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete vendor credit')} onClick={() => openDeleteDialog(note.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                {can('view-debit-notes') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View vendor credit')} onClick={() => open(note)}><Eye className="h-4 w-4" /></Button>}
                            </div>
                        </div>;
                    })}
                    {!rows.length && <div className="p-14 text-center"><FileMinus2 className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No vendor credits found')}</p><p className="mt-1 text-sm text-muted-foreground">{search || activeView || activeFilterCount ? t('Adjust your search or filters.') : t('Create one here, or approve a purchase return and it is created for you.')}</p>{can('create-debit-notes') && <Button size="sm" className="mt-4" onClick={() => router.visit(route('account.debit-notes.create'))}><Plus className="mr-2 h-4 w-4" />{t('New vendor credit')}</Button>}</div>}
                </div>
                {(debitNotes?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={debitNotes} onPageChange={page => navigate({ page })} /></div>}
            </Card>
        </div>

        <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Vendor Credit')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
    </AuthenticatedLayout>;
}
