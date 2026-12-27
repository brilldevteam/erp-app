import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/utils/helpers';

const STATUS: Record<string, string> = { draft: 'Yet to start', counting: 'Counting', submitted: 'Pending approval', approved: 'Completed', reversed: 'Reversed', cancelled: 'Cancelled' };
const label = (value?: string) => STATUS[String(value || '')] ?? String(value || '').replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());
const qty = (value: any) => value === null || value === undefined ? '' : String(Number(Number(value).toFixed(4)));
const money = (value: any) => Number(value).toFixed(2);

/** One stock count: counting, review and approval, reversal (Shakir Part C stage C4, provisional). */
export default function Show({ count, lines, journalPreview, journals, method, posting, enabled, can }: any) {
    const { t } = useTranslation();
    const { errors } = usePage().props as any;
    const [counted, setCounted] = useState<Record<number, string>>(() => Object.fromEntries(lines.map((l: any) => [l.id, qty(l.counted)])));
    const [reason, setReason] = useState('');
    const draft = count.status === 'draft' || count.status === 'counting';
    const submitted = count.status === 'submitted';
    const open = draft || submitted;
    const editable = enabled && draft && can.edit;
    const unknown = lines.filter((l: any) => l.difference !== 0 && l.unit_cost === null);
    const act = (name: string, data: any = {}) => router.post(route(`product-service.stock-counts.${name}`, count.id), data, { preserveScroll: true });
    const messages = Object.values(errors || {}) as string[];

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Stock Counts'), url: route('product-service.stock-counts.index') }, { label: count.count_number }]} pageTitle={count.count_number}>
        <Head title={count.count_number} />
        <div className="space-y-6">
            {messages.length > 0 && <div className="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800 dark:bg-red-950/40 dark:text-red-200">{messages.map((m, i) => <p key={i}>{m}</p>)}</div>}
            <Card><CardContent className="grid gap-3 p-5 text-sm sm:grid-cols-3">
                <div><span className="text-muted-foreground">{t('Status')}</span><p className="font-medium">{t(label(count.status))}</p></div>
                <div><span className="text-muted-foreground">{t('Warehouse')}</span><p className="font-medium">{count.warehouse}</p></div>
                <div><span className="text-muted-foreground">{t('Count date')}</span><p className="font-medium">{formatDate(count.count_date)}</p></div>
                <div><span className="text-muted-foreground">{t('Valuation')}</span><p className="font-medium">{t(method)}</p></div>
                <div><span className="text-muted-foreground">{t('Created by')}</span><p className="font-medium">{count.creator || '-'}</p></div>
                {count.approver && <div><span className="text-muted-foreground">{t('Approved by')}</span><p className="font-medium">{count.approver}</p></div>}
                {count.notes && <p className="sm:col-span-3">{count.notes}</p>}
                {count.reverse_reason && <p className="sm:col-span-3">{t('Reversed')}: {count.reverse_reason}</p>}
                {count.cancel_reason && <p className="sm:col-span-3">{t('Cancelled')}: {count.cancel_reason}</p>}
            </CardContent></Card>

            <Card>
                <CardHeader><CardTitle>{t('Products')}</CardTitle></CardHeader>
                <CardContent className="space-y-3">
                    <p className="text-sm text-muted-foreground">{open ? t('Stock on hand is shown as it is now. Approval uses the stock on hand at that moment.') : t('Stock on hand as it was when the count was approved.')}</p>
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50"><tr>{[t('Item'), t('SKU'), t('On hand'), t('Counted'), t('Difference'), t('Unit cost'), t('Value')].map(h => <th key={h} className="p-3 text-start font-medium">{h}</th>)}</tr></thead>
                            <tbody>{lines.map((l: any) => {
                                const isUnknown = l.difference !== 0 && l.unit_cost === null;
                                return <tr key={l.id} className={`border-t ${isUnknown ? 'bg-amber-50 dark:bg-amber-950/40' : ''}`}>
                                    <td className="p-3">{l.item}</td>
                                    <td className="p-3">{l.sku || '-'}</td>
                                    <td className="p-3 text-end">{qty(l.system)}</td>
                                    <td className="p-3 text-end">{editable
                                        ? <input type="number" min="0" step="any" className="h-8 w-28 rounded-md border bg-background px-2 text-end" value={counted[l.id] ?? ''} onChange={e => setCounted({ ...counted, [l.id]: e.target.value })} aria-label={`${t('Counted')} ${l.item}`} />
                                        : (l.counted === null ? '-' : qty(l.counted))}</td>
                                    <td className="p-3 text-end">{l.counted === null ? '-' : qty(l.difference)}</td>
                                    <td className="p-3 text-end">{l.unit_cost === null ? t('Unknown') : money(l.unit_cost)}</td>
                                    <td className="p-3 text-end">{l.counted === null ? '-' : l.difference === 0 ? money(0) : l.value === null ? t('Unknown') : money(l.value)}</td>
                                </tr>;
                            })}</tbody>
                        </table>
                    </div>
                    {open && unknown.length > 0 && <p className="text-sm text-amber-800 dark:text-amber-300">{t('Products with a difference and no cost cannot be approved: their value is unknown, not zero.')}</p>}
                    {editable && <div className="flex flex-wrap gap-2">
                        <Button variant="outline" onClick={() => router.put(route('product-service.stock-counts.counts', count.id), { counts: counted }, { preserveScroll: true })}>{t('Save counts')}</Button>
                        <Button onClick={() => router.put(route('product-service.stock-counts.counts', count.id), { counts: counted }, { preserveScroll: true, onSuccess: () => act('submit') })}>{t('Save and submit for approval')}</Button>
                    </div>}
                </CardContent>
            </Card>

            {open && posting && <Card><CardHeader><CardTitle>{t('Journal preview')}</CardTitle></CardHeader><CardContent className="space-y-2 text-sm">
                {journalPreview.length === 0 ? <p className="text-muted-foreground">{t('No journal: there is no valued difference yet, or the count accounts are not set.')}</p>
                    : <table className="w-full"><thead><tr className="text-muted-foreground"><th className="py-1 text-start">{t('Account')}</th><th className="py-1 text-end">{t('Debit')}</th><th className="py-1 text-end">{t('Credit')}</th></tr></thead>
                        <tbody>{journalPreview.map((j: any, i: number) => <tr key={i} className="border-t"><td className="py-1">{j.account}</td><td className="py-1 text-end">{j.debit ? money(j.debit) : ''}</td><td className="py-1 text-end">{j.credit ? money(j.credit) : ''}</td></tr>)}</tbody></table>}
            </CardContent></Card>}

            {journals.length > 0 && <Card><CardHeader><CardTitle>{t('Journals')}</CardTitle></CardHeader><CardContent className="space-y-1 text-sm">
                {journals.map((j: any) => <p key={j.id}>{j.journal_number} · {formatDate(j.journal_date)} · {t(label(j.status))}</p>)}
            </CardContent></Card>}

            {enabled && <Card><CardContent className="flex flex-wrap items-end gap-2 p-5">
                {submitted && can.approve && <Button onClick={() => act('approve')} disabled={unknown.length > 0}>{t('Approve count')}</Button>}
                {submitted && can.approve && <Button variant="outline" onClick={() => act('recount')}>{t('Send back for recount')}</Button>}
                {open && can.edit && <Button variant="outline" onClick={() => act('cancel')}>{t('Cancel count')}</Button>}
                {count.status === 'approved' && can.reverse && <>
                    <label className="block flex-1 space-y-1 text-sm"><span className="font-medium">{t('Reason for reversing')}</span>
                        <input className="h-9 w-full rounded-md border bg-background px-3" value={reason} onChange={e => setReason(e.target.value)} /></label>
                    <Button variant="destructive" disabled={!reason.trim()} onClick={() => act('reverse', { reason })}>{t('Reverse count')}</Button>
                </>}
            </CardContent></Card>}
        </div>
    </AuthenticatedLayout>;
}
