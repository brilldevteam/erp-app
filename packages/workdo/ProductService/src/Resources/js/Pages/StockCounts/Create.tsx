import { Head, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

/** A new stock count: a warehouse, a date, and all its stock products or a chosen few. */
export default function Create({ warehouses, products, today }: any) {
    const { t } = useTranslation();
    const [token] = useState(() => `${Date.now()}-${Math.random().toString(36).slice(2)}`);
    const [some, setSome] = useState(false);
    const form = useForm({ warehouse_id: warehouses[0] ? String(warehouses[0].id) : '', count_date: today, notes: '', product_ids: [] as number[], request_token: token });
    const errors: any = form.errors;
    const toggleProduct = (id: number) => form.setData('product_ids', form.data.product_ids.includes(id) ? form.data.product_ids.filter(p => p !== id) : [...form.data.product_ids, id]);
    const error = (key: string) => errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>;

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Stock Counts'), url: route('product-service.stock-counts.index') }, { label: t('New stock count') }]} pageTitle={t('New stock count')}>
        <Head title={t('New stock count')} />
        <form className="max-w-2xl" onSubmit={e => { e.preventDefault(); form.transform(data => ({ ...data, product_ids: some ? data.product_ids : [] })); form.post(route('product-service.stock-counts.store')); }}>
            <Card><CardContent className="space-y-4 p-5">
                <label className="block space-y-1 text-sm"><span className="font-medium">{t('Warehouse')}</span>
                    <select className="h-9 w-full rounded-md border bg-background px-3 text-sm" value={form.data.warehouse_id} onChange={e => form.setData('warehouse_id', e.target.value)}>
                        {warehouses.map((w: any) => <option key={w.id} value={String(w.id)}>{w.name}</option>)}
                    </select>{error('warehouse_id')}</label>
                <label className="block space-y-1 text-sm"><span className="font-medium">{t('Count date')}</span>
                    <Input type="date" value={form.data.count_date} onChange={e => form.setData('count_date', e.target.value)} />{error('count_date')}</label>
                <div className="space-y-2 text-sm">
                    <label className="flex items-center gap-2"><input type="radio" checked={!some} onChange={() => setSome(false)} /> {t('Every stock product held in this warehouse')}</label>
                    <label className="flex items-center gap-2"><input type="radio" checked={some} onChange={() => setSome(true)} /> {t('Only the products I choose')}</label>
                    {some && <div className="max-h-64 space-y-1 overflow-y-auto rounded-md border p-3">
                        {products.map((p: any) => <label key={p.id} className="flex items-center gap-2"><input type="checkbox" checked={form.data.product_ids.includes(p.id)} onChange={() => toggleProduct(p.id)} /> {p.name}{p.sku ? ` (${p.sku})` : ''}</label>)}
                    </div>}
                    {error('product_ids')}
                </div>
                <label className="block space-y-1 text-sm"><span className="font-medium">{t('Notes')}</span>
                    <textarea className="w-full rounded-md border bg-background p-2 text-sm" rows={2} value={form.data.notes} onChange={e => form.setData('notes', e.target.value)} /></label>
                <Button type="submit" disabled={form.processing}>{t('Create count')}</Button>
            </CardContent></Card>
        </form>
    </AuthenticatedLayout>;
}
