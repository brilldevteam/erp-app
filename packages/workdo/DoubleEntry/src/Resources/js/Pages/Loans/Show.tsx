import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import LoanFields, { LoanOptions } from './LoanFields';

interface JournalLine { account_id: number | null; account: string; side: 'debit' | 'credit'; debit: number; credit: number }
interface Journal { id: number; number: string; date: string; status: string; amount: number; url: string | null }
interface Instalment { no: number; due: string; opening: number | null; interest: number | null; principal: number | null; payment: number | null; closing: number | null; paid: number | null; state: string; closed: boolean; journal: JournalLine[] | null }
interface Payment { id: number; payment_date: string; amount: number; reference: string | null; notes: string | null; journal: Journal | null }
interface Detail {
    rows: Instalment[]; payments: Payment[]; drawdown: Journal | null; drawdown_journal: JournalLine[]; flags: [string, string][];
    totals: { interest: number | null; principal: number | null; payments: number | null; paid: number; unapplied: number; scheduled_balance: number | null; current: number | null; non_current: number | null };
}

interface Posting { id: number; kind: string; instalment_no: number | null; posting_date: string; reversal_date: string | null; principal: number; interest: number; amount: number; linked: boolean; payment_id: number | null; status: string; cancel_reason: string | null; journals: { id: number; number: string; url: string | null }[] }
interface PostingInfo { enabled: boolean; can_post: boolean; can_cancel: boolean; postings: Posting[] }

