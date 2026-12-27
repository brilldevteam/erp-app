import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { formatCurrency, formatDate } from '@/utils/helpers';

// Finance phase 2 D2b (provisional): bad-debt write-off of a posted sales invoice, as an invoice action.
interface WriteOffRow { id: number; date: string; amount: number; base_amount: number; reason: string; status: string; cancel_reason: string | null; journal_number: string | null }
interface WriteOffInfo { enabled: boolean; can_write_off: boolean; can_cancel: boolean; rows: WriteOffRow[] }

export default function InvoiceWriteOffPanel({ invoice, writeOff }: { invoice: any; writeOff: WriteOffInfo | null }) {
    const { t } = useTranslation();
    const today = new Date().toISOString().slice(0, 10);
    const [open, setOpen] = useState(false);
    const [amount, setAmount] = useState(String(invoice.balance_amount ?? ''));
    const [date, setDate] = useState(today);
    const [reason, setReason] = useState('');
    const [token] = useState(() => `${invoice.id}-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [cancelId, setCancelId] = useState<number | null>(null);
    const [cancelReason, setCancelReason] = useState('');

    if (!writeOff) return null;
    const canWriteOff = writeOff.enabled && writeOff.can_write_off && Number(invoice.balance_amount) > 0
        && ['posted', 'partial', 'overdue'].includes(invoice.status);
    if (!canWriteOff && writeOff.rows.length === 0) return null;

    const submit = () => {
        setBusy(true);
        router.post(route('double-entry.write-offs.store', invoice.id), { amount, write_off_date: date, reason, request_token: token }, {
            preserveScroll: true,
            onError: (e) => setErrors(e as Record<string, string>),
            onSuccess: () => { setOpen(false); setErrors({}); },
            onFinish: () => setBusy(false),
        });
    };
    const cancel = (id: number) => {
        setBusy(true);
        router.post(route('double-entry.write-offs.cancel', id), { reason: cancelReason }, {
            preserveScroll: true,
            onError: (e) => setErrors(e as Record<string, string>),
            onSuccess: () => { setCancelId(null); setCancelReason(''); setErrors({}); },
            onFinish: () => setBusy(false),
        });
    };

    return (
        <Card>
            <CardContent className="p-4 space-y-3 text-sm">
                <div className="flex items-center justify-between">
                    <p className="font-medium">{t('Bad-debt write-off')}</p>
                    {canWriteOff && !open && <Button size="sm" variant="outline" onClick={() => setOpen(true)}>{t('Write off')}</Button>}
                </div>
                {open && (
                    <div className="grid gap-2 md:grid-cols-4 items-end">
                        <label className="space-y-1">
                            <span className="text-muted-foreground">{t('Amount')}</span>
                            <input id="write_off_amount" type="number" step="0.01" min="0.01" className="h-9 w-full rounded-md border bg-background px-3" value={amount} onChange={e => setAmount(e.target.value)} />
                        </label>
                        <label className="space-y-1">
                            <span className="text-muted-foreground">{t('Date')}</span>
                            <input id="write_off_date" type="date" max={today} className="h-9 w-full rounded-md border bg-background px-3" value={date} onChange={e => setDate(e.target.value)} />
                        </label>
                        <label className="space-y-1 md:col-span-2">
                            <span className="text-muted-foreground">{t('Reason')}</span>
                            <input id="write_off_reason" className="h-9 w-full rounded-md border bg-background px-3" value={reason} onChange={e => setReason(e.target.value)} />
                        </label>
                        <div className="md:col-span-4 flex gap-2">
                            <Button size="sm" variant="destructive" disabled={busy || !reason.trim()} onClick={submit}>{t('Post write-off')}</Button>
                            <Button size="sm" variant="ghost" onClick={() => setOpen(false)}>{t('Cancel')}</Button>
                        </div>
                        <p className="md:col-span-4 text-xs text-muted-foreground">{t('Posts Dr Bad debt / Cr Accounts receivable and reduces the open balance. Provisional: the write-off policy is waiting for approval by the accounts team.')}</p>
                    </div>
                )}
                {Object.values(errors).filter(Boolean).map((e, i) => <p key={i} className="text-destructive">{e}</p>)}
                {writeOff.rows.length > 0 && (
                    <table className="w-full">
                        <thead><tr className="text-left text-muted-foreground">
                            <th className="py-1">{t('Date')}</th><th>{t('Amount')}</th><th>{t('Reason')}</th><th>{t('Journal')}</th><th>{t('Status')}</th><th></th>
                        </tr></thead>
                        <tbody>
                            {writeOff.rows.map(row => (
                                <tr key={row.id} className="border-t align-top">
                                    <td className="py-1">{formatDate(row.date)}</td>
                                    <td>{formatCurrency(row.amount)}</td>
                                    <td>{row.reason}{row.cancel_reason ? ` (${t('Cancelled')}: ${row.cancel_reason})` : ''}</td>
                                    <td>{row.journal_number ?? '-'}</td>
                                    <td>{row.status === 'posted' ? t('Written off') : t('Cancelled')}</td>
                                    <td className="text-right">
                                        {row.status === 'posted' && writeOff.enabled && writeOff.can_cancel && (cancelId === row.id ? (
                                            <span className="inline-flex gap-1">
                                                <input className="h-8 rounded-md border bg-background px-2" value={cancelReason} onChange={e => setCancelReason(e.target.value)} placeholder={t('Reason')} />
                                                <Button size="sm" variant="destructive" disabled={busy || !cancelReason.trim()} onClick={() => cancel(row.id)}>{t('Confirm')}</Button>
                                            </span>
                                        ) : <Button size="sm" variant="ghost" onClick={() => setCancelId(row.id)}>{t('Cancel write-off')}</Button>)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </CardContent>
        </Card>
    );
}
