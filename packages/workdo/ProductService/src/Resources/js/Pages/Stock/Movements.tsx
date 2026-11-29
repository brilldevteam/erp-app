import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DataTable } from '@/components/ui/data-table';
import { Pagination } from '@/components/ui/pagination';
import NoRecordsFound from '@/components/no-records-found';
import { formatCurrency } from '@/utils/helpers';
import { ArrowLeft, History } from 'lucide-react';

interface Movement {
    id: number;
    movement_date: string;
    created_at: string;
    movement_type: 'pos_sale' | 'pos_void' | 'adjustment';
    reason: string | null;
    notes: string | null;
    quantity: string;
    unit_cost: string;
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
    movements: {
        data: Movement[];
        current_page: number; last_page: number; per_page: number; total: number; from: number; to: number;
    };
    filters: { date_from: string; date_to: string; warehouse_id: number | null; type: string | null; search: string };
    warehouses: { id: number; name: string }[];
    [key: string]: unknown;
}

const qty = (v: string | number) => Number(Number(v).toFixed(4));

export default function Movements() {
    const { t } = useTranslation();
    const { movements, filters, warehouses } = usePage<Props>().props;
    useFlashMessages();

    const [from, setFrom] = useState(filters.date_from);
    const [to, setTo] = useState(filters.date_to);
    const [warehouse, setWarehouse] = useState(filters.warehouse_id ? String(filters.warehouse_id) : 'all');
    const [type, setType] = useState(filters.type ?? 'all');
    const [search, setSearch] = useState(filters.search ?? '');

    const apply = () =>
        router.get(route('product-service.stock.movements'), {
            date_from: from, date_to: to,
            ...(warehouse !== 'all' ? { warehouse_id: warehouse } : {}),
            ...(type !== 'all' ? { type } : {}),
            ...(search ? { search } : {}),
        }, { preserveState: true, replace: true });

    const typeBadge = (m: Movement) => {
        if (m.movement_type === 'pos_sale') return <Badge variant="secondary">{t('Sold')}</Badge>;
        if (m.movement_type === 'pos_void') return <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100">{t('Sale voided')}</Badge>;
        return <Badge variant="outline">{t('Adjustment')}</Badge>;
    };

    const columns = [
        { key: 'movement_date', header: t('Date'), render: (_: unknown, m: Movement) => (
            <div><div>{m.movement_date?.substring(0, 10)}</div>
                <div className="text-xs text-muted-foreground">{new Date(m.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}</div></div>
        ) },
        { key: 'item', header: t('Item'), render: (_: unknown, m: Movement) => (
            <div><div className="font-medium">{m.item}</div><div className="text-xs text-muted-foreground">{m.sku}</div></div>
        ) },
        { key: 'movement_type', header: t('Type'), render: (_: unknown, m: Movement) => typeBadge(m) },
        { key: 'quantity', header: t('Quantity'), render: (_: unknown, m: Movement) => (
            <span className={Number(m.quantity) < 0 ? 'text-red-600 font-medium' : 'text-green-700 font-medium'}>
                {Number(m.quantity) > 0 ? '+' : ''}{qty(m.quantity)} {m.unit ?? ''}
            </span>
        ) },
        { key: 'total_cost', header: t('Cost'), render: (_: unknown, m: Movement) => formatCurrency(Number(m.total_cost)) },
        { key: 'warehouse', header: t('Warehouse') },
        { key: 'sale_number', header: t('Reference'), render: (_: unknown, m: Movement) =>
            m.sale_number ? (
                <div>
                    <Link href={route('pos.show', m.sale_id as number)} className="text-blue-600 hover:underline">{m.sale_number}</Link>
                    {m.menu_item && <div className="text-xs text-muted-foreground">{qty(m.source_quantity ?? 0)} × {m.menu_item}</div>}
                </div>
            ) : (
                <div><div className="text-sm">{m.reason ?? '-'}</div>{m.notes && <div className="text-xs text-muted-foreground">{m.notes}</div>}</div>
            ) },
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Product & Service') },
                { label: t('Product Stock'), url: route('product-service.stock.index') },
                { label: t('Stock Movements') },
            ]}
            pageTitle={t('Stock Movements')}
        >
            <Head title={t('Stock Movements')} />

            <div className="space-y-4">
                <Card>
                    <CardContent className="pt-6 flex flex-wrap items-end gap-4">
                        <div><Label>{t('From')}</Label><Input type="date" value={from} onChange={(e) => setFrom(e.target.value)} /></div>
                        <div><Label>{t('To')}</Label><Input type="date" value={to} onChange={(e) => setTo(e.target.value)} /></div>
                        <div className="w-48">
                            <Label>{t('Warehouse')}</Label>
                            <Select value={warehouse} onValueChange={setWarehouse}>
                                <SelectTrigger><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('All warehouses')}</SelectItem>
                                    {warehouses.map((w) => <SelectItem key={w.id} value={String(w.id)}>{w.name}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="w-44">
                            <Label>{t('Type')}</Label>
                            <Select value={type} onValueChange={setType}>
                                <SelectTrigger><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('All types')}</SelectItem>
                                    <SelectItem value="pos_sale">{t('Sold')}</SelectItem>
                                    <SelectItem value="pos_void">{t('Sale voided')}</SelectItem>
                                    <SelectItem value="adjustment">{t('Adjustment')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="w-56">
                            <Label>{t('Item or sale no.')}</Label>
                            <Input value={search} onChange={(e) => setSearch(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && apply()} placeholder={t('Search...')} />
                        </div>
                        <Button onClick={apply}>{t('Apply')}</Button>
                        <Button asChild variant="outline"><Link href={route('product-service.stock.index')}><ArrowLeft className="h-4 w-4 mr-2" />{t('Back to stock')}</Link></Button>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="p-6">
                        <p className="text-sm text-muted-foreground mb-4">
                            {t('Every stock change made by a sale, a voided sale or a manual adjustment, newest first. Click a sale number to open the sale.')}
                        </p>
                        <div className="overflow-x-auto">
                            <div className="min-w-[800px]">
                                <DataTable
                                    data={movements.data}
                                    columns={columns}
                                    emptyState={<NoRecordsFound icon={History} title={t('No stock movements in this period')} description={t('Change the dates or filters.')} className="h-auto" />}
                                />
                            </div>
                        </div>
                        <div className="mt-4">
                            <Pagination
                                data={movements}
                                routeName="product-service.stock.movements"
                                filters={{ date_from: filters.date_from, date_to: filters.date_to, warehouse_id: filters.warehouse_id ?? '', type: filters.type ?? '', search: filters.search }}
                            />
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
