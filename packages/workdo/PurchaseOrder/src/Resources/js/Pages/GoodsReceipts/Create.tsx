import { Head, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useMemo } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

const qty = (value: any) => Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 4 });
const today = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };

/** Receive goods against an issued purchase order, or return goods of one received receipt (mode "return"). */
export default function Create({ mode, order, receipt, lines, warehouses, canReceive, posting }: any) {
    const { t } = useTranslation();
    const isReturn = mode === 'return';
    // One token per opened form: a double click or a resent request saves one receipt only.
    const token = useMemo(() => (globalThis.crypto?.randomUUID?.() || `${Date.now()}-${Math.random()}`), []);
    const f = useForm<any>({
        receipt_date: today(),
        ...(isReturn ? {} : { warehouse_id: order.warehouse_id || '' }),
        vendor_reference: '',
        notes: '',
        request_token: token,
        receive: canReceive,
        quantities: Object.fromEntries(lines.map((l: any) => [l.id, isReturn ? 0 : l.open])),
    });
    const errors: any = f.errors;
    const submit = (receive: boolean) => {
        f.transform((data: any) => ({ ...data, receive: receive ? 1 : 0 }));
        f.post(isReturn ? route('goods-receipts.return.store', receipt.id) : route('goods-receipts.store', order.id));
    };
    const title = isReturn ? t('Return goods') : t('Receive goods');

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Purchase Orders'), url: route('purchase-orders.index') }, { label: order.purchase_order_number, url: route('purchase-orders.show', order.id) }, { label: title }]} pageTitle={title}>
        <Head title={title} />
        <Card>
            <CardHeader><CardTitle>{order.purchase_order_number} · {order.vendor}{isReturn ? ` · ${receipt.receipt_number}` : ''}</CardTitle>
                <p className="text-sm text-muted-foreground">{isReturn
                    ? t('Goods already billed go back through a purchase return on the bill, not here.')
                    : posting ? t('Records what arrived. Stock items move into the warehouse when saved as received. No journal is posted: the bill posts the value.')
                    : t('Records what arrived. This stage records quantities only: stock and the books are not changed.')}</p></CardHeader>
            <CardContent>
                <form onSubmit={e => { e.preventDefault(); submit(true); }} className="space-y-6">
                    <div className="grid gap-4 md:grid-cols-3">
                        <div><Label htmlFor="receipt_date">{isReturn ? t('Return date') : t('Receipt date')}</Label><Input id="receipt_date" type="date" max={today()} value={f.data.receipt_date} onChange={e => f.setData('receipt_date', e.target.value)} />{errors.receipt_date && <p className="mt-1 text-xs text-red-600 dark:text-red-300">{errors.receipt_date}</p>}</div>
                        {!isReturn && <div><Label htmlFor="warehouse_id">{t('Warehouse')}</Label><select id="warehouse_id" className="h-9 w-full rounded-md border bg-background px-3 text-sm" value={f.data.warehouse_id} onChange={e => f.setData('warehouse_id', e.target.value)}><option value="">{t('No warehouse')}</option>{warehouses.map((w: any) => <option key={w.id} value={w.id}>{w.name}</option>)}</select>{errors.warehouse_id && <p className="mt-1 text-xs text-red-600 dark:text-red-300">{errors.warehouse_id}</p>}</div>}
                        <div><Label htmlFor="vendor_reference">{t('Delivery note number')}</Label><Input id="vendor_reference" value={f.data.vendor_reference} onChange={e => f.setData('vendor_reference', e.target.value)} /></div>
                    </div>
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50"><tr>{[t('Item'), ...(isReturn ? [t('Received on this receipt')] : [t('Ordered'), t('Received')]), isReturn ? t('Can return') : t('Still to receive'), isReturn ? t('Quantity to return') : t('Quantity received')].map(h => <th key={h} className="p-3 text-start font-medium">{h}</th>)}</tr></thead>
                            <tbody>{lines.map((l: any) => <tr key={l.id} className="border-t">
                                <td className="p-3">{l.item_name}{l.unit ? ` (${l.unit})` : ''}</td>
                                {!isReturn && <td className="p-3">{qty(l.ordered)}</td>}
                                <td className="p-3">{qty(l.received)}</td>
                                <td className="p-3">{qty(l.open)}</td>
                                <td className="max-w-40 p-3"><Input type="number" min="0" max={l.open} step="0.0001" disabled={l.open <= 0} aria-label={`${l.item_name} ${t('quantity')}`} value={f.data.quantities[l.id]} onChange={e => f.setData('quantities', { ...f.data.quantities, [l.id]: e.target.value })} />{errors[`quantities.${l.id}`] && <p className="mt-1 text-xs text-red-600 dark:text-red-300">{errors[`quantities.${l.id}`]}</p>}</td>
                            </tr>)}</tbody>
                        </table>
                    </div>
                    {(errors.quantities || errors.purchase_order || errors.receipt || errors.status || errors.accounts || errors.stock) && <p className="text-sm text-red-600 dark:text-red-300">{errors.quantities || errors.purchase_order || errors.receipt || errors.status || errors.accounts || errors.stock}</p>}
                    <div><Label htmlFor="notes">{t('Notes')}</Label><Textarea id="notes" rows={2} value={f.data.notes} onChange={e => f.setData('notes', e.target.value)} /></div>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" disabled={f.processing} onClick={() => submit(false)}>{t('Save as draft')}</Button>
                        {canReceive && <Button type="submit" disabled={f.processing}>{isReturn ? t('Save as returned') : t('Save as received')}</Button>}
                    </div>
                </form>
            </CardContent>
        </Card>
    </AuthenticatedLayout>;
}
