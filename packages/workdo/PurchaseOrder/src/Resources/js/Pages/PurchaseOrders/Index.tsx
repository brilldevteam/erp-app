import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, CalendarDays, ChevronDown, ChevronRight, Clock3, Download, FileClock, Filter, LoaderCircle, Plus, ReceiptText, Search, ShoppingCart, Trash2, Truck, Warehouse, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { formatDate } from '@/utils/helpers';

const orderStatuses = ['draft', 'pending_approval', 'approved', 'issued', 'closed', 'rejected', 'cancelled'];
const tones: Record<string, [string, string]> = {
    draft: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
    pending_approval: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    approved: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    issued: ['border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300', 'bg-blue-500'],
    closed: ['border-slate-200 dark:border-white/10 bg-slate-100 dark:bg-white/5 text-slate-700 dark:text-slate-300', 'bg-slate-500'],
    rejected: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
    cancelled: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
    unbilled: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
    partially_billed: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    billed: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
};
const sorts = [['created_at', 'Date added'], ['order_date', 'Order date'], ['expected_delivery_date', 'Delivery date'], ['total_amount', 'Total amount'], ['purchase_order_number', 'PO number']];
const filterKeys = ['vendor_id', 'warehouse_id', 'billing_status', 'date_range'];
const label = (value: string) => value.replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());
const money = (value: any, currency?: string) => `${Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}${currency ? ` ${currency}` : ''}`;

// Dates come as plain "YYYY-MM-DD" or a UTC timestamp of local midnight; read them as a local calendar day.
function day(value?: string | null) {
    const raw = String(value || '');
    const plain = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    const parsed = plain ? new Date(Number(plain[1]), Number(plain[2]) - 1, Number(plain[3])) : new Date(raw);
    if (!raw || Number.isNaN(parsed.getTime())) return null;
    return new Date(parsed.getFullYear(), parsed.getMonth(), parsed.getDate());
}

function Pill({ value, t }: { value: string; t: (key: string) => string }) {
    const tone = tones[value] || tones.draft;
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{t(label(value))}</span>;
}

