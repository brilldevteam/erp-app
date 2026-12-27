import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { formatDate } from '@/utils/helpers';

const label = (value?: string) => String(value || '').replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());

export default function Index({ receipts, filters, enabled, posting, canSettings, canAccrual }: any) {
    const { t } = useTranslation();
    const [search, setSearch] = useState(filters?.search || '');
    const apply = (changes: Record<string, string>) => router.get(route('goods-receipts.index'), { ...filters, ...changes }, { preserveState: true, replace: true });
    const select = 'h-9 rounded-md border bg-background px-3 text-sm';

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Goods Receipts') }]} pageTitle={t('Goods Receipts')}>
        <Head title={t('Goods Receipts')} />
        <Card>
            <CardContent className="space-y-4 p-5">
                <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground"><span>{posting ? t('Receiving stock items moves stock. The bill posts the value.') : t('Goods receipts are off: receipts record quantities only.')}</span>
                    <span className="flex gap-2">{canAccrual && enabled && <Button variant="outline" size="sm" onClick={() => router.visit(route('goods-receipts.accrual'))}>{t('GRNI accrual')}</Button>}{canSettings && <Button variant="outline" size="sm" onClick={() => router.visit(route('goods-receipts.settings'))}>{t('Settings')}</Button>}</span></div>
                {!enabled && <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">{t('Goods receipts are not switched on for this company. Existing receipts can be viewed in this list only.')}</p>}
                <form className="flex flex-wrap gap-2" onSubmit={e => { e.preventDefault(); apply({ search }); }}>
                    <Input className="max-w-xs" value={search} onChange={e => setSearch(e.target.value)} placeholder={t('Receipt, order or delivery note number')} />
                    <select className={select} value={filters?.type || ''} onChange={e => apply({ type: e.target.value })} aria-label={t('Type')}>
                        <option value="">{t('All types')}</option><option value="receipt">{t('Receipt')}</option><option value="return">{t('Return')}</option>
                    </select>
                    <select className={select} value={filters?.status || ''} onChange={e => apply({ status: e.target.value })} aria-label={t('Status')}>
                        <option value="">{t('All statuses')}</option><option value="draft">{t('Draft')}</option><option value="received">{t('Received')}</option><option value="cancelled">{t('Cancelled')}</option>
                    </select>
                    <Button type="submit" size="sm">{t('Search')}</Button>
                </form>
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50"><tr>{[t('Number'), t('Type'), t('Date'), t('Purchase Order'), t('Vendor'), t('Warehouse'), t('Lines'), t('Status')].map(h => <th key={h} className="p-3 text-start font-medium">{h}</th>)}</tr></thead>
                        <tbody>
                            {receipts.data.length === 0 && <tr><td colSpan={8} className="p-6 text-center text-muted-foreground">{t('No goods receipts yet. Receive goods from an issued purchase order.')}</td></tr>}
                            {receipts.data.map((r: any) => <tr key={r.id} className="cursor-pointer border-t hover:bg-blue-50/40 dark:hover:bg-blue-950/40" onClick={() => router.visit(route('goods-receipts.show', r.id))}>
                                <td className="p-3 font-medium text-primary">{r.receipt_number}</td>
                                <td className="p-3">{r.type === 'return' ? t('Return') : t('Receipt')}</td>
                                <td className="p-3">{formatDate(r.receipt_date)}</td>
                                <td className="p-3">{r.purchase_order?.purchase_order_number}</td>
                                <td className="p-3">{r.vendor?.name}</td>
                                <td className="p-3">{r.warehouse?.name || '-'}</td>
                                <td className="p-3">{r.items_count}</td>
                                <td className="p-3">{t(label(r.status))}</td>
                            </tr>)}
                        </tbody>
                    </table>
                </div>
                <Pagination data={receipts} routeName="goods-receipts.index" filters={filters} />
            </CardContent>
        </Card>
    </AuthenticatedLayout>;
}
