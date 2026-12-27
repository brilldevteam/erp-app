import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { formatDate } from '@/utils/helpers';

const label = (value?: string) => String(value || '').replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());

/** Stock counts (Shakir Part C stage C4, provisional). */
export default function Index({ counts, filters, enabled, posting, canCreate, canSettings }: any) {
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
                {!enabled && <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">{t('Stock counts are not switched on for this company. Existing counts can be viewed in this list only.')}</p>}
                <select className="h-9 rounded-md border bg-background px-3 text-sm" value={filters?.status || ''} onChange={e => apply({ status: e.target.value })} aria-label={t('Status')}>
                    <option value="">{t('All statuses')}</option>
                    {['draft', 'submitted', 'approved', 'reversed', 'cancelled'].map(s => <option key={s} value={s}>{t(label(s))}</option>)}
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