const money = (v: number | null | undefined, unknown: string) => v === null || v === undefined ? unknown : v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** Shakir Step 5 stage S9 (PROVISIONAL): one loan, its schedule, repayments and the journals it would post. D3b posts them behind its own switch. */
export default function Show({ enabled, asOf, loan, detail, options, posting }: { enabled: boolean; asOf: string; loan: any; detail: Detail; options: LoanOptions; posting: PostingInfo }) {
    const { t } = useTranslation();
    useFlashMessages();
    const U = t('Unknown');
    const active = loan.status === 'active';
    const [editing, setEditing] = useState(false);
    const form = useForm<any>({
        lender: loan.lender, reference: loan.reference ?? '', principal: String(loan.principal), annual_rate: loan.annual_rate ?? '', start_date: loan.start_date,
        first_payment_date: loan.first_payment_date, instalments: String(loan.instalments), frequency: loan.frequency, method: loan.method,
        liability_account_id: loan.liability_account_id ?? '', interest_account_id: loan.interest_account_id ?? '', bank_account_id: loan.bank_account_id ?? '',
        short_term_account_id: loan.short_term_account_id ?? '', drawdown_journal_number: detail.drawdown?.number ?? '', notes: loan.notes ?? '',
    });
    const payForm = useForm<any>({ payment_date: '', amount: '', reference: '', journal_number: '', notes: '' });
    const cancelForm = useForm<any>({ reason: '' });
    const pageErrors: any = (usePage().props as any).errors ?? {};
    const errors: any = { ...pageErrors, ...payForm.errors, ...cancelForm.errors, ...form.errors };
    const canPost = enabled && active && posting.enabled && posting.can_post;
    const posted = posting.postings.filter(p => p.status === 'posted');
    const postedNos = new Set(posted.filter(p => p.kind === 'instalment').map(p => p.instalment_no));
    const linkedPayments = new Set(posted.map(p => p.payment_id).filter(Boolean));
    const [paymentFor, setPaymentFor] = useState<Record<number, string>>({});
    const [monthEnd, setMonthEnd] = useState('');
    const [cancelId, setCancelId] = useState<number | null>(null);
    const [cancelReason, setCancelReason] = useState('');
    const postIt = (body: any) => router.post(route('double-entry.loans.postings.store', loan.id), body, { preserveScroll: true });
    const kinds: Record<string, string> = { drawdown: t('Drawdown'), instalment: t('Instalment'), reclass: t('Current portion') };
    const error = (key: string) => errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>;
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
    const states: Record<string, string> = { paid: t('Paid'), part_paid: t('Part paid'), overdue: t('Due, not paid'), not_due: t('Not due'), unknown: t('Unknown') };
    const lines = (js: JournalLine[] | null) => js === null ? U : js.map((l, i) => <div key={i}>{l.side === 'credit' ? `${t('Cr')} ${l.account} ${money(l.credit, U)}` : `${t('Dr')} ${l.account} ${money(l.debit, U)}`}</div>);
    const doc = (j: Journal | null) => j ? (j.url ? <a className="text-primary underline" href={j.url}>{j.number}</a> : j.number) : t('Not linked');

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Loans'), url: route('double-entry.loans.index') }, { label: loan.number }]} pageTitle={loan.number}>
        <Head title={loan.number} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Preview only: nothing is posted. The journals below show what the loan would post once the accounts team approves the policy.')}
            </p>
            {detail.flags.length > 0 && <div className="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800 dark:bg-red-950/40 dark:text-red-200">
                <p className="font-medium">{t('Needs a look')}</p>
                <ul className="list-disc ps-5">{detail.flags.map((f, i) => <li key={i}>{f[1]}</li>)}</ul>
            </div>}

            <Card>
                <CardHeader><CardTitle>{loan.number} - {loan.lender}</CardTitle></CardHeader>
                <CardContent className="grid gap-2 text-sm md:grid-cols-3">
                    <p>{t('Loan reference')}: {loan.reference ?? '-'}</p>
                    <p>{t('Loan amount')}: {money(Number(loan.principal), U)}</p>
                    <p>{t('Interest rate')}: {loan.annual_rate === null ? U : `${Number(loan.annual_rate)}%`}</p>
                    <p>{t('Drawdown date')}: {loan.start_date}</p>
                    <p>{t('First instalment date')}: {loan.first_payment_date}</p>
                    <p>{t('Instalments')}: {loan.instalments} ({loan.frequency_label})</p>
                    <p>{t('Repayment method')}: {loan.method_label}</p>
                    <p>{t('Status')}: {active ? t('Active') : `${t('Cancelled')} - ${loan.cancel_reason}`}</p>
                    <p>{t('Drawdown journal')}: {doc(detail.drawdown)}</p>
                    <p>{t('Loan liability account')}: {loan.liability_account}</p>
                    <p>{t('Interest expense account')}: {loan.interest_account}</p>
                    <p>{t('Bank account')}: {loan.bank_account}</p>
                    <p>{t('Short-term loan account')}: {loan.short_term_account}</p>
                    {loan.notes && <p className="md:col-span-3">{t('Notes')}: {loan.notes}</p>}
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>{t('Figures as of')} {asOf}</CardTitle></CardHeader>
                <CardContent className="space-y-3 text-sm">
                    <form className="flex items-end gap-2" onSubmit={e => { e.preventDefault(); router.get(route('double-entry.loans.show', loan.id), { as_of: (e.currentTarget.elements.namedItem('as_of') as HTMLInputElement).value }); }}>
                        <label>{t('As of')}<input name="as_of" className={input} type="date" defaultValue={asOf} aria-label={t('As of')} /></label>
                        <Button type="submit" variant="outline">{t('Show')}</Button>
                    </form>
                    <div className="grid gap-2 md:grid-cols-4">
                        <p>{t('Scheduled balance')}: {money(detail.totals.scheduled_balance, U)}</p>
                        <p>{t('Current portion (next 12 months)')}: {money(detail.totals.current, U)}</p>
                        <p>{t('Non-current portion')}: {money(detail.totals.non_current, U)}</p>
                        <p>{t('Repayments recorded')}: {money(detail.totals.paid, U)}</p>
                        <p>{t('Total interest')}: {money(detail.totals.interest, U)}</p>
                        <p>{t('Total principal')}: {money(detail.totals.principal, U)}</p>
                        <p>{t('Total instalments')}: {money(detail.totals.payments, U)}</p>
                    </div>
                    <div><p className="font-medium">{t('Drawdown journal preview')}</p>{lines(detail.drawdown_journal)}</div>
                </CardContent>
            </Card>

            {active && enabled && <Card>
                <CardHeader><CardTitle>{t('Record a repayment')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <p className="text-sm text-muted-foreground">{t('Recording a repayment here posts nothing; it only shows which instalments are paid.')}</p>
                    <form className="grid gap-3 md:grid-cols-5 md:items-end" onSubmit={e => { e.preventDefault(); payForm.post(route('double-entry.loans.payments.store', loan.id), { preserveScroll: true, onSuccess: () => payForm.reset() }); }}>
                        <label className="text-sm">{t('Payment date')}<input className={input} type="date" value={payForm.data.payment_date} onChange={e => payForm.setData('payment_date', e.target.value)} aria-label={t('Payment date')} />{error('payment_date')}</label>
                        <label className="text-sm">{t('Amount')}<input className={input} type="number" step="0.01" value={payForm.data.amount} onChange={e => payForm.setData('amount', e.target.value)} aria-label={t('Amount')} />{error('amount')}</label>
                        <label className="text-sm">{t('Reference')}<input className={input} value={payForm.data.reference} onChange={e => payForm.setData('reference', e.target.value)} aria-label={t('Reference')} /></label>
                        <label className="text-sm">{t('Journal number')}<input className={input} value={payForm.data.journal_number} onChange={e => payForm.setData('journal_number', e.target.value)} aria-label={t('Journal number')} />{error('journal_number')}</label>
                        <Button type="submit" disabled={payForm.processing}>{t('Record repayment')}</Button>
                    </form>
                    {!editing ? <Button variant="outline" onClick={() => setEditing(true)}>{t('Edit loan')}</Button> :
                        <form className="space-y-3" onSubmit={e => { e.preventDefault(); form.put(route('double-entry.loans.update', loan.id), { preserveScroll: true, onSuccess: () => setEditing(false) }); }}>
                            <LoanFields form={form} options={options} />
                            <div className="flex gap-2"><Button type="submit" disabled={form.processing}>{t('Save loan')}</Button><Button type="button" variant="outline" onClick={() => setEditing(false)}>{t('Close')}</Button></div>
                        </form>}
                    <form className="flex flex-wrap items-end gap-2" onSubmit={e => { e.preventDefault(); cancelForm.post(route('double-entry.loans.cancel', loan.id), { preserveScroll: true }); }}>
                        <label className="text-sm">{t('Reason to cancel')}<input className={input} value={cancelForm.data.reason} onChange={e => cancelForm.setData('reason', e.target.value)} aria-label={t('Reason to cancel')} />{error('reason')}</label>
                        <Button type="submit" variant="outline" disabled={cancelForm.processing}>{t('Cancel loan')}</Button>
                    </form>
                    {error('loan')}
                </CardContent>
            </Card>}

            <Card>
                <CardHeader><CardTitle>{t('Repayments recorded')}</CardTitle></CardHeader>
                <CardContent className="overflow-x-auto">
                    {detail.payments.length === 0 ? <p className="text-sm text-muted-foreground">{t('No repayments recorded.')}</p> :
                        <table className="w-full text-sm"><thead><tr className="border-b">{[t('Payment date'), t('Amount'), t('Reference'), t('Journal'), ''].map((h, i) => <th key={i} className="p-2 text-start">{h}</th>)}</tr></thead>
                            <tbody>{detail.payments.map(p => <tr key={p.id} className="border-b">
                                <td className="p-2">{p.payment_date}</td><td className="p-2 text-end">{money(p.amount, U)}</td><td className="p-2">{p.reference ?? '-'}</td>
                                <td className="p-2">{doc(p.journal)}</td>
                                <td className="p-2 text-end">{active && enabled && <Button size="sm" variant="ghost" onClick={() => router.delete(route('double-entry.loans.payments.destroy', p.id), { preserveScroll: true })}>{t('Remove')}</Button>}</td>
                            </tr>)}</tbody></table>}
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>{t('Repayment schedule and journal preview')}</CardTitle></CardHeader>
                <CardContent className="overflow-x-auto">
                    <table className="w-full text-sm"><thead><tr className="border-b">
                        {[t('No.'), t('Due date'), t('Opening balance'), t('Interest'), t('Principal'), t('Instalment'), t('Paid (recorded)'), t('State'), t('Journal preview'), ...(canPost ? [''] : [])].map((h, i) => <th key={i} className="p-2 text-start">{h}</th>)}
                    </tr></thead>
                        <tbody>{detail.rows.map(r => <tr key={r.no} className={`border-b align-top ${['overdue', 'unknown'].includes(r.state) ? 'bg-amber-50 dark:bg-amber-950/30' : ''}`}>
                            <td className="p-2">{r.no}</td>
                            <td className="p-2">{r.due}{r.closed && <span className="block text-xs text-amber-800 dark:text-amber-200">{t('Closed period')}</span>}</td>
                            <td className="p-2 text-end">{money(r.opening, U)}</td><td className="p-2 text-end">{money(r.interest, U)}</td>
                            <td className="p-2 text-end">{money(r.principal, U)}</td><td className="p-2 text-end">{money(r.payment, U)}</td>
                            <td className="p-2 text-end">{money(r.paid, U)}</td><td className="p-2">{states[r.state]}</td>
                            <td className="p-2 text-xs">{lines(r.journal)}</td>
                            {canPost && <td className="p-2">{postedNos.has(r.no) ? <span className="text-xs text-green-700 dark:text-green-300">{t('Posted')}</span>
                                : r.payment !== null && <div className="flex min-w-48 flex-col gap-1">
                                    <select className="h-8 rounded-md border bg-background px-2 text-xs" value={paymentFor[r.no] ?? ''} onChange={e => setPaymentFor({ ...paymentFor, [r.no]: e.target.value })} aria-label={t('Repayment')}>
                                        <option value="">{t('No repayment: date it on the due date')}</option>
                                        {detail.payments.filter(p => !linkedPayments.has(p.id)).map(p => <option key={p.id} value={p.id}>{p.payment_date} - {money(p.amount, U)}{p.journal ? ` (${p.journal.number})` : ''}</option>)}
                                    </select>
                                    <Button size="sm" variant="outline" onClick={() => postIt({ kind: 'instalment', instalment_no: r.no, payment_id: paymentFor[r.no] || null })}>{t('Post instalment')}</Button>
                                </div>}</td>}
                        </tr>)}</tbody></table>
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>{t('Loan postings')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <p className="text-sm text-muted-foreground">{t('Posts the drawdown, the instalments in order and the month-end current portion (reversed on day 1 of the next month). A repayment that already has a matching journal is linked, not posted again. Once a journal is posted, the loan terms and linked repayments cannot be changed.')}</p>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="font-medium">{posting.enabled ? t('Loan posting is switched on.') : t('Loan posting is switched off.')}</p>
                        {enabled && posting.can_post && <Button variant={posting.enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.loans.posting-switch'), { enabled: !posting.enabled }, { preserveScroll: true })}>
                            {posting.enabled ? t('Switch off') : t('Switch on')}</Button>}
                    </div>
                    {error('loan')}{error('instalment')}{error('payment_id')}{error('cancel_reason')}
                    {canPost && <div className="flex flex-wrap items-end gap-3">
                        {!posted.some(p => p.kind === 'drawdown') && !detail.drawdown && <Button onClick={() => postIt({ kind: 'drawdown' })}>{t('Post drawdown')}</Button>}
                        <label className="text-sm">{t('Month end')}<input className={input} type="date" value={monthEnd} onChange={e => setMonthEnd(e.target.value)} aria-label={t('Month end')} />{error('month_end')}</label>
                        <Button variant="outline" disabled={!monthEnd} onClick={() => postIt({ kind: 'reclass', month_end: monthEnd })}>{t('Post current portion')}</Button>
                    </div>}
                    {posting.postings.length === 0 ? <p className="text-sm text-muted-foreground">{t('Nothing posted from this loan yet.')}</p> :
                        <table className="w-full text-sm"><thead><tr className="border-b">
                            {[t('Type'), t('Date'), t('Principal'), t('Interest'), t('Amount'), t('Journals'), t('Status'), ''].map((h, i) => <th key={i} className="p-2 text-start">{h}</th>)}
                        </tr></thead><tbody>{posting.postings.map(p => <tr key={p.id} className="border-b align-top">
                            <td className="p-2">{kinds[p.kind] ?? p.kind}{p.instalment_no ? ` ${p.instalment_no}` : ''}{p.linked ? ` (${t('linked')})` : ''}</td>
                            <td className="p-2">{p.posting_date}{p.reversal_date ? ` / ${p.reversal_date}` : ''}</td>
                            <td className="p-2 text-end">{money(p.principal, U)}</td><td className="p-2 text-end">{money(p.interest, U)}</td><td className="p-2 text-end">{money(p.amount, U)}</td>
                            <td className="p-2">{p.journals.map(j => j.url ? <a key={j.id} className="me-2 text-primary underline" href={j.url}>{j.number}</a> : <span key={j.id} className="me-2">{j.number}</span>)}</td>
                            <td className="p-2">{p.status === 'posted' ? t('Posted') : t('Cancelled')}{p.cancel_reason ? ': ' + p.cancel_reason : ''}</td>
                            <td className="p-2 text-end">{p.status === 'posted' && posting.can_cancel && (cancelId === p.id
                                ? <form className="flex min-w-56 flex-col gap-2" onSubmit={e => { e.preventDefault(); router.post(route('double-entry.loans.postings.cancel', [loan.id, p.id]), { cancel_reason: cancelReason }, { preserveScroll: true, onSuccess: () => { setCancelId(null); setCancelReason(''); } }); }}>
                                    <textarea className="rounded-md border bg-background px-2 py-1 text-sm" rows={2} value={cancelReason} onChange={e => setCancelReason(e.target.value)} aria-label={t('Reason for cancelling')} placeholder={t('Reason for cancelling')} />
                                    <div className="flex gap-2"><Button size="sm" type="submit" variant="destructive">{t('Cancel posting')}</Button>
                                        <Button size="sm" type="button" variant="ghost" onClick={() => setCancelId(null)}>{t('Keep')}</Button></div>
                                </form>
                                : <Button size="sm" variant="outline" onClick={() => { setCancelId(p.id); setCancelReason(''); }}>{t('Cancel')}</Button>)}</td>
                        </tr>)}</tbody></table>}
                </CardContent>
            </Card>
            <Link className="text-sm text-primary underline" href={route('double-entry.loans.index')}>{t('Back to loans')}</Link>
        </div>
    </AuthenticatedLayout>;
}
