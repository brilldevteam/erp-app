import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, Users, CalendarDays, CheckCheck, CheckCircle2, ChevronDown, Eye, FileText, Filter, LoaderCircle, Package, Plus, Search, Trash2, Undo2, Wallet, Warehouse, X } from 'lucide-react';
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

const statuses = ['draft', 'approved', 'completed'];
const tones: Record<string, [string, string]> = {
    draft: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
    approved: ['border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300', 'bg-blue-500'],
    completed: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    cancelled: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
};
const reasons: Array<[string, string]> = [['defective', 'Defective'], ['wrong_item', 'Wrong item'], ['damaged', 'Damaged'], ['excess_quantity', 'Excess quantity'], ['other', 'Other']];
const reasonLabel = (value?: string) => reasons.find(([key]) => key === value)?.[1] || (value ? value.replaceAll('_', ' ') : '');
const sorts = [['created_at', 'Date added'], ['return_date', 'Return date'], ['total_amount', 'Amount'], ['return_number', 'Return number']];
const filterKeys = ['customer_id', 'warehouse_id', 'reason', 'date_range'];
const label = (value: string) => value.replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());
// Amount in the return's own currency when it has one, otherwise in the company currency.
const amountText = (value: any, currency?: string | null) => currency
    ? `${Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`
    : formatCurrency(value);
const quantity = (value: any) => Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });

function Pill({ value, t }: { value: string; t: (key: string) => string }) {
    const tone = tones[value] || tones.draft;
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{t(label(value))}</span>;
}

