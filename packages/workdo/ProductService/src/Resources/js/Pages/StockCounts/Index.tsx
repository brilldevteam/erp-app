import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { formatDate } from '@/utils/helpers';

const STATUS: Record<string, string> = { draft: 'Yet to start', counting: 'Counting', submitted: 'Pending approval', approved: 'Completed', reversed: 'Reversed', cancelled: 'Cancelled' };
const label = (value?: string) => STATUS[String(value || '')] ?? String(value || '').replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());

/** Stock counts (Shakir Part C stage C4, provisional). */
export default function Index({ counts, filters, enabled, posting, canCreate, canSettings, costing }: any) {
    const { t } = useTranslation();
    const apply = (changes: Record<string, string>) => router.get(route('product-service.stock-counts.index'), { ...filters, ...changes }, { preserveState: true, replace: true });

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Stock Counts') }]} pageTitle={t('Stock Counts')}>
        <Head title={t('Stock Counts')} />
        <Card>
            <CardContent className="space-y-4 p-5">
                <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
                    <span>{posting ? t('Count posting is on: an approved count posts its gain or loss to the books.') : t('Count posting is off: an approved count changes the stock only.')}</span>
                    <div className="flex gap-2">
                        {canSettings && <Button variant="outline" size="sm" onClick={() => router.visit(route('product-service.stock-counts.settings'))}>{t('Settings')}</Button>}
                        {enabled && canCreate && <Button size="sm" onClick={() => router.visit(route('product-service.stock-counts.create'))}>{t('New stock count')}</Button>}
                    </div>
                </div>
                {costing && <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2 text-sm">
                    <span>{!costing.enabled ? t('Inventory costing is switched off. Nothing is recorded.')
                        : costing.authoritative ? t('The cost history drives cost of sales, stock count values and inventory reports.')
                        : t('Inventory costing is recording each stock change with its cost (shadow mode). Reports and journals do not use it yet; see Inventory Costing Diagnostics.')}</span>
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="flex items-center gap-1 text-xs text-muted-foreground">{t('Parts warehouse')}
                            <select className="h-8 rounded-md border bg-background px-2 text-sm" value={costing.parts_warehouse_id ?? ''}
                                onChange={(e) => router.put(route('product-service.stock-counts.costing-switch'), { enabled: costing.enabled, parts_warehouse_id: e.target.value ? Number(e.target.value) : null }, { preserveScroll: true })}>
                                <option value="">{t('Not set')}</option>
                                {(costing.warehouses || []).map((w: any) => <option key={w.id} value={w.id}>{w.name}</option>)}
                            </select>
                        </label>
                        <Button variant="outline" size="sm" onClick={() => router.visit(route('product-service.stock-counts.opening.index'))}>{t('Opening valuation')}</Button>
                        {costing.enabled && <Button variant="outline" size="sm" onClick={() => router.put(route('product-service.stock-counts.costing-authoritative'), { authoritative: !costing.authoritative }, { preserveScroll: true })}>{costing.authoritative ? t('Stop using for cost of sales') : t('Use for cost of sales')}</Button>}
                        <Button variant="outline" size="sm" onClick={() => router.put(route('product-service.stock-counts.costing-switch'), { enabled: !costing.enabled }, { preserveScroll: true })}>{costing.enabled ? t('Switch off') : t('Switch on')}</Button>
                    </div>
                </div>}
                {!enabled && <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">{t('Stock counts are not switched on for this company. Existing counts can be viewed in this list only.')}</p>}
                <select className="h-9 rounded-md border bg-background px-3 text-sm" value={filters?.status || ''} onChange={e => apply({ status: e.target.value })} aria-label={t('Status')}>
                    <option value="">{t('All statuses')}</option>
                    {['draft', 'counting', 'submitted', 'approved', 'reversed', 'cancelled'].map(s => <option key={s} value={s}>{t(label(s))}</option>)}
                </select>
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50"><tr>{[t('Number'), t('Date'), t('Warehouse'), t('Products'), t('Status')].map(h => <th key={h} className="p-3 text-start font-medium">{h}</th>)}</tr></thead>
                        <tbody>
                            {counts.data.length === 0 && <tr><td colSpan={5} className="p-6 text-center text-muted-foreground">{t('No stock counts yet.')}</td></tr>}
                            {counts.data.map((c: any) => <tr key={c.id} className="cursor-pointer border-t hover:bg-blue-50/40 dark:hover:bg-blue-950/40" onClick={() => router.visit(route('product-service.stock-counts.show', c.id))}>
                                <td className="p-3 font-medium text-primary">{c.count_number}</td>
                                <td className="p-3">{formatDate(c.count_date)}</td>
                                <td className="p-3">{c.warehouse?.name || '-'}</td>
                                <td className="p-3">{c.lines_count}</td>
                                <td className="p-3">{t(label(c.status))}</td>
                            </tr>)}
                        </tbody>
                    </table>
                </div>
                <Pagination data={counts} routeName="product-service.stock-counts.index" filters={filters} />
            </CardContent>
        </Card>
    </AuthenticatedLayout>;
}
