import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DataTable } from '@/components/ui/data-table';
import NoRecordsFound from '@/components/no-records-found';
import { formatCurrency } from '@/utils/helpers';
import { Coffee, Download, Layers, Percent, TrendingUp, Wallet } from 'lucide-react';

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

const TONE: Record<string, { card: string; text: string }> = {
    blue: { card: 'from-blue-50 to-blue-100 border-blue-200', text: 'text-blue-700' },
    green: { card: 'from-green-50 to-green-100 border-green-200', text: 'text-green-700' },
    orange: { card: 'from-orange-50 to-orange-100 border-orange-200', text: 'text-orange-700' },
    purple: { card: 'from-purple-50 to-purple-100 border-purple-200', text: 'text-purple-700' },
};

const qty = (n: number) => Number(n.toFixed(4)).toLocaleString(undefined, { maximumFractionDigits: 4 });

export default function Cogs() {
    const { t } = useTranslation();
    const { filters, warehouses, summary, sold, consumption } = usePage<Props>().props;
    const [from, setFrom] = useState(filters.date_from);
    const [to, setTo] = useState(filters.date_to);
    const [warehouse, setWarehouse] = useState(filters.warehouse_id ? String(filters.warehouse_id) : 'all');

    const go = (f: string, tt: string, w: string = warehouse) =>
        router.get(route('pos.reports.cogs'), {
            date_from: f, date_to: tt, ...(w !== 'all' ? { warehouse_id: w } : {}),
        }, { preserveState: true, preserveScroll: true });

    const apply = () => go(from, to);

    const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const preset = (kind: 'today' | 'yesterday' | 'week' | 'month') => {
        const now = new Date();
        let f = new Date(now), e = new Date(now);
        if (kind === 'yesterday') { f.setDate(f.getDate() - 1); e = new Date(f); }
        if (kind === 'week') { f.setDate(f.getDate() - ((f.getDay() + 6) % 7)); } // week starts Monday
        if (kind === 'month') { f = new Date(now.getFullYear(), now.getMonth(), 1); }
        setFrom(iso(f)); setTo(iso(e));
        go(iso(f), iso(e));
    };

    const fmtDate = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
    const periodLabel = filters.date_from === filters.date_to
        ? fmtDate(filters.date_from)
        : `${fmtDate(filters.date_from)} – ${fmtDate(filters.date_to)}`;

    // Excel-friendly CSV of both tables for the selected period.
    const exportCsv = () => {
        const esc = (v: unknown) => `"${String(v ?? '').replace(/"/g, '""')}"`;
        const lines = [
            [t('Items sold')],
            [t('Item'), t('SKU'), t('Last sale date'), t('Orders'), t('Quantity'), t('Sales'), t('COGS'), t('Profit'), t('Margin %')],
            ...sold.map((r) => [r.name, r.sku, r.last_sold, r.orders, r.quantity, r.revenue, r.cost, r.profit, r.margin_percent]),
            [],
            [t('Raw material consumption')],
            [t('Raw material'), t('SKU'), t('Unit'), t('Quantity used'), t('Average cost'), t('Total cost')],
            ...consumption.map((r) => [r.name, r.sku, r.unit, r.quantity, r.average_cost, r.cost]),
        ];
        const blob = new Blob(['﻿' + lines.map((l) => l.map(esc).join(',')).join('\n')], { type: 'text/csv;charset=utf-8;' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `cogs-report-${filters.date_from}-to-${filters.date_to}.csv`;
        a.click();
        URL.revokeObjectURL(a.href);
    };

    const cards = [
        { label: t('Items Sold'), value: qty(summary.items_sold), icon: Coffee, color: 'blue' },
        { label: t('Sales'), value: formatCurrency(summary.revenue), icon: Wallet, color: 'green' },
        { label: t('Cost of Goods Sold'), value: formatCurrency(summary.cogs), icon: Layers, color: 'orange' },
        { label: t('Gross Profit'), value: formatCurrency(summary.gross_profit), icon: TrendingUp, color: 'purple' },
        { label: t('Margin'), value: `${summary.margin_percent}%`, icon: Percent, color: 'blue' },
    ];

    const soldColumns = [
        { key: 'name', header: t('Item'), render: (_: unknown, r: SoldRow) => (
            <div><div className="font-medium">{r.name}</div><div className="text-xs text-muted-foreground">{r.sku}{!r.uses_recipe && ` · ${t('no recipe, purchase price used')}`}</div></div>
        ) },
        { key: 'last_sold', header: t('Last sale date') },
        { key: 'orders', header: t('Orders') },
        { key: 'quantity', header: t('Qty Sold'), render: (v: number) => qty(v) },
        { key: 'revenue', header: t('Sales'), render: (v: number) => formatCurrency(v) },
        { key: 'cost', header: t('COGS'), render: (v: number) => formatCurrency(v) },
        { key: 'profit', header: t('Profit'), render: (v: number) => <span className={v < 0 ? 'text-red-600' : 'text-green-700'}>{formatCurrency(v)}</span> },
        { key: 'margin_percent', header: t('Margin'), render: (v: number) => `${v}%` },
    ];

    const consumptionColumns = [
        { key: 'name', header: t('Raw Material'), render: (_: unknown, r: ConsumptionRow) => (
            <div><div className="font-medium">{r.name}</div><div className="text-xs text-muted-foreground">{r.sku}</div></div>
        ) },
        { key: 'quantity', header: t('Quantity Used'), render: (_: unknown, r: ConsumptionRow) => `${qty(r.quantity)} ${r.unit ?? ''}` },
        { key: 'average_cost', header: t('Average Cost'), render: (v: number, r: ConsumptionRow) => `${formatCurrency(v)}${r.unit ? ` / ${r.unit}` : ''}` },
        { key: 'cost', header: t('Total Cost'), render: (v: number) => formatCurrency(v) },
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('POS'), url: route('pos.index') }, { label: t('COGS Report') }]}
            pageTitle={t('Cost of Goods Sold Report')}
        >
            <Head title={t('COGS Report')} />

            <div className="space-y-6">
                <Card>
                    <CardContent className="pt-6 flex flex-wrap items-end gap-4">
                        <div><Label>{t('From')}</Label><Input type="date" value={from} onChange={(e) => setFrom(e.target.value)} /></div>
                        <div><Label>{t('To')}</Label><Input type="date" value={to} onChange={(e) => setTo(e.target.value)} /></div>
                        <div className="w-56">
                            <Label>{t('Warehouse')}</Label>
                            <Select value={warehouse} onValueChange={setWarehouse}>
                                <SelectTrigger><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('All warehouses')}</SelectItem>
                                    {warehouses.map((w) => <SelectItem key={w.id} value={String(w.id)}>{w.name}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </div>
                        <Button onClick={apply}>{t('Apply')}</Button>
                        <div className="flex gap-1 ml-auto">
                            <Button variant="outline" size="sm" onClick={() => preset('today')}>{t('Today')}</Button>
                            <Button variant="outline" size="sm" onClick={() => preset('yesterday')}>{t('Yesterday')}</Button>
                            <Button variant="outline" size="sm" onClick={() => preset('week')}>{t('This week')}</Button>
                            <Button variant="outline" size="sm" onClick={() => preset('month')}>{t('This month')}</Button>
                        </div>
                        <Button variant="outline" onClick={exportCsv}><Download className="h-4 w-4 mr-2" />{t('Export')}</Button>
                    </CardContent>
                </Card>

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-5">
                    {cards.map((c) => (
                        <Card key={c.label} className={`relative overflow-hidden bg-gradient-to-r ${TONE[c.color].card}`}>
                            <div className="absolute top-2 right-2"><c.icon className={`h-5 w-5 opacity-80 ${TONE[c.color].text}`} /></div>
                            <CardHeader className="text-center space-y-0 pb-1 pt-3"><div className={`text-xl font-bold ${TONE[c.color].text}`}>{c.value}</div></CardHeader>
                            <CardContent className="text-center pt-1 pb-3"><CardTitle className={`text-sm font-medium ${TONE[c.color].text}`}>{c.label}</CardTitle></CardContent>
                        </Card>
                    ))}
                </div>

                <Card>
                    <CardHeader><CardTitle>{t('Finished products sold (item-wise)')} <span className="text-sm font-normal text-muted-foreground">· {periodLabel}</span></CardTitle></CardHeader>
                    <CardContent>
                        <DataTable data={sold} columns={soldColumns} emptyState={<NoRecordsFound icon={Coffee} title={t('No sales in this period')} description={t('Change the dates or warehouse.')} className="h-auto" />} />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle>{t('Raw material consumption')} <span className="text-sm font-normal text-muted-foreground">· {periodLabel}</span></CardTitle></CardHeader>
                    <CardContent>
                        <DataTable data={consumption} columns={consumptionColumns} emptyState={<NoRecordsFound icon={Layers} title={t('No raw materials used in this period')} description={t('Sales of items with a recipe will show here.')} className="h-auto" />} />
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