export default function Index() {
    const { t } = useTranslation();
    const { returns, customers = [], warehouses = [], summary, auth }: any = usePage().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'sales-returns.destroy', defaultMessage: t('Are you sure you want to delete this invoice return?') });
    const pageButtons = usePageButtons('salesReturnBtn', 'Sales Return data');
    useFlashMessages();

    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const rows = (returns?.data || []) as any[];
    const total = Number(summary?.total ?? returns?.total ?? 0);
    const activeView = filters.status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || 'desc';
    const navigate = (extra: Record<string, string | number>) => router.get(route('sales-returns.index'), { ...filters, search: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ customer_id: '', warehouse_id: '', reason: '', date_range: '', page: 1 });
    const views: Array<[string, string]> = [['', 'All returns'], ...statuses.map(value => [value, label(value)] as [string, string])];
    const open = (item: any) => { if (can('view-sales-return-invoices')) router.get(route('sales-returns.show', item.id)); };

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('sales-returns.index'), { ...filters, search: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['returns'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const select = (key: string, text: string, options: Array<[string, string]>, anyLabel: string) => (
        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{text}</span><select value={filters[key] || ''} onChange={e => navigate({ [key]: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{anyLabel}</option>{options.map(([value, name]) => <option key={value} value={value}>{name}</option>)}</select></label>
    );

    const pageActions = (can('create-sales-return-invoices') || pageButtons.length > 0) ? <div className="flex gap-2">
        {pageButtons.map((button: any) => <div key={button.id}>{button.component}</div>)}
        {can('create-sales-return-invoices') && <Button size="sm" onClick={() => router.visit(route('sales-returns.create'))}><Plus className="mr-2 h-4 w-4" />{t('New return')}</Button>}
    </div> : undefined;

    const grid = 'xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1.3fr)_100px_minmax(0,1.1fr)_112px_104px_100px]';

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Invoice Returns') }]} pageTitle={t('Invoice Returns')} pageActions={pageActions}>
        <Head title={t('Invoice Returns')} />
        <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
            <SummaryCards label={t('Invoice return summary')} cards={[
                { label: t('Invoice returns'), value: total, icon: Undo2, tone: 'blue', show: total > 0 },
                { label: t('Waiting for approval'), value: summary?.to_approve ?? 0, icon: CheckCircle2, tone: 'amber', highlight: true, show: (summary?.to_approve ?? 0) > 0 },
                { label: t('Approved, not completed'), value: summary?.to_complete ?? 0, icon: CheckCheck, tone: 'violet', show: (summary?.to_complete ?? 0) > 0 },
                { label: t('Returned this month'), value: formatCurrency(summary?.returned_this_month ?? 0), icon: Wallet, tone: 'emerald', show: Number(summary?.returned_this_month ?? 0) > 0 },
            ]} />

            <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                    <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                        <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                        <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search by return number, customer or invoice number')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                        {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                    </form>
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort invoice returns')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, text]) => <option key={value} value={value}>{t(`Sort: ${text}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                        <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                        <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                    </div>
                </div>
                <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Invoice return views')}>{views.map(([value, text]) => <button key={text} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(text)}</button>)}</div>
                {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_1fr_auto]">
                    {can('manage-users') && select('customer_id', t('Customer'), customers.map((customer: any) => [String(customer.id), customer.name]), t('Any customer'))}
                    {can('manage-warehouses') && select('warehouse_id', t('Warehouse'), warehouses.map((warehouse: any) => [String(warehouse.id), warehouse.name]), t('Any warehouse'))}
                    {select('reason', t('Reason'), reasons.map(([value, text]) => [value, t(text)]), t('Any reason'))}
                    <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Return date')}</span><DateRangePicker value={filters.date_range || ''} onChange={(value: string) => navigate({ date_range: value || '', page: 1 })} placeholder={t('Select date range')} /></label>
                    <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                </div>}
            </CardContent></Card>

            <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                <div className={`hidden gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid ${grid}`}><span>{t('Return')}</span><span>{t('Customer')}</span><span>{t('Date')}</span><span>{t('Items returned')}</span><span className="text-right">{t('Amount')}</span><span>{t('Status')}</span><span /></div>
                <div className="divide-y">
                    {rows.map(item => {
                        const isDraft = item.status === 'draft';
                        const customerName = item.customer_details?.company_name || item.customer?.name || t('Unknown customer');
                        const lines = (item.items || []) as any[];
                        return <div key={item.id} role="button" tabIndex={0} onClick={() => open(item)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') open(item); }} className={`group grid cursor-pointer gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:items-center xl:px-6 xl:py-4 ${grid}`}>
                            <div className="flex min-w-0 items-center gap-3"><span className="flex xl:hidden 2xl:flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300"><Undo2 className="h-4 w-4" /></span><div className="min-w-0"><p className="break-words font-semibold leading-snug text-slate-900 dark:text-slate-100 group-hover:text-primary">{item.return_number}</p>{item.reason && <p className="mt-0.5 break-words text-xs font-medium text-slate-600 dark:text-slate-300">{t(reasonLabel(item.reason))}</p>}</div></div>
                            <div className="min-w-0 space-y-1 text-sm text-slate-700 dark:text-slate-300"><p className="flex min-w-0 items-start gap-2"><Users className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-words font-medium text-slate-800 dark:text-slate-100">{customerName}</span></p>{item.original_invoice?.invoice_number && <p className="flex min-w-0 items-start gap-2 text-xs text-slate-500 dark:text-slate-400"><FileText className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-words">{t('Invoice')} {item.original_invoice.invoice_number}</span></p>}<p className="flex min-w-0 items-start gap-2 text-xs text-slate-500 dark:text-slate-400"><Warehouse className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-words">{item.warehouse?.name || t('No warehouse')}</span></p></div>
                            <div className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="whitespace-nowrap">{item.return_date ? formatDate(item.return_date) : '-'}</span></div>
                            <div className="min-w-0 space-y-0.5 text-sm text-slate-700 dark:text-slate-300">
                                {lines.slice(0, 2).map((line, index) => <p key={line.id ?? index} className="flex min-w-0 items-start gap-2"><Package className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 line-clamp-2 break-words" title={line.product?.name || ''}>{line.product?.name || t('Item')}</span><span className="shrink-0 whitespace-nowrap tabular-nums text-slate-500 dark:text-slate-400">× {quantity(line.return_quantity)}</span></p>)}
                                {lines.length > 2 && <p className="pl-[22px] text-xs text-slate-500 dark:text-slate-400">{t('+{{count}} more', { count: lines.length - 2 })}</p>}
                                {!lines.length && <p className="text-xs text-slate-500 dark:text-slate-400">{t('No items')}</p>}
                            </div>
                            <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Amount')}</span><strong className="whitespace-nowrap font-semibold tabular-nums text-slate-900 dark:text-slate-100">{amountText(item.total_amount, item.currency_code)}</strong></div>
                            <div className="min-w-0"><Pill value={item.status || 'draft'} t={t} /></div>
                            <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                {isDraft && can('approve-sales-returns-invoices') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-950/40" title={t('Approve')} aria-label={t('Approve return')} onClick={() => router.post(route('sales-returns.approve', item.id), {}, { preserveScroll: true })}><CheckCircle2 className="h-4 w-4 text-emerald-600 dark:text-emerald-300" /></Button>}
                                {item.status === 'approved' && can('complete-sales-returns-invoices') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-blue-50 dark:hover:bg-blue-950/40" title={t('Complete')} aria-label={t('Complete return')} onClick={() => router.post(route('sales-returns.complete', item.id), {}, { preserveScroll: true })}><CheckCheck className="h-4 w-4 text-blue-600 dark:text-blue-300" /></Button>}
                                {isDraft && can('delete-sales-return-invoices') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete return')} onClick={() => openDeleteDialog(item.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                {can('view-sales-return-invoices') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View return')} onClick={() => open(item)}><Eye className="h-4 w-4" /></Button>}
                            </div>
                        </div>;
                    })}
                    {!rows.length && <div className="p-14 text-center"><Undo2 className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No invoice returns found')}</p><p className="mt-1 text-sm text-muted-foreground">{search || activeView || activeFilterCount ? t('Adjust your search or filters.') : t('Get started by creating your first invoice return.')}</p>{can('create-sales-return-invoices') && <Button size="sm" className="mt-4" onClick={() => router.visit(route('sales-returns.create'))}><Plus className="mr-2 h-4 w-4" />{t('New return')}</Button>}</div>}
                </div>
                {(returns?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={returns} onPageChange={page => navigate({ page })} /></div>}
            </Card>
        </div>

        <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Invoice Return')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
    </AuthenticatedLayout>;
}
