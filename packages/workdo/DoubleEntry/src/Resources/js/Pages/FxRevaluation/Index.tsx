import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Account { id: number; code: string; name: string; category: string }
interface Rate { id: number; rate_date: string; currency_code: string; rate: string; notes: string | null }
interface Review { id: number; reason: string; reviewer: string; date: string; current: boolean }
interface Run { id: number; revaluation_date: string; reversal_date: string; gain: number; loss: number; status: string; cancel_reason: string | null; documents: number; journal_id: number | null; journal_number: string | null; reversal_journal_id: number | null; reversal_journal_number: string | null }
interface Posting { enabled: boolean; can_post: boolean; can_cancel: boolean; runs: Run[] }
interface Flagged { type: string; type_label: string; id: number; number: string; party: string; currency: string; rate: number; open: number; reasons: string[]; url: string | null; review: Review | null }

/** Shakir Step 5 stage S3 (PROVISIONAL): closing rates and accounts for the FX revaluation preview. D3a adds month-end posting behind its own switch. */
export default function Index({ enabled, baseCurrency, rates, currencies, gainAccountId, lossAccountId, accounts, flagged, posting }: {
    enabled: boolean; baseCurrency: string; rates: Rate[]; currencies: string[]; gainAccountId: number | null; lossAccountId: number | null; accounts: Account[]; flagged: Flagged[]; posting: Posting;
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const rateForm = useForm<any>({ rate_date: '', currency_code: currencies[0] ?? '', rate: '', notes: '' });
    const accountForm = useForm<any>({ gain_account_id: gainAccountId ?? '', loss_account_id: lossAccountId ?? '' });
    const [previewDate, setPreviewDate] = useState('');
    const reviewForm = useForm<any>({ document_type: '', document_id: '', reason: '' });
    const pageErrors: any = (usePage().props as any).errors ?? {};
    const [runDate, setRunDate] = useState('');
    const [cancelId, setCancelId] = useState<number | null>(null);
    const [cancelReason, setCancelReason] = useState('');
    const errors: any = { ...pageErrors, ...rateForm.errors, ...accountForm.errors, ...reviewForm.errors };
    const error = (key: string) => errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>;
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('FX Revaluation') }]} pageTitle={t('FX Revaluation')}>
        <Head title={t('FX Revaluation')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: the revaluation policy and accounts are waiting for approval by the accounts team. The closing rates feed only the FX Revaluation Preview report. Nothing is posted, and no balance or journal changes.')}
            </p>

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('FX revaluation is switched on.') : t('FX revaluation is switched off.')}</p>
                    {!enabled && <p className="text-sm text-muted-foreground">{t('While it is off, rates and accounts cannot be changed and the preview report is empty.')}</p>}</div>
                <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.fx-revaluation.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}
                </Button>
            </CardContent></Card>

            <Card>
                <CardHeader><CardTitle>{t('Unrealised gain and loss accounts')}</CardTitle></CardHeader>
                <CardContent>
                    <form className="grid gap-3 md:grid-cols-3 md:items-end" onSubmit={e => { e.preventDefault(); accountForm.put(route('double-entry.fx-revaluation.accounts'), { preserveScroll: true }); }}>
                        <label className="text-sm">{t('Unrealised gain account')}<select className={input} disabled={!enabled} value={accountForm.data.gain_account_id} onChange={e => accountForm.setData('gain_account_id', e.target.value)} aria-label={t('Unrealised gain account')}>
                            <option value="">{t('Not set')}</option>{accounts.filter(a => a.category === 'revenue').map(a => <option key={a.id} value={a.id}>{a.code} - {a.name}</option>)}</select>{error('gain_account_id')}</label>
                        <label className="text-sm">{t('Unrealised loss account')}<select className={input} disabled={!enabled} value={accountForm.data.loss_account_id} onChange={e => accountForm.setData('loss_account_id', e.target.value)} aria-label={t('Unrealised loss account')}>
                            <option value="">{t('Not set')}</option>{accounts.filter(a => a.category === 'expenses').map(a => <option key={a.id} value={a.id}>{a.code} - {a.name}</option>)}</select>{error('loss_account_id')}</label>
                        <Button type="submit" disabled={!enabled || accountForm.processing}>{t('Save accounts')}</Button>
                    </form>
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>{t('Closing rates')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <p className="text-sm text-muted-foreground">{t('Enter how much 1 unit of the currency is worth in {{base}} on the revaluation date.', { base: baseCurrency })}
                        {currencies.length > 0 && ' ' + t('Open documents today are in: {{list}}.', { list: currencies.join(', ') })}</p>
                    {enabled && <form className="grid gap-3 md:grid-cols-5 md:items-end" onSubmit={e => { e.preventDefault(); rateForm.post(route('double-entry.fx-revaluation.rates.store'), { preserveScroll: true, onSuccess: () => rateForm.reset('rate', 'notes') }); }}>
                        <label className="text-sm">{t('Revaluation date')}<input className={input} type="date" value={rateForm.data.rate_date} onChange={e => rateForm.setData('rate_date', e.target.value)} aria-label={t('Revaluation date')} />{error('rate_date')}</label>
                        <label className="text-sm">{t('Currency')}<input className={input} maxLength={3} value={rateForm.data.currency_code} onChange={e => rateForm.setData('currency_code', e.target.value.toUpperCase())} aria-label={t('Currency')} />{error('currency_code')}</label>
                        <label className="text-sm">{t('Closing Rate')}<input className={input} type="number" step="0.00000001" value={rateForm.data.rate} onChange={e => rateForm.setData('rate', e.target.value)} aria-label={t('Closing Rate')} />{error('rate')}</label>
                        <label className="text-sm">{t('Notes')}<input className={input} value={rateForm.data.notes} onChange={e => rateForm.setData('notes', e.target.value)} aria-label={t('Notes')} /></label>
                        <Button type="submit" disabled={rateForm.processing}>{t('Save rate')}</Button>
                    </form>}
                    {rates.length === 0 ? <p className="text-sm text-muted-foreground">{t('No closing rates yet.')}</p> :
                        <table className="w-full text-sm"><thead><tr className="border-b">
                            {[t('Revaluation date'), t('Currency'), t('Closing Rate'), t('Notes'), ''].map((h, i) => <th key={i} className="p-2 text-start">{h}</th>)}
                        </tr></thead><tbody>{rates.map(r => <tr key={r.id} className="border-b">
                            <td className="p-2">{r.rate_date}</td><td className="p-2">{r.currency_code} / {baseCurrency}</td><td className="p-2">{Number(r.rate)}</td><td className="p-2">{r.notes}</td>
                            <td className="p-2 text-end">{enabled && <Button size="sm" variant="outline" onClick={() => router.delete(route('double-entry.fx-revaluation.rates.destroy', r.id), { preserveScroll: true })}>{t('Delete')}</Button>}</td>
                        </tr>)}</tbody></table>}
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>{t('Documents left out of the proposed journal')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <p className="text-sm text-muted-foreground">{t('These open foreign-currency documents have a rate that is not verified or payments that do not explain their balance. They stay in the preview but are left out of the proposed journal. Correct the document, or record a review if it is right as it is. A review never changes the document, its payments or its rate, and it stops applying if the document changes.')}</p>
                    {flagged.length === 0 ? <p className="text-sm text-muted-foreground">{t('No flagged documents today.')}</p> :
                        <table className="w-full text-sm"><thead><tr className="border-b">
                            {[t('Type'), t('Number'), t('Customer / Vendor'), t('Currency'), t('Saved Rate'), t('Open in Document Currency'), t('Needs a look'), t('Review'), ''].map((h, i) => <th key={i} className="p-2 text-start">{h}</th>)}
                        </tr></thead><tbody>{flagged.map(d => <tr key={d.type + d.id} className="border-b align-top">
                            <td className="p-2">{d.type_label}</td>
                            <td className="p-2">{d.url ? <a className="text-primary underline" href={d.url}>{d.number}</a> : d.number}</td>
                            <td className="p-2">{d.party}</td><td className="p-2">{d.currency}</td><td className="p-2">{Number(d.rate)}</td><td className="p-2">{d.open.toFixed(2)}</td>
                            <td className="p-2">{d.reasons.join(' ')}</td>
                            <td className="p-2">{d.review ? <span className={d.review.current ? '' : 'text-red-600 dark:text-red-300'}>
                                {d.review.current ? t('Included by manual review: source data unchanged. Reviewed by {{name}} on {{date}}: {{reason}}', { name: d.review.reviewer, date: d.review.date, reason: d.review.reason })
                                    : t('The review of {{date}} no longer applies: the document changed after it.', { date: d.review.date })}</span> : t('Not reviewed')}</td>
                            <td className="p-2 text-end">{enabled && (d.review
                                ? <Button size="sm" variant="outline" onClick={() => router.delete(route('double-entry.fx-revaluation.reviews.destroy', d.review!.id), { preserveScroll: true })}>{t('Remove review')}</Button>
                                : reviewForm.data.document_id === d.id && reviewForm.data.document_type === d.type
                                    ? <form className="flex min-w-64 flex-col gap-2" onSubmit={e => { e.preventDefault(); reviewForm.post(route('double-entry.fx-revaluation.reviews.store'), { preserveScroll: true, onSuccess: () => reviewForm.reset() }); }}>
                                        <textarea className="rounded-md border bg-background px-2 py-1 text-sm" rows={2} value={reviewForm.data.reason} onChange={e => reviewForm.setData('reason', e.target.value)} aria-label={t('Review reason')} placeholder={t('Why the document is right as it is')} />
                                        {error('reason')}{error('document_id')}
                                        <div className="flex gap-2"><Button size="sm" type="submit" disabled={reviewForm.processing}>{t('Save review')}</Button>
                                            <Button size="sm" type="button" variant="ghost" onClick={() => reviewForm.reset()}>{t('Cancel')}</Button></div>
                                    </form>
                                    : <Button size="sm" variant="outline" onClick={() => { reviewForm.clearErrors(); reviewForm.setData({ document_type: d.type, document_id: d.id, reason: '' }); }}>{t('Mark as reviewed')}</Button>)}</td>
                        </tr>)}</tbody></table>}
                </CardContent>
            </Card>

            <Card><CardContent className="flex flex-wrap items-end gap-3 p-5">
                <label className="text-sm">{t('Revaluation date')}<input className={input} type="date" value={previewDate} onChange={e => setPreviewDate(e.target.value)} aria-label={t('Preview date')} /></label>
                <Button variant="outline" disabled={!previewDate} onClick={() => window.open(route('double-entry.reports.finance.print', { report: 'fx-revaluation-preview', as_of_date: previewDate }), '_blank')}>{t('Open the preview')}</Button>
                <p className="text-sm text-muted-foreground">{t('The preview is also in Reports, Finance Reports, FX Revaluation Preview (Provisional).')}</p>
            </CardContent></Card>

            <Card>
                <CardHeader><CardTitle>{t('Month-end posting')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <p className="text-sm text-muted-foreground">{t('Posts the revaluation of open foreign-currency invoices and bills on a month end, and its reversal on day 1 of the next month. One receivables or payables line per document, with its customer or vendor. Documents whose payments and balance do not agree are never posted. Foreign-currency bank accounts are not revalued.')}</p>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="font-medium">{posting.enabled ? t('FX revaluation posting is switched on.') : t('FX revaluation posting is switched off.')}</p>
                        {enabled && posting.can_post && <Button variant={posting.enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.fx-revaluation.posting-switch'), { enabled: !posting.enabled }, { preserveScroll: true })}>
                            {posting.enabled ? t('Switch off') : t('Switch on')}</Button>}
                    </div>
                    {enabled && posting.enabled && posting.can_post && <form className="flex flex-wrap items-end gap-3" onSubmit={e => { e.preventDefault(); router.post(route('double-entry.fx-revaluation.runs.store'), { revaluation_date: runDate }, { preserveScroll: true }); }}>
                        <label className="text-sm">{t('Month end')}<input className={input} type="date" value={runDate} onChange={e => setRunDate(e.target.value)} aria-label={t('Month end')} />{error('revaluation_date')}</label>
                        <Button type="submit" disabled={!runDate}>{t('Post revaluation')}</Button>
                    </form>}
                    {error('cancel_reason')}
                    {posting.runs.length === 0 ? <p className="text-sm text-muted-foreground">{t('No revaluation posted yet.')}</p> :
                        <table className="w-full text-sm"><thead><tr className="border-b">
                            {[t('Month end'), t('Reversal'), t('Documents'), t('Gain'), t('Loss'), t('Journals'), t('Status'), ''].map((h, i) => <th key={i} className="p-2 text-start">{h}</th>)}
                        </tr></thead><tbody>{posting.runs.map(r => <tr key={r.id} className="border-b align-top">
                            <td className="p-2">{r.revaluation_date}</td><td className="p-2">{r.reversal_date}</td><td className="p-2">{r.documents}</td>
                            <td className="p-2">{r.gain.toFixed(2)}</td><td className="p-2">{r.loss.toFixed(2)}</td>
                            <td className="p-2">{[[r.journal_id, r.journal_number], [r.reversal_journal_id, r.reversal_journal_number]].filter(([id]) => id).map(([id, n]) =>
                                <a key={String(id)} className="me-2 text-primary underline" href={route('account.journal-entries.show', id as number)}>{n ?? '#' + id}</a>)}</td>
                            <td className="p-2">{r.status === 'posted' ? t('Posted') : t('Cancelled')}{r.cancel_reason ? ': ' + r.cancel_reason : ''}</td>
                            <td className="p-2 text-end">{r.status === 'posted' && posting.can_cancel && (cancelId === r.id
                                ? <form className="flex min-w-64 flex-col gap-2" onSubmit={e => { e.preventDefault(); router.post(route('double-entry.fx-revaluation.runs.cancel', r.id), { cancel_reason: cancelReason }, { preserveScroll: true, onSuccess: () => { setCancelId(null); setCancelReason(''); } }); }}>
                                    <textarea className="rounded-md border bg-background px-2 py-1 text-sm" rows={2} value={cancelReason} onChange={e => setCancelReason(e.target.value)} aria-label={t('Reason for cancelling')} placeholder={t('Reason for cancelling')} />
                                    <div className="flex gap-2"><Button size="sm" type="submit" variant="destructive">{t('Cancel revaluation')}</Button>
                                        <Button size="sm" type="button" variant="ghost" onClick={() => setCancelId(null)}>{t('Keep')}</Button></div>
                                </form>
                                : <Button size="sm" variant="outline" onClick={() => { setCancelId(r.id); setCancelReason(''); }}>{t('Cancel')}</Button>)}</td>
                        </tr>)}</tbody></table>}
                </CardContent>
            </Card>
        </div>
    </AuthenticatedLayout>;
}
