import { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowLeft, ArrowLeftRight, CalendarDays, History, Package, PackageCheck, ShoppingBag, SlidersHorizontal, Undo2 } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, FilterSelect, IconTile, ListToolbar, Metric, Pill, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { formatCurrency } from '@/utils/helpers';

interface Movement {
    id: number;
    movement_date: string;
    created_at: string;
    movement_type: 'pos_sale' | 'pos_void' | 'adjustment' | 'goods_receipt' | 'goods_return';
    reference_id: number | null;
    reason: string | null;
    notes: string | null;
    quantity: string;
    total_cost: string;
    item: string;
    sku: string | null;
    unit: string | null;
    warehouse: string | null;
    sale_number: string | null;
    sale_id: number | null;
    menu_item: string | null;
    source_quantity: string | null;
}

interface Props {
    movements: { data: Movement[]; current_page: number; last_page: number; per_page: number; total: number; from: number; to: number };
    summary: { total: number; sold: number; sold_cost: number; voided: number; adjustments: number; receipts: number };
    filters: { date_from: string; date_to: string; warehouse_id: string | number; type: string; search: string; sort: string; direction: 'asc' | 'desc' };
    warehouses: Array<{ id: number; name: string }>;
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[130px_minmax(0,1.5fr)_140px_130px_100px_minmax(0,.9fr)_minmax(0,1.2fr)]';
const sorts: Array<[string, string]> = [['newest', 'Newest'], ['cost', 'Cost'], ['quantity', 'Quantity']];
const qty = (value: string | number) => Number(Number(value).toFixed(4));

export default function Movements() {
    const { t } = useTranslation();
    const { movements, summary, filters, warehouses } = usePage<Props>().props;
    useFlashMessages();

    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const filterCount = [filters.warehouse_id].filter(Boolean).length;
    const [showFilters, setShowFilters] = useState(filterCount > 0);

    const navigate = (extra: Record<string, string | number>) =>
        router.get(route('product-service.stock.movements'), { ...filters, ...extra }, { preserveState: true, replace: true });

    useEffect(() => {
        const term = search.trim();
        if (term === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('product-service.stock.movements'), { ...filters, search: term, page: 1 }, {
                preserveState: true, preserveScroll: true, replace: true, only: ['movements', 'summary', 'filters'], onFinish: () => setIsSearching(false),
            });
        }, term ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const typePill = (m: Movement) => {
        if (m.movement_type === 'pos_sale') return <Pill tone="blue">{t('Sold')}</Pill>;
        if (m.movement_type === 'pos_void') return <Pill tone="amber">{t('Sale voided')}</Pill>;
        if (m.movement_type === 'goods_receipt') return <Pill tone="emerald">{t('Goods receipt')}</Pill>;
        if (m.movement_type === 'goods_return') return <Pill tone="rose">{t('Goods return')}</Pill>;
        return <Pill tone="slate">{t('Adjustment')}</Pill>;
    };
    const typeIcon = (m: Movement) => (m.movement_type === 'pos_sale' ? ShoppingBag : m.movement_type === 'pos_void' ? Undo2 : SlidersHorizontal);
    const typeTone = (m: Movement) => (m.movement_type === 'pos_sale' ? 'blue' : m.movement_type === 'pos_void' ? 'amber' : 'slate') as 'blue' | 'amber' | 'slate';

    const dateRange = `${filters.date_from} - ${filters.date_to}`;

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Product & Service') },
                { label: t('Product Stock'), url: route('product-service.stock.index') },
                { label: t('Stock Movements') },
            ]}
            pageTitle={t('Stock Movements')}
            pageActions={<Button asChild size="sm" variant="outline"><Link href={route('product-service.stock.index')}><ArrowLeft className="mr-2 h-4 w-4" />{t('Back to stock')}</Link></Button>}
        >
            <Head title={t('Stock Movements')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Stock movement summary')} cards={[
                    { label: t('Movements'), value: summary.total, icon: ArrowLeftRight, tone: 'blue', show: summary.total > 0 },
                    { label: t('Cost of items sold (net)'), value: formatCurrency(summary.sold_cost), icon: ShoppingBag, tone: 'emerald', show: summary.sold > 0 },
                    { label: t('Adjustments'), value: summary.adjustments, icon: SlidersHorizontal, tone: 'violet', show: summary.adjustments > 0 },
                    { label: t('Goods receipts and returns'), value: summary.receipts, icon: PackageCheck, tone: 'emerald', show: summary.receipts > 0 },
                    { label: t('From voided sales'), value: summary.voided, icon: Undo2, tone: 'amber', highlight: true, show: summary.voided > 0 },
                ]} />

                <ListToolbar
                    searchValue={search}
                    onSearchChange={setSearch}
                    onSubmit={() => navigate({ search: search.trim(), page: 1 })}
                    searching={isSearching}
                    searchPlaceholder={t('Search by item, code, sale or document number')}
                    sorts={sorts}
                    sort={filters.sort}
                    direction={filters.direction}
                    sortLabel={t('Sort movements')}
                    onSort={value => navigate({ sort: value, page: 1 })}
                    onDirection={() => navigate({ direction: filters.direction === 'desc' ? 'asc' : 'desc' })}
                    filterCount={filterCount}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(value => !value)}
                    tabs={[
                        { value: 'all', label: t('All movements') },
                        { value: 'pos_sale', label: t('Sold') },
                        { value: 'pos_void', label: t('Sale voided') },
                        { value: 'adjustment', label: t('Adjustments') },
                        { value: 'goods_receipt', label: t('Goods receipts') },
                        { value: 'goods_return', label: t('Goods returns') },
                    ]}
                    activeTab={filters.type}
                    onTab={value => navigate({ type: value, page: 1 })}
                    tabsLabel={t('Movement types')}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto]"
                    filters={<>
                        <label className="space-y-1.5">
                            <span className="text-xs font-medium text-muted-foreground">{t('Date range')}</span>
                            <DateRangePicker value={dateRange} placeholder={t('Select date range')} onChange={(value: string) => {
                                const [from = '', to = ''] = (value || '').split(' - ');
                                if (from && to) navigate({ date_from: from, date_to: to, page: 1 });
                            }} />
                        </label>
                        <FilterSelect label={t('Warehouse')} value={String(filters.warehouse_id || '')} anyLabel={t('All warehouses')}
                            options={warehouses.map(w => [String(w.id), w.name] as [string, string])} onChange={value => navigate({ warehouse_id: value, page: 1 })} />
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!filterCount} onClick={() => navigate({ warehouse_id: '', page: 1 })}>{t('Clear filters')}</Button>
                    </>}
                />

                <TableCard
                    gridClass={GRID}
                    headers={[
                        { label: t('Date') }, { label: t('Item') }, { label: t('Type') }, { label: t('Quantity'), right: true },
                        { label: t('Cost'), right: true }, { label: t('Warehouse') }, { label: t('Reference') },
                    ]}
                    isEmpty={!movements.data.length}
                    empty={<EmptyList icon={History} title={t('No stock movements in this period')} description={t('Change the dates or filters.')} />}
                    footer={movements.total > 0 ? <Pagination data={movements} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {movements.data.map(m => (
                        <TableRow key={m.id} gridClass={GRID}>
                            <div className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                                <CalendarDays className="h-3.5 w-3.5 shrink-0 text-slate-400" />
                                <div><div className="whitespace-nowrap">{m.movement_date?.substring(0, 10)}</div>
                                    <div className="text-xs text-slate-500 dark:text-slate-400">{new Date(m.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}</div></div>
                            </div>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={m.movement_type === 'adjustment' ? typeIcon(m) : Package} tone={typeTone(m)} />
                                <RowTitle title={m.item} subtitle={m.sku} />
                            </div>
                            <div>{typePill(m)}</div>
                            <div className="flex justify-between text-sm xl:block xl:text-right">
                                <span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Quantity')}</span>
                                <span className={`whitespace-nowrap font-semibold tabular-nums ${Number(m.quantity) < 0 ? 'text-rose-600 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-300'}`}>
                                    {Number(m.quantity) > 0 ? '+' : ''}{qty(m.quantity)} {m.unit ?? ''}
                                </span>
                            </div>
                            <Metric label={t('Cost')}>{formatCurrency(Number(m.total_cost))}</Metric>
                            <div className="min-w-0 truncate text-sm text-slate-700 dark:text-slate-300">{m.warehouse ?? '-'}</div>
                            <div className="min-w-0 text-sm">
                                {m.sale_number ? (
                                    <>
                                        <Link href={route('pos.show', m.sale_id as number)} className="font-medium text-blue-600 dark:text-blue-300 hover:underline">{m.sale_number}</Link>
                                        {m.menu_item && <p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{qty(m.source_quantity ?? 0)} × {m.menu_item}</p>}
                                    </>
                                ) : (
                                    <>
                                        <p className="truncate font-medium text-slate-700 dark:text-slate-300">{m.reason ?? '-'}</p>
                                        {m.notes && (m.reference_id && (m.movement_type === 'goods_receipt' || m.movement_type === 'goods_return')
                                            ? <Link href={route('goods-receipts.show', m.reference_id)} className="mt-0.5 block truncate text-xs text-blue-600 dark:text-blue-300 hover:underline" title={m.notes}>{m.notes}</Link>
                                            : <p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400" title={m.notes}>{m.notes}</p>)}
                                    </>
                                )}
                            </div>
                        </TableRow>
                    ))}
                </TableCard>
            </div>
        </AuthenticatedLayout>
    );
}
