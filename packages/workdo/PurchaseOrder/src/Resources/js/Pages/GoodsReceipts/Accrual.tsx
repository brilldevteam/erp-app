import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';

/** Finance phase 2 D1c (provisional): month-end GRNI accrual for goods received and not yet billed. */
export default function Accrual({ periodEnd, enabled, preview, runs }: any) {
    const { t } = useTranslation();
    const { errors }: any = usePage().props;
    const form = useForm({ period_end: periodEnd });
    const money = (v: any) => v === null || v === undefined ? t('Unknown') : Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const posted = runs.find((r: any) => r.status === 'posted' && r.period_end === periodEnd);
    const cancel = (run: any) => {
        const reason = window.prompt(t('Reason for cancelling the accrual'));
        if (reason && reason.trim()) {
            router.post(route('goods-receipts.accrual.cancel', run.id), { cancel_reason: reason }, { preserveScroll: true });
        }
    };

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Goods Receipts'), url: route('goods-receipts.index') }, { label: t('GRNI accrual') }]} pageTitle={t('GRNI accrual')}>
        <Head title={t('GRNI accrual')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">{t('Provisional: these rules are waiting for approval by the accounts team. Keep them off for live work until they are approved.')}</p>
            {!enabled && <p className="text-sm text-muted-foreground">{t('Goods receipts are switched off for this company.')}</p>}
            <Card>
                <CardHeader><CardTitle>{t('Goods received, not yet billed')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <p className="text-sm text-muted-foreground">{t('Posting accrues Dr Inventory / Cr GRNI on the month end and reverses it on day 1 of the next month.')}</p>
                    <div className="flex flex-wrap items-end gap-3">
                        <label className="space-y-1 text-sm">
                            <span className="block font-medium">{t('Month end')}</span>
                            <input type="date" className="h-9 rounded-md border bg-background px-3 text-sm" value={form.data.period_end}
                                onChange={e => { form.setData('period_end', e.target.value); router.get(route('goods-receipts.accrual'), { period_end: e.target.value }, { preserveState: true, replace: true }); }} />
                        </label>
                        <Button disabled={!enabled || form.processing || Boolean(posted) || Number(preview.total) <= 0}
                            onClick={() => form.post(route('goods-receipts.accrual.store'), { preserveScroll: true })}>{t('Post accrual')}</Button>
                        {posted && <span className="text-sm text-muted-foreground">{t('Already posted for this month end.')}</span>}
                    </div>
                    {(errors?.period_end) && <p className="text-sm text-red-600 dark:text-red-300">{errors.period_end}</p>}
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead><tr className="border-b text-left">
                                <th className="py-2 pe-3">{t('Receipt')}</th><th className="py-2 pe-3">{t('Date')}</th><th className="py-2 pe-3">{t('Purchase order')}</th>
                                <th className="py-2 pe-3">{t('Item')}</th><th className="py-2 pe-3 text-end">{t('Quantity')}</th><th className="py-2 pe-3 text-end">{t('Unit cost')}</th><th className="py-2 text-end">{t('Amount')}</th>
                            </tr></thead>
                            <tbody>
                                {[...preview.lines, ...preview.unknown].map((l: any, i: number) => <tr key={i} className="border-b">
                                    <td className="py-1 pe-3">{l.receipt}</td><td className="py-1 pe-3">{l.receipt_date}</td><td className="py-1 pe-3">{l.order}</td><td className="py-1 pe-3">{l.item}</td>
                                    <td className="py-1 pe-3 text-end">{l.quantity}</td><td className="py-1 pe-3 text-end">{money(l.unit_cost)}</td><td className="py-1 text-end">{money(l.amount)}</td>
                                </tr>)}
                                {preview.lines.length + preview.unknown.length === 0 && <tr><td colSpan={7} className="py-3 text-center text-muted-foreground">{t('Nothing was received and not billed by this date.')}</td></tr>}
                            </tbody>
                            <tfoot><tr className="font-medium"><td colSpan={6} className="py-2 text-end">{t('Total to accrue')}</td><td className="py-2 text-end">{money(preview.total)}</td></tr></tfoot>
                        </table>
                    </div>
                    {preview.unknown.length > 0 && <p className="text-xs text-amber-700 dark:text-amber-300">{t('Lines with an Unknown cost (foreign order without a rate) are left out of the total.')}</p>}
                </CardContent>
            </Card>
            <Card>
                <CardHeader><CardTitle>{t('Accrual runs')}</CardTitle></CardHeader>
                <CardContent>
                    <table className="w-full text-sm">
                        <thead><tr className="border-b text-left">
                            <th className="py-2 pe-3">{t('Month end')}</th><th className="py-2 pe-3">{t('Journal')}</th><th className="py-2 pe-3">{t('Reversal')}</th>
                            <th className="py-2 pe-3 text-end">{t('Amount')}</th><th className="py-2 pe-3">{t('Status')}</th><th className="py-2"></th>
                        </tr></thead>
                        <tbody>
                            {runs.map((r: any) => <tr key={r.id} className="border-b">
                                <td className="py-1 pe-3">{r.period_end}</td><td className="py-1 pe-3">{r.journal}</td><td className="py-1 pe-3">{r.reversal} ({r.reversal_date})</td>
                                <td className="py-1 pe-3 text-end">{money(r.total)}</td>
                                <td className="py-1 pe-3">{r.status === 'posted' ? t('Posted') : t('Cancelled')}{r.cancel_reason ? `: ${r.cancel_reason}` : ''}</td>
                                <td className="py-1 text-end">{r.status === 'posted' && <Button size="sm" variant="outline" onClick={() => cancel(r)}>{t('Cancel')}</Button>}</td>
                            </tr>)}
                            {runs.length === 0 && <tr><td colSpan={6} className="py-3 text-center text-muted-foreground">{t('No accrual runs yet.')}</td></tr>}
                        </tbody>
                    </table>
                </CardContent>
            </Card>
        </div>
    </AuthenticatedLayout>;
}
