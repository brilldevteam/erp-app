import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDate, formatDateTime } from '@/utils/helpers';

const qty = (value: any) => Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 4 });
const label = (value?: string) => String(value || '').replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());

export default function Show({ receipt, returnable, journal }: any) {
    const { t } = useTranslation();
    const { auth, errors: pageErrors }: any = usePage().props;
    const actionErrors = Object.entries(pageErrors || {}).filter(([key]) => !['reason'].includes(key)).map(([, value]) => String(value));
    const money = (value: any) => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const can = (p: string) => Boolean(auth?.user?.permissions?.includes(p));
    const [cancelling, setCancelling] = useState(false);
    const cancelForm = useForm({ reason: '' });
    const isReturn = receipt.type === 'return';
    const status: string = receipt.status;
    const row = (name: string, value: any) => <div className="flex justify-between gap-4 text-sm"><span className="text-muted-foreground">{name}</span><span className="text-end font-medium">{value}</span></div>;

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Goods Receipts'), url: route('goods-receipts.index') }, { label: receipt.receipt_number }]} pageTitle={`${isReturn ? t('Goods return') : t('Goods receipt')} ${receipt.receipt_number}`}>
        <Head title={receipt.receipt_number} />
        <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
            <Card>
                <CardHeader><CardTitle>{t('Lines')}</CardTitle><p className="text-sm text-muted-foreground">{receipt.stock_moved ? (receipt.journal_entry_id ? t('Stock and GRNI were posted for the valued quantities.') : t('Stock moved for the valued quantities. No journal: the bill posts the value.')) : journal?.preview ? t('Draft: stock changes when it is received.') : t('Quantities only: stock and the books are not changed by this document.')}</p></CardHeader>
                <CardContent className="p-0"><table className="w-full text-sm">
                    <thead className="bg-muted/50"><tr><th className="p-3 text-start font-medium">{t('Item')}</th><th className="p-3 text-end font-medium">{isReturn ? t('Quantity returned') : t('Quantity received')}</th><th className="p-3 text-end font-medium">{t('Order price')}</th>{receipt.stock_moved && <><th className="p-3 text-end font-medium">{t('Valued quantity')}</th><th className="p-3 text-end font-medium">{t('Value')}</th></>}</tr></thead>
                    <tbody>{receipt.items.map((l: any) => <tr key={l.id} className="border-t"><td className="p-3">{l.item_name}{l.unit ? ` (${l.unit})` : ''}</td><td className="p-3 text-end">{qty(l.quantity)}</td><td className="p-3 text-end">{qty(l.unit_price)}</td>{receipt.stock_moved && <><td className="p-3 text-end">{qty(l.valued_quantity)}</td><td className="p-3 text-end">{money(l.value)}</td></>}</tr>)}</tbody>
                </table></CardContent>
            </Card>
            <div className="space-y-6">
                <Card><CardHeader><CardTitle>{journal?.preview ? t('Journal preview') : t('Journal')}</CardTitle>
                    {journal?.journal_number && <p className="text-sm text-muted-foreground">{journal.journal_number} · {t(label(journal.status))}</p>}
                    {journal?.preview && <p className="text-sm text-muted-foreground">{t('What receiving this draft will post. Nothing is posted yet.')}</p>}
                </CardHeader><CardContent>
                    {journal?.lines?.length ? <table className="w-full text-sm"><thead><tr className="text-muted-foreground"><th className="pb-2 text-start font-medium">{t('Account')}</th><th className="pb-2 text-end font-medium">{t('Debit')}</th><th className="pb-2 text-end font-medium">{t('Credit')}</th></tr></thead>
                        <tbody>{journal.lines.map((l: any, i: number) => <tr key={i} className="border-t align-top"><td className="py-2"><div>{l.account}</div><div className="text-xs text-muted-foreground">{l.description}</div></td><td className="py-2 text-end">{l.debit ? money(l.debit) : ''}</td><td className="py-2 text-end">{l.credit ? money(l.credit) : ''}</td></tr>)}</tbody></table>
                        : <p className="text-sm text-muted-foreground">{journal?.note || t('No journal: nothing on this document is valued.')}</p>}
                </CardContent></Card>
                <Card><CardHeader><CardTitle>{t('Details')}</CardTitle></CardHeader><CardContent className="space-y-3">
                    {row(t('Status'), t(label(status)))}
                    {row(t('Type'), isReturn ? t('Return') : t('Receipt'))}
                    {row(isReturn ? t('Return date') : t('Receipt date'), formatDate(receipt.receipt_date))}
                    {row(t('Purchase Order'), <button type="button" className="text-primary hover:underline" onClick={() => router.visit(route('purchase-orders.show', receipt.purchase_order_id))}>{receipt.purchase_order?.purchase_order_number}</button>)}
                    {isReturn && receipt.return_of && row(t('Returned from'), <button type="button" className="text-primary hover:underline" onClick={() => router.visit(route('goods-receipts.show', receipt.return_of.id))}>{receipt.return_of.receipt_number}</button>)}
                    {row(t('Vendor'), receipt.vendor?.name)}
                    {row(t('Warehouse'), receipt.warehouse?.name || '-')}
                    {receipt.vendor_reference && row(t('Delivery note number'), receipt.vendor_reference)}
                    {receipt.receiver && row(isReturn ? t('Returned by') : t('Received by'), `${receipt.receiver.name} · ${formatDateTime(receipt.received_at)}`)}
                    {receipt.cancel_reason && row(t('Cancel reason'), receipt.cancel_reason)}
                    {receipt.notes && <p className="border-t pt-3 text-sm">{receipt.notes}</p>}
                </CardContent></Card>
                {!isReturn && (receipt.returns || []).length > 0 && <Card><CardHeader><CardTitle>{t('Returns')}</CardTitle></CardHeader><CardContent className="space-y-2">
                    {receipt.returns.map((r: any) => <button key={r.id} type="button" className="flex w-full justify-between rounded-lg border p-2 text-sm hover:bg-muted/50" onClick={() => router.visit(route('goods-receipts.show', r.id))}><span className="text-primary">{r.receipt_number}</span><span>{t(label(r.status))}</span></button>)}
                </CardContent></Card>}
                <Card><CardHeader><CardTitle>{t('Actions')}</CardTitle></CardHeader><CardContent className="flex flex-col gap-2">
                    {actionErrors.length > 0 && <div className="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-800 dark:bg-red-950 dark:text-red-300">{actionErrors.map((e, i) => <p key={i}>{e}</p>)}</div>}
                    {status === 'draft' && can('receive-goods-receipts') && <Button onClick={() => router.post(route('goods-receipts.receive', receipt.id))}>{isReturn ? t('Mark as returned') : t('Mark as received')}</Button>}
                    {status === 'draft' && can('delete-goods-receipts') && <Button variant="outline" onClick={() => router.delete(route('goods-receipts.destroy', receipt.id))}>{t('Delete draft')}</Button>}
                    {returnable && can('return-goods-receipts') && <Button variant="outline" onClick={() => router.visit(route('goods-receipts.return.create', receipt.id))}>{t('Return goods')}</Button>}
                    {status === 'received' && can('cancel-goods-receipts') && !cancelling && <Button variant="outline" onClick={() => setCancelling(true)}>{t('Cancel')}</Button>}
                    {cancelling && <form className="space-y-2" onSubmit={e => { e.preventDefault(); cancelForm.post(route('goods-receipts.cancel', receipt.id), { onSuccess: () => setCancelling(false) }); }}>
                        <Textarea rows={2} placeholder={t('Reason for cancelling')} value={cancelForm.data.reason} onChange={e => cancelForm.setData('reason', e.target.value)} />
                        {(cancelForm.errors as any).reason && <p className="text-xs text-red-600 dark:text-red-300">{(cancelForm.errors as any).reason}</p>}
                        {(cancelForm.errors as any).status && <p className="text-xs text-red-600 dark:text-red-300">{(cancelForm.errors as any).status}</p>}
                        <div className="flex gap-2"><Button type="submit" variant="destructive" disabled={cancelForm.processing}>{t('Confirm cancel')}</Button><Button type="button" variant="ghost" onClick={() => setCancelling(false)}>{t('Keep')}</Button></div>
                    </form>}
                </CardContent></Card>
            </div>
        </div>
    </AuthenticatedLayout>;
}