export default function Index({ orders, vendors = [], warehouses = [], summary }: any) {
    const { t } = useTranslation();
    const { auth }: any = usePage().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'purchase-orders.destroy', defaultMessage: t('Are you sure you want to delete this purchase order? This cannot be undone.') });

    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const rows = (orders?.data || []) as any[];
    const orderTotal = Number(summary?.total ?? orders?.total ?? 0);
    const activeView = filters.order_status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || 'desc';
    const navigate = (extra: Record<string, string | number>) => router.get(route('purchase-orders.index'), { ...filters, search: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ vendor_id: '', warehouse_id: '', billing_status: '', date_range: '', page: 1 });
    const open = (order: any) => { if (can('view-purchase-orders')) router.visit(route('purchase-orders.show', order.id)); };
    // A draft, or a cancelled order that was never billed (the server also checks it has no bill links).
    const deletable = (order: any) => order.order_status === 'draft' || (order.order_status === 'cancelled' && order.billing_status === 'unbilled');
    const views: Array<[string, string]> = [['', 'All orders'], ...orderStatuses.map(value => [value, label(value)] as [string, string])];

    const today = new Date();
    today.setHours(0, 0, 0, 0);

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('purchase-orders.index'), { ...filters, search: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['orders'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const select = (key: string, text: string, options: Array<[string, string]>, anyLabel: string) => (
        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{text}</span><select value={filters[key] || ''} onChange={e => navigate({ [key]: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{anyLabel}</option>{options.map(([value, name]) => <option key={value} value={value}>{name}</option>)}</select></label>
    );

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Purchase Orders') }]} pageTitle={t('Purchase Orders')} pageActions={can('create-purchase-orders') ? <Button size="sm" onClick={() => router.visit(route('purchase-orders.create'))}><Plus className="mr-2 h-4 w-4" />{t('New purchase order')}</Button> : undefined}>
        <Head title={t('Purchase Orders')} />
        <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
            <SummaryCards label={t('Purchase order summary')} cards={[
                { label: t('Purchase orders'), value: orderTotal, icon: ShoppingCart, tone: 'blue', show: orderTotal > 0 },
                { label: t('Waiting for approval'), value: summary?.pending_approval ?? 0, icon: Clock3, tone: 'amber', highlight: true, show: (summary?.pending_approval ?? 0) > 0 },
                { label: t('To be billed'), value: summary?.to_bill ?? 0, icon: ReceiptText, tone: 'violet', show: (summary?.to_bill ?? 0) > 0 },
                { label: t('Late deliveries'), value: summary?.late ?? 0, icon: Truck, tone: 'rose', highlight: true, show: (summary?.late ?? 0) > 0 },
            ]} />

            <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                    <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                        <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                        <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search by PO number or vendor')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                        {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                    </form>
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort purchase orders')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, text]) => <option key={value} value={value}>{t(`Sort: ${text}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                        <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                        <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                    </div>
                </div>
                <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Purchase order views')}>{views.map(([value, text]) => <button key={text} role="tab" aria-selected={activeView === value} onClick={() => navigate({ order_status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(text)}</button>)}</div>
                {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_1fr_auto]">
                    {select('vendor_id', t('Vendor'), vendors.map((vendor: any) => [String(vendor.id), vendor.name]), t('Any vendor'))}
                    {select('warehouse_id', t('Warehouse'), warehouses.map((warehouse: any) => [String(warehouse.id), warehouse.name]), t('Any warehouse'))}
                    {select('billing_status', t('Billing status'), ['unbilled', 'partially_billed', 'billed'].map(value => [value, t(label(value))]), t('Any billing status'))}
                    <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Order date')}</span><DateRangePicker value={filters.date_range || ''} onChange={(value: string) => navigate({ date_range: value || '', page: 1 })} /></label>
                    <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                </div>}
            </CardContent></Card>

            <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                <div className="hidden grid-cols-[minmax(0,1.4fr)_minmax(0,.8fr)_minmax(0,1fr)_140px_minmax(0,1fr)_104px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Purchase order')}</span><span>{t('Warehouse')}</span><span>{t('Ordered → delivery')}</span><span className="text-right">{t('Total')}</span><span>{t('Status')}</span><span /></div>
                <div className="divide-y">
                    {rows.map(order => {
                        const delivery = day(order.expected_delivery_date);
                        const late = Boolean(delivery && delivery < today && !['closed', 'cancelled', 'rejected'].includes(order.order_status));
                        return <div key={order.id} role="button" tabIndex={0} onClick={() => open(order)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') open(order); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.4fr)_minmax(0,.8fr)_minmax(0,1fr)_140px_minmax(0,1fr)_104px] xl:items-center xl:px-6 xl:py-4 ${can('view-purchase-orders') ? 'cursor-pointer' : ''}`}>
                            <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300"><ShoppingCart className="h-5 w-5" /></span><div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary">{order.purchase_order_number}</p><p className="mt-0.5 line-clamp-2 break-words text-xs text-slate-500 dark:text-slate-400" title={order.vendor?.name || ''}>{order.vendor?.name || t('No vendor')}</p></div></div>
                            <div className="flex min-w-0 items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><Warehouse className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="truncate" title={order.warehouse?.name || ''}>{order.warehouse?.name || t('No warehouse')}</span></div>
                            <div className="min-w-0 text-sm text-slate-700 dark:text-slate-300"><p className="flex items-start gap-2"><CalendarDays className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span><span className="whitespace-nowrap">{order.order_date ? formatDate(order.order_date) : '-'}</span> → <span className={`whitespace-nowrap ${late ? 'font-medium text-rose-600 dark:text-rose-300' : ''}`}>{order.expected_delivery_date ? formatDate(order.expected_delivery_date) : t('no date')}</span></span></p>{late && <p className="mt-0.5 pl-[22px] text-xs font-medium text-rose-600 dark:text-rose-300">{t('Delivery late')}</p>}</div>
                            <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Total')}</span><strong className="font-semibold tabular-nums text-slate-900 dark:text-slate-100">{money(order.total_amount, order.currency_code)}</strong></div>
                            <div className="flex flex-wrap items-center gap-1.5"><Pill value={order.order_status || 'draft'} t={t} /><Pill value={order.billing_status || 'unbilled'} t={t} /></div>
                            <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Download LPO')} aria-label={t('Download LPO')} onClick={() => window.open(route('purchase-orders.print', order.id) + '?download=pdf', '_blank')}><Download className="h-4 w-4" /></Button>
                                {deletable(order) && can('delete-purchase-orders') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete purchase order')} onClick={() => openDeleteDialog(order.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                {can('view-purchase-orders') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Open')} aria-label={t('Open purchase order')} onClick={() => open(order)}><ChevronRight className="h-4 w-4" /></Button>}
                            </div>
                        </div>;
                    })}
                    {!rows.length && <div className="p-14 text-center"><FileClock className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No purchase orders found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or create a new purchase order.')}</p>{can('create-purchase-orders') && <Button size="sm" className="mt-4" onClick={() => router.visit(route('purchase-orders.create'))}><Plus className="mr-2 h-4 w-4" />{t('New purchase order')}</Button>}</div>}
                </div>
                {(orders?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={orders} onPageChange={page => navigate({ page })} /></div>}
            </Card>
        </div>
        <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Purchase Order')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
    </AuthenticatedLayout>;
}
