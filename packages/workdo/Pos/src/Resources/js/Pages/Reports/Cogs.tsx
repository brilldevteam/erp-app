import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ChevronDown, Coffee, Download, Layers, Package, Percent, TrendingUp, Wallet } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { EmptyList, IconTile, ListToolbar, Metric, Pill, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { formatCurrency } from '@/utils/helpers';

interface SoldRow {
    id: number; name: string; sku: string | null; orders: number; last_sold: string; quantity: number;
    revenue: number; cost: number; profit: number; margin_percent: number; uses_recipe: boolean;
}
interface ConsumptionRow {
    id: number; name: string; sku: string | null; unit: string | null;
    quantity: number; average_cost: number; cost: number;
}
interface Props {
    filters: { date_from: string; date_to: string; warehouse_id: number | null };
    warehouses: { id: number; name: string }[];
    summary: { items_sold: number; revenue: number; cogs: number; gross_profit: number; margin_percent: number };
    sold: SoldRow[];
    consumption: ConsumptionRow[];
    [key: string]: unknown;
}

const SOLD_GRID = 'xl:grid-cols-[minmax(0,1.7fr)_120px_80px_96px_130px_130px_130px_100px]';
const USED_GRID = 'xl:grid-cols-[minmax(0,1.8fr)_170px_160px_140px_minmax(0,1fr)]';
const qty = (n: number) => Number(n.toFixed(4)).toLocaleString(undefined, { maximumFractionDigits: 4 });

const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
function presetRange(kind: string): [string, string] {
    const now = new Date();
    let from = new Date(now);
    let to = new Date(now);
    if (kind === 'yesterday') { from.setDate(from.getDate() - 1); to = new Date(from); }
    if (kind === 'week') { from.setDate(from.getDate() - ((from.getDay() + 6) % 7)); } // the week starts on Monday
    if (kind === 'month') { from = new Date(now.getFullYear(), now.getMonth(), 1); }
    return [iso(from), iso(to)];
}
const presets = ['today', 'yesterday', 'week', 'month'];

export default function Cogs() {
    const { t } = useTranslation();
    const { filters, warehouses, summary, sold, consumption } = usePage<Props>().props;

    const warehouse = filters.warehouse_id ? String(filters.warehouse_id) : '';
    const go = (from: string, to: string, w: string = warehouse) =>
        router.get(route('pos.reports.cogs'), { date_from: from, date_to: to, ...(w ? { warehouse_id: w } : {}) }, { preserveState: true, preserveScroll: true });

    const activePreset = presets.find(kind => {
        const [from, to] = presetRange(kind);
        return from === filters.date_from && to === filters.date_to;
    }) ?? '';

    const fmtDate = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    const periodLabel = filters.date_from === filters.date_to ? fmtDate(filters.date_from) : `${fmtDate(filters.date_from)} – ${fmtDate(filters.date_to)}`;
    const totalCost = consumption.reduce((sum, r) => sum + r.cost, 0);

    // Excel-friendly CSV of both tables for the selected period.
    const exportCsv = () => {
        const esc = (v: unknown) => `"${String(v ?? '').replace(/"/g, '""')}"`;
        const lines = [
            [t('Items sold')],
            [t('Item'), t('SKU'), t('Last sale date'), t('Orders'), t('Quantity'), t('Sales'), t('COGS'), t('Profit'), t('Margin %')],
            ...sold.map(r => [r.name, r.sku, r.last_sold, r.orders, r.quantity, r.revenue, r.cost, r.profit, r.margin_percent]),
            [],
            [t('Raw material consumption')],
            [t('Raw material'), t('SKU'), t('Unit'), t('Quantity used'), t('Average cost'), t('Total cost')],
            ...consumption.map(r => [r.name, r.sku, r.unit, r.quantity, r.average_cost, r.cost]),
        ];
        const blob = new Blob(['﻿' + lines.map(l => l.map(esc).join(',')).join('\n')], { type: 'text/csv;charset=utf-8;' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `cogs-report-${filters.date_from}-to-${filters.date_to}.csv`;
        a.click();
        URL.revokeObjectURL(a.href);
    };

    const marginTone = (percent: number) => (percent >= 50 ? 'emerald' : percent >= 25 ? 'amber' : 'rose') as 'emerald' | 'amber' | 'rose';
    const titleRow = (title: string) => (
        <>
            <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">{title}</h3>
            <span className="text-xs font-medium text-slate-500 dark:text-slate-400">{periodLabel}</span>
        </>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('POS'), url: route('pos.index') }, { label: t('COGS Report') }]}
            pageTitle={t('Cost of Goods Sold Report')}
        >
            <Head title={t('COGS Report')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('COGS summary')} cards={[
                    { label: t('Items sold'), value: qty(summary.items_sold), icon: Coffee, tone: 'blue' },
                    { label: t('Sales'), value: formatCurrency(summary.revenue), icon: Wallet, tone: 'emerald' },
                    { label: t('Cost of goods sold'), value: formatCurrency(summary.cogs), icon: Layers, tone: 'amber' },
                    {
                        label: t('Gross profit'),
                        value: <>{formatCurrency(summary.gross_profit)} <span className="inline-flex items-center gap-0.5 text-xs font-medium text-muted-foreground"><Percent className="h-3 w-3" />{summary.margin_percent}</span></>,
                        icon: TrendingUp, tone: 'violet',
                    },
                ]} />

                <ListToolbar
                    hideSearch
                    searchValue=""
                    onSearchChange={() => undefined}
                    searchPlaceholder=""
                    leading={
                        <div className="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                            <div className="w-full sm:w-72">
                                <DateRangePicker
                                    value={`${filters.date_from} - ${filters.date_to}`}
                                    placeholder={t('Select date range')}
                                    onChange={(value: string) => {
                                        const [from = '', to = ''] = (value || '').split(' - ');
                                        if (from && to) go(from, to);
                                    }}
                                />
                            </div>
                            <label className="relative min-w-[180px] flex-1 sm:flex-none">
                                <span className="sr-only">{t('Warehouse')}</span>
                                <select value={warehouse} onChange={e => go(filters.date_from, filters.date_to, e.target.value)} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-56">
                                    <option value="">{t('All warehouses')}</option>
                                    {warehouses.map(w => <option key={w.id} value={w.id}>{w.name}</option>)}
                                </select>
                                <ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" />
                            </label>
                        </div>
                    }
                    actions={<Button variant="outline" className="h-10 rounded-lg" onClick={exportCsv}><Download className="mr-2 h-4 w-4" />{t('Export')}</Button>}
                    tabs={[
                        { value: 'today', label: t('Today') },
                        { value: 'yesterday', label: t('Yesterday') },
                        { value: 'week', label: t('This week') },
                        { value: 'month', label: t('This month') },
                    ]}
                    activeTab={activePreset}
                    onTab={value => { const [from, to] = presetRange(value); go(from, to); }}
                    tabsLabel={t('Report period')}
                />

                <TableCard
                    title={titleRow(t('Finished products sold (item-wise)'))}
                    gridClass={SOLD_GRID}
                    headers={[
                        { label: t('Item') }, { label: t('Last sale date') }, { label: t('Orders'), right: true }, { label: t('Qty sold'), right: true },
                        { label: t('Sales'), right: true }, { label: t('COGS'), right: true }, { label: t('Profit'), right: true }, { label: t('Margin'), right: true },
                    ]}
                    isEmpty={!sold.length}
                    empty={<EmptyList icon={Coffee} title={t('No sales in this period')} description={t('Change the dates or warehouse.')} />}
                >
                    {sold.map(row => (
                        <TableRow key={row.id} gridClass={SOLD_GRID}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={Coffee} tone={row.uses_recipe ? 'emerald' : 'slate'} />
                                <RowTitle title={row.name} subtitle={row.sku} note={!row.uses_recipe ? t('No recipe, purchase price used') : undefined} />
                            </div>
                            <div className="flex justify-between text-sm text-slate-700 dark:text-slate-300 xl:block"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Last sale date')}</span><span className="whitespace-nowrap">{row.last_sold}</span></div>
                            <Metric label={t('Orders')}>{row.orders}</Metric>
                            <Metric label={t('Qty sold')}>{qty(row.quantity)}</Metric>
                            <Metric label={t('Sales')}>{formatCurrency(row.revenue)}</Metric>
                            <Metric label={t('COGS')}>{formatCurrency(row.cost)}</Metric>
                            <div className="flex justify-between text-sm xl:block xl:text-right">
                                <span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Profit')}</span>
                                <strong className={`whitespace-nowrap font-semibold tabular-nums ${row.profit < 0 ? 'text-rose-600 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-300'}`}>{formatCurrency(row.profit)}</strong>
                            </div>
                            <div className="flex justify-between text-sm xl:block xl:text-right">
                                <span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Margin')}</span>
                                <Pill tone={marginTone(row.margin_percent)}>{row.margin_percent}%</Pill>
                            </div>
                        </TableRow>
                    ))}
                </TableCard>

                <TableCard
                    title={titleRow(t('Raw material consumption'))}
                    gridClass={USED_GRID}
                    headers={[
                        { label: t('Raw material') }, { label: t('Quantity used'), right: true }, { label: t('Average cost'), right: true },
                        { label: t('Total cost'), right: true }, { label: t('Share of COGS') },
                    ]}
                    isEmpty={!consumption.length}
                    empty={<EmptyList icon={Layers} title={t('No raw materials used in this period')} description={t('Sales of items with a recipe will show here.')} />}
                >
                    {consumption.map(row => {
                        const share = totalCost > 0 ? (row.cost / totalCost) * 100 : 0;
                        return (
                            <TableRow key={row.id} gridClass={USED_GRID}>
                                <div className="flex min-w-0 items-center gap-3.5">
                                    <IconTile icon={Package} tone="blue" />
                                    <RowTitle title={row.name} subtitle={row.sku} />
                                </div>
                                <Metric label={t('Quantity used')}>{qty(row.quantity)} <span className="font-medium text-slate-500 dark:text-slate-400">{row.unit ?? ''}</span></Metric>
                                <Metric label={t('Average cost')}>{formatCurrency(row.average_cost)}<span className="font-medium text-slate-500 dark:text-slate-400">{row.unit ? ` / ${row.unit}` : ''}</span></Metric>
                                <Metric label={t('Total cost')}>{formatCurrency(row.cost)}</Metric>
                                <div className="flex items-center gap-3">
                                    <div className="h-2 min-w-0 flex-1 overflow-hidden rounded-full bg-slate-100 dark:bg-white/5"><div className="h-full rounded-full bg-blue-500" style={{ width: `${Math.max(share, 1)}%` }} /></div>
                                    <span className="w-12 text-right text-xs font-medium tabular-nums text-slate-600 dark:text-slate-300">{share.toFixed(1)}%</span>
                                </div>
                            </TableRow>
                        );
                    })}
                </TableCard>
            </div>
        </AuthenticatedLayout>
    );
}
