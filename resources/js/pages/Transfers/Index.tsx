import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowRight, ArrowRightLeft, ArrowUpAZ, Boxes, CalendarDays, ChevronDown, Filter, LoaderCircle, Package, Plus, Search, Trash2, X } from 'lucide-react';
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
import { formatDate } from '@/utils/helpers';
import Create from './create';

const sorts = [['created_at', 'Date added'], ['date', 'Transfer date'], ['quantity', 'Quantity']];
const filterKeys = ['from_warehouse', 'to_warehouse', 'date_range'];
const qty = (value: any) => Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });

export default function Index() {
    const { t } = useTranslation();
    const { transfers, warehouses = [], summary, auth }: any = usePage().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.search || filters.product_name || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [creating, setCreating] = useState(false);
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'transfers.destroy', defaultMessage: t('Are you sure you want to delete this transfer?') });
    useFlashMessages();

    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const rows = (transfers?.data || []) as any[];
    const total = Number(summary?.total ?? transfers?.total ?? 0);
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || 'desc';
    // "product_name" is the old search parameter; the page now always sends "search".
    const navigate = (extra: Record<string, string | number>) => router.get(route('transfers.index'), { ...filters, product_name: '', search: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ from_warehouse: '', to_warehouse: '', date_range: '', page: 1 });
    const warehouseOptions = (warehouses as any[]).map(warehouse => [String(warehouse.id), warehouse.name] as [string, string]);

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.search || filters.product_name || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('transfers.index'), { ...filters, product_name: '', search: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['transfers'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const select = (key: string, text: string, anyLabel: string) => (
        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{text}</span><select value={filters[key] || ''} onChange={e => navigate({ [key]: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{anyLabel}</option>{warehouseOptions.map(([value, name]) => <option key={value} value={value}>{name}</option>)}</select></label>
    );

    const pageActions = can('create-transfers') ? <Button size="sm" onClick={() => setCreating(true)}><Plus className="mr-2 h-4 w-4" />{t('New transfer')}</Button> : undefined;
    const grid = 'xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1.6fr)_112px_112px_56px]';

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Transfers') }]} pageTitle={t('Transfers')} pageActions={pageActions}>
        <Head title={t('Transfers')} />
        <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
            <SummaryCards label={t('Transfer summary')} cards={[
                { label: t('Transfers'), value: total, icon: ArrowRightLeft, tone: 'blue', show: total > 0 },
                { label: t('Transfers this month'), value: summary?.this_month ?? 0, icon: CalendarDays, tone: 'violet', show: (summary?.this_month ?? 0) > 0 },
                { label: t('Units moved this month'), value: qty(summary?.units_this_month), icon: Boxes, tone: 'emerald', show: Number(summary?.units_this_month ?? 0) > 0 },
                { label: t('Products moved this month'), value: summary?.products_this_month ?? 0, icon: Package, tone: 'amber', show: (summary?.products_this_month ?? 0) > 0 },
            ]} />

            <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                    <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                        <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                        <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search by product name or SKU')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                        {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                    </form>
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort transfers')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, text]) => <option key={value} value={value}>{t(`Sort: ${text}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                        <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                        <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                    </div>
                </div>
                {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                    {select('from_warehouse', t('From warehouse'), t('Any warehouse'))}
                    {select('to_warehouse', t('To warehouse'), t('Any warehouse'))}
                    <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Transfer date')}</span><DateRangePicker value={filters.date_range || ''} onChange={(value: string) => navigate({ date_range: value || '', page: 1 })} placeholder={t('Select date range')} /></label>
                    <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                </div>}
            </CardContent></Card>

            <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                <div className={`hidden gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid ${grid}`}><span>{t('Product')}</span><span>{t('From → to')}</span><span className="text-right">{t('Quantity')}</span><span>{t('Date')}</span><span /></div>
                <div className="divide-y">
                    {rows.map(transfer => <div key={transfer.id} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 xl:items-center xl:px-6 xl:py-4 ${grid}`}>
                        <div className="flex min-w-0 items-center gap-3"><span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300"><Package className="h-4 w-4" /></span><div className="min-w-0"><p className="break-words font-semibold leading-snug text-slate-900 dark:text-slate-100">{transfer.product?.name || t('Deleted product')}</p>{transfer.product?.sku && <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{t('SKU')} {transfer.product.sku}</p>}</div></div>
                        <div className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-700 dark:text-slate-300"><span className="min-w-0 break-words rounded-md bg-slate-100 dark:bg-white/10 px-2 py-0.5">{transfer.from_warehouse?.name || t('Deleted warehouse')}</span><ArrowRight className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-words rounded-md bg-blue-50 dark:bg-blue-950/40 px-2 py-0.5 text-blue-700 dark:text-blue-300">{transfer.to_warehouse?.name || t('Deleted warehouse')}</span></div>
                        <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Quantity')}</span><strong className="whitespace-nowrap font-semibold tabular-nums text-slate-900 dark:text-slate-100">{qty(transfer.quantity)}{transfer.product?.unit ? ` ${transfer.product.unit}` : ''}</strong></div>
                        <div className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="whitespace-nowrap">{transfer.date ? formatDate(transfer.date) : '-'}</span></div>
                        <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100">
                            {can('delete-transfers') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete transfer')} onClick={() => openDeleteDialog(transfer.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                        </div>
                    </div>)}
                    {!rows.length && <div className="p-14 text-center"><ArrowRightLeft className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No transfers found')}</p><p className="mt-1 text-sm text-muted-foreground">{search || activeFilterCount ? t('Adjust your search or filters.') : t('Move stock from one warehouse to another to see it here.')}</p>{can('create-transfers') && <Button size="sm" className="mt-4" onClick={() => setCreating(true)}><Plus className="mr-2 h-4 w-4" />{t('New transfer')}</Button>}</div>}
                </div>
                {(transfers?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={transfers} onPageChange={page => navigate({ page })} /></div>}
            </Card>
        </div>

        <Dialog open={creating} onOpenChange={setCreating}>
            {creating && <Create onSuccess={() => setCreating(false)} />}
        </Dialog>
        <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Transfer')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
    </AuthenticatedLayout>;
}
