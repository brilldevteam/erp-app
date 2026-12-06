import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ChevronDown, Download, Layers, Package, Receipt, TrendingUp } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { EmptyList, IconTile, ListToolbar, Metric, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { formatCurrency } from '@/utils/helpers';

interface MaterialRow {
    id: number; name: string; sku: string | null; unit: string | null; orders: number; last_used: string;
    used_in: string[]; quantity: number; average_cost: number; cost: number;
}
interface Props {
    filters: { date_from: string; date_to: string; warehouse_id: number | null };
    warehouses: { id: number; name: string }[];
    summary: { materials: number; orders: number; total_cost: number; top_name: string | null; top_share: number };
    materials: MaterialRow[];
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.7fr)_120px_80px_130px_140px_120px_minmax(140px,0.8fr)]';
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

export default function RawMaterials() {
    const { t } = useTranslation();
    const { filters, warehouses, summary, materials } = usePage<Props>().props;

    const warehouse = filters.warehouse_id ? String(filters.warehouse_id) : '';
    const go = (from: string, to: string, w: string = warehouse) =>
        router.get(route('pos.reports.raw-materials'), { date_from: from, date_to: to, ...(w ? { warehouse_id: w } : {}) }, { preserveState: true, preserveScroll: true });

    const activePreset = presets.find(kind => {
        const [from, to] = presetRange(kind);
        return from === filters.date_from && to === filters.date_to;
    }) ?? '';

    const fmtDate = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    const periodLabel = filters.date_from === filters.date_to ? fmtDate(filters.date_from) : `${fmtDate(filters.date_from)} – ${fmtDate(filters.date_to)}`;

    // Excel-friendly CSV of the table for the selected period.
    const exportCsv = () => {
        const esc = (v: unknown) => `"${String(v ?? '').replace(/"/g, '""')}"`;
        const lines = [
            [t('Raw material'), t('SKU'), t('Used in'), t('Last used date'), t('Orders'), t('Unit'), t('Quantity used'), t('Average cost'), t('Total cost')],
            ...materials.map(r => [r.name, r.sku, r.used_in.join(', '), r.last_used, r.orders, r.unit, r.quantity, r.average_cost, r.cost]),
        ];
        const blob = new Blob(['﻿' + lines.map(l => l.map(esc).join(',')).join('\n')], { type: 'text/csv;charset=utf-8;' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `raw-material-report-${filters.date_from}-to-${filters.date_to}.csv`;
        a.click();
        URL.revokeObjectURL(a.href);
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('POS'), url: route('pos.index') }, { label: t('Raw Material Report') }]}
            pageTitle={t('Raw Material Report')}
        >
            <Head title={t('Raw Material Report')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Raw material summary')} cards={[
                    { label: t('Raw materials used'), value: summary.materials, icon: Package, tone: 'blue' },
                    { label: t('Orders'), value: summary.orders, icon: Receipt, tone: 'emerald' },
                    { label: t('Raw material cost'), value: formatCurrency(summary.total_cost), icon: Layers, tone: 'amber' },
                    {
                        label: t('Top material'),
                        value: summary.top_name
                            ? <span className="flex min-w-0 items-baseline gap-1.5"><span className="truncate">{summary.top_name}</span><span className="shrink-0 text-xs font-medium text-muted-foreground">{summary.top_share}%</span></span>
                            : '-',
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
                    title={<>
                        <h3 className="text-base font-semibold text-slate-900 dark:text-slate-100">{t('Raw material consumption')}</h3>
                        <span className="text-xs font-medium text-slate-500 dark:text-slate-400">{periodLabel}</span>
                    </>}
                    gridClass={GRID}
                    headers={[
                        { label: t('Raw material') }, { label: t('Last used date') }, { label: t('Orders'), right: true }, { label: t('Quantity used'), right: true },
                        { label: t('Average cost'), right: true }, { label: t('Total cost'), right: true }, { label: t('Share of cost') },
                    ]}
                    isEmpty={!materials.length}
                    empty={<EmptyList icon={Layers} title={t('No raw materials used in this period')} description={t('Sales of items with a recipe will show here.')} />}
                >
                    {materials.map(row => {
                        const share = summary.total_cost > 0 ? (row.cost / summary.total_cost) * 100 : 0;
                        return (
                            <TableRow key={row.id} gridClass={GRID}>
                                <div className="flex min-w-0 items-center gap-3.5">
                                    <IconTile icon={Package} tone="blue" />
                                    <RowTitle title={row.name} subtitle={row.sku} note={row.used_in.length ? `${t('Used in')}: ${row.used_in.join(', ')}` : undefined} />
                                </div>
                                <div className="flex justify-between text-sm text-slate-700 dark:text-slate-300 xl:block"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Last used date')}</span><span className="whitespace-nowrap">{row.last_used}</span></div>
                                <Metric label={t('Orders')}>{row.orders}</Metric>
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
