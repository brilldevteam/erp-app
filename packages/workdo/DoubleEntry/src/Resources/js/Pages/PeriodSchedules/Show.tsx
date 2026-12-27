import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Account { id: number; code: string; name: string; category: string }
interface Option { value: string; label: string }
interface JournalLine { account_id: number | null; account: string; debit: number; credit: number }
interface Period { period: string; from: string; to: string; days: number; amount: number; closed: boolean; journal: JournalLine[] }
interface Detail {
    source: { number: string; label: string; status: string; amount: number; url: string | null; cancelled: boolean } | null;
    periods: Period[]; total: number; flags: [string, string][];
}

const money = (v: number) => v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** Shakir Step 5 stage S2 (PROVISIONAL): one schedule, its months and the journals it would post. Nothing is posted. */
export default function Show({ enabled, schedule, detail, accounts, methods, categories, posting }: {
    enabled: boolean; schedule: any; detail: Detail; accounts: Account[]; methods: Option[]; categories: [string, string];
    posting?: { enabled: boolean; can_post: boolean; postings: Record<string, { date: string; amount: number; journal_number: string | null }> };
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const active = schedule.status === 'active';
    const [editing, setEditing] = useState(false);
    const form = useForm<any>({
        amount: String(schedule.amount), start_date: schedule.start_date, end_date: schedule.end_date, method: schedule.method,
        balance_account_id: schedule.balance_account_id ?? '', pl_account_id: schedule.pl_account_id ?? '', notes: schedule.notes ?? '', refresh_source: false,
    });
    const cancelForm = useForm<any>({ reason: '' });
    const pageErrors: any = (usePage().props as any).errors ?? {};
    const errors: any = { ...pageErrors, ...form.errors, ...cancelForm.errors };
    const error = (key: string) => errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>;
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
    const sourceChanged = detail.flags.some(f => f[0] === 'source_changed');
    // Finance phase 2 D2c (provisional): posting of the schedule.
    const [settleReason, setSettleReason] = useState('');
    const [runMonth, setRunMonth] = useState(new Date().toISOString().slice(0, 7));
    const activated = Boolean(schedule.activated_at);
    const canPost = Boolean(posting?.enabled && posting?.can_post) && ['prepayment', 'deferred_revenue'].includes(schedule.type);

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Accrual and Deferral Schedules'), url: route('double-entry.period-schedules.index') }, { label: schedule.number }]} pageTitle={schedule.number}>
        <Head title={schedule.number} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Preview only: nothing is posted. The journals below show what each month would post once the accounts team approves the policy.')}
            </p>

            {detail.flags.length > 0 && <div className="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800 dark:bg-red-950/40 dark:text-red-200">
                <p className="font-medium">{t('Needs a look')}</p>
                <ul className="list-disc ps-5">{detail.flags.map((f, i) => <li key={i}>{f[1]}</li>)}</ul>
            </div>}

            <Card>
                <CardHeader><CardTitle>{schedule.number} - {schedule.type_label}</CardTitle></CardHeader>
                <CardContent className="grid gap-2 text-sm md:grid-cols-2">
                    <p>{t('Source document')}: {detail.source ? (detail.source.url ? <a className="text-primary underline" href={detail.source.url}>{detail.source.number}</a> : detail.source.number) : t('Source line no longer exists')}
                        {detail.source && <> - {detail.source.label} ({money(detail.source.amount)})</>}</p>
                    <p>{t('Status')}: {active ? t('Active') : `${t('Cancelled')} - ${schedule.cancel_reason}`}</p>
                    <p>{t('Amount')}: {money(Number(schedule.amount))}</p>
                    <p>{t('Amount when saved')}: {money(Number(schedule.source_amount))}</p>
                    <p>{t('From')}: {schedule.start_date} {t('To')}: {schedule.end_date}</p>
                    <p>{t('Method')}: {schedule.method_label}</p>
                    <p>{t('Balance sheet account')}: {schedule.balance_account}</p>
                    <p>{t('Profit or loss account')}: {schedule.pl_account}</p>
                    {schedule.notes && <p className="md:col-span-2">{t('Notes')}: {schedule.notes}</p>}
                </CardContent>
            </Card>

            {posting && ['prepayment', 'deferred_revenue'].includes(schedule.type) && <Card>
                <CardHeader><CardTitle>{t('Posting')}</CardTitle></CardHeader>
                <CardContent className="space-y-3 text-sm">
                    <p className="text-muted-foreground">{activated
                        ? (schedule.settled_at ? t('This schedule is settled: everything is posted.') : t('This schedule is active for posting. It can no longer be changed.'))
                        : t('Activate posts the deferral entry (when the source line is posted to the profit or loss account) and locks the schedule. Each month is then posted with a recognition run. Provisional: waiting for approval by the accounts team.')}</p>
                    {!posting.enabled && <p className="text-muted-foreground">{t('Schedule posting is switched off.')}</p>}
                    {canPost && !activated && active && <Button onClick={() => router.post(route('double-entry.period-schedules.activate', schedule.id), {}, { preserveScroll: true })}>{t('Activate posting')}</Button>}
                    {canPost && activated && !schedule.settled_at && <div className="flex flex-wrap items-end gap-2">
                        <label>{t('Post months up to')}<input type="month" className={input} value={runMonth} onChange={e => setRunMonth(e.target.value)} /></label>
                        <Button variant="outline" onClick={() => router.post(route('double-entry.period-schedules.run'), { month: runMonth }, { preserveScroll: true })}>{t('Post recognition')}</Button>
                        <input className={input + ' max-w-64'} value={settleReason} onChange={e => setSettleReason(e.target.value)} placeholder={t('Reason')} />
                        <Button variant="destructive" disabled={!settleReason.trim()} onClick={() => router.post(route('double-entry.period-schedules.settle', schedule.id), { reason: settleReason }, { preserveScroll: true })}>{t('Settle the rest now')}</Button>
                    </div>}
                    {error('schedule')}{error('month')}{error('reason')}
                    {Object.keys(posting.postings).length > 0 && <table className="w-full">
                        <thead><tr className="text-left text-muted-foreground"><th className="py-1">{t('Period')}</th><th>{t('Date')}</th><th className="text-right">{t('Amount')}</th><th>{t('Journal')}</th></tr></thead>
                        <tbody>{Object.entries(posting.postings).map(([period, row]) => <tr key={period} className="border-t">
                            <td className="py-1">{period === 'deferral' ? t('Deferral entry') : period === 'settle' ? t('Settlement') : period}</td>
                            <td>{String(row.date).slice(0, 10)}</td><td className="text-right">{money(row.amount)}</td><td>{row.journal_number ?? '-'}</td>
                        </tr>)}</tbody>
                    </table>}
                </CardContent>
            </Card>}

            {active && enabled && !activated && <Card>
                <CardHeader><CardTitle>{t('Change or cancel')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    {!editing ? <Button variant="outline" onClick={() => setEditing(true)}>{t('Edit schedule')}</Button> :
                        <form className="grid gap-3 md:grid-cols-3" onSubmit={e => { e.preventDefault(); form.put(route('double-entry.period-schedules.update', schedule.id), { preserveScroll: true, onSuccess: () => setEditing(false) }); }}>
                            <label className="text-sm">{t('Amount')}<input className={input} type="number" step="0.01" value={form.data.amount} onChange={e => form.setData('amount', e.target.value)} aria-label={t('Amount')} />{error('amount')}</label>
                            <label className="text-sm">{t('Start date')}<input className={input} type="date" value={form.data.start_date} onChange={e => form.setData('start_date', e.target.value)} aria-label={t('Start date')} />{error('start_date')}</label>
                            <label className="text-sm">{t('End date')}<input className={input} type="date" value={form.data.end_date} onChange={e => form.setData('end_date', e.target.value)} aria-label={t('End date')} />{error('end_date')}</label>
                            <label className="text-sm">{t('Method')}<select className={input} value={form.data.method} onChange={e => form.setData('method', e.target.value)} aria-label={t('Method')}>
                                {methods.map(m => <option key={m.value} value={m.value}>{m.label}</option>)}</select></label>
                            <label className="text-sm">{t('Balance sheet account')}<select className={input} value={form.data.balance_account_id} onChange={e => form.setData('balance_account_id', e.target.value)} aria-label={t('Balance sheet account')}>
                                <option value="">{t('Not set')}</option>{accounts.filter(a => a.category === categories[0]).map(a => <option key={a.id} value={a.id}>{a.code} - {a.name}</option>)}</select>{error('balance_account_id')}</label>
                            <label className="text-sm">{t('Profit or loss account')}<select className={input} value={form.data.pl_account_id} onChange={e => form.setData('pl_account_id', e.target.value)} aria-label={t('Profit or loss account')}>
                                <option value="">{t('Not set')}</option>{accounts.filter(a => a.category === categories[1]).map(a => <option key={a.id} value={a.id}>{a.code} - {a.name}</option>)}</select>{error('pl_account_id')}</label>
                            <label className="text-sm md:col-span-2">{t('Notes')}<input className={input} value={form.data.notes} onChange={e => form.setData('notes', e.target.value)} aria-label={t('Notes')} /></label>
                            {sourceChanged && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.refresh_source} onChange={e => form.setData('refresh_source', e.target.checked)} />{t('Accept the source line\'s new amount')}</label>}
                            <div className="flex items-end gap-2"><Button type="submit" disabled={form.processing}>{t('Save schedule')}</Button><Button type="button" variant="outline" onClick={() => setEditing(false)}>{t('Close')}</Button></div>
                        </form>}
                    <form className="flex flex-wrap items-end gap-2" onSubmit={e => { e.preventDefault(); cancelForm.post(route('double-entry.period-schedules.cancel', schedule.id), { preserveScroll: true }); }}>
                        <label className="text-sm">{t('Reason to cancel')}<input className={input} value={cancelForm.data.reason} onChange={e => cancelForm.setData('reason', e.target.value)} aria-label={t('Reason to cancel')} />{error('reason')}</label>
                        <Button type="submit" variant="outline" disabled={cancelForm.processing}>{t('Cancel schedule')}</Button>
                    </form>
                    {error('schedule')}
                </CardContent>
            </Card>}

            <Card>
                <CardHeader><CardTitle>{t('Months and journal preview')}</CardTitle></CardHeader>
                <CardContent className="overflow-x-auto">
                    <table className="w-full text-sm"><thead><tr className="border-b">
                        {[t('Month'), t('From'), t('To'), t('Days'), t('Amount'), t('Journal preview')].map(h => <th key={h} className="p-2 text-start">{h}</th>)}
                    </tr></thead>
                        <tbody>{detail.periods.map(p => <tr key={p.period} className={`border-b align-top ${p.closed ? 'bg-amber-50 dark:bg-amber-950/30' : ''}`}>
                            <td className="p-2">{p.period}{p.closed && <span className="block text-xs text-amber-800 dark:text-amber-200">{t('Closed period')}</span>}</td>
                            <td className="p-2">{p.from}</td><td className="p-2">{p.to}</td><td className="p-2">{p.days}</td>
                            <td className="p-2 text-end">{money(p.amount)}</td>
                            <td className="p-2">{p.journal.map((l, i) => <div key={i}>{l.debit ? `${t('Dr')} ${l.account} ${money(l.debit)}` : `${t('Cr')} ${l.account} ${money(l.credit)}`}</div>)}</td>
                        </tr>)}
                            <tr className="font-medium"><td className="p-2" colSpan={4}>{t('Total')}</td><td className="p-2 text-end">{money(detail.total)}</td><td /></tr>
                        </tbody></table>
                </CardContent>
            </Card>
            <Link className="text-sm text-primary underline" href={route('double-entry.period-schedules.index')}>{t('Back to schedules')}</Link>
        </div>
    </AuthenticatedLayout>;
}
