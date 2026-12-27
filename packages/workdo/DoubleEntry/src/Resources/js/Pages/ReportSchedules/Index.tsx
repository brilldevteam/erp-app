import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Option { key: string; label?: string; title?: string }
interface Schedule { id: number; name: string; report: string; period: string; frequency: string; run_day: number | null; recipient_ids: number[]; is_active: boolean; next_due: string; deliverable: number }
interface UserOption { id: number; name: string; email: string }
interface PreviewRecipient { user_id: number; name: string; email: string | null; would_receive: boolean; reasons: string[]; subject?: string; file?: string; rows?: number; summary?: { label: string; value: any }[]; notes?: string[]; figures_hidden?: string }
interface Preview { id: number; run_date: string; period: string; title: string; recipients: PreviewRecipient[]; sent: boolean }
interface Assumption { id: number; expected_date: string; direction: 'in' | 'out'; amount: number; label: string; notes: string | null }
interface Props {
    canAssumptions?: boolean; assumptions?: Assumption[];
    forecastEnabled: boolean; schedulesEnabled: boolean; canForecast: boolean; canSchedules: boolean; schedules: Schedule[];
    reports: Option[]; users: UserOption[]; periods: Option[]; frequencies: Option[]; preview: Preview | null;
    emailLocked?: boolean; deliveries?: Delivery[];
}
interface Delivery { id: number; schedule: string | null; due_date: string; recipient: string | null; status: string; reason: string | null; attempts: number; sent_at: string | null }

const input = 'w-full rounded-md border px-2 py-1 text-sm dark:bg-transparent';

function ScheduleForm({ schedule, props, onDone }: { schedule?: Schedule; props: Props; onDone?: () => void }) {
    const { t } = useTranslation();
    const form = useForm<any>({
        name: schedule?.name ?? '', report: schedule?.report ?? props.reports[0]?.key ?? '', period: schedule?.period ?? 'run_date',
        frequency: schedule?.frequency ?? 'weekly', run_day: schedule?.run_day ?? 1, recipient_ids: schedule?.recipient_ids ?? [], is_active: schedule?.is_active ?? true,
    });
    const toggle = (id: number) => form.setData('recipient_ids', form.data.recipient_ids.includes(id) ? form.data.recipient_ids.filter((x: number) => x !== id) : [...form.data.recipient_ids, id]);
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => { if (!schedule) form.reset(); onDone?.(); } };
        schedule ? form.put(route('double-entry.report-schedules.update', schedule.id), opts) : form.post(route('double-entry.report-schedules.store'), opts);
    };
    const err = (k: string) => (form.errors as any)[k] && <p className="text-xs text-red-600">{(form.errors as any)[k]}</p>;
    return <form onSubmit={submit} className="grid gap-2 md:grid-cols-4">
        <div className="md:col-span-2"><label className="text-xs">{t('Name')}</label><input className={input} value={form.data.name} onChange={e => form.setData('name', e.target.value)} />{err('name')}</div>
        <div className="md:col-span-2"><label className="text-xs">{t('Report')}</label>
            <select className={input} value={form.data.report} onChange={e => form.setData('report', e.target.value)}>{props.reports.map(r => <option key={r.key} value={r.key}>{r.title}</option>)}</select>{err('report')}</div>
        <div><label className="text-xs">{t('Period')}</label>
            <select className={input} value={form.data.period} onChange={e => form.setData('period', e.target.value)}>{props.periods.map(p => <option key={p.key} value={p.key}>{p.label}</option>)}</select></div>
        <div><label className="text-xs">{t('Frequency')}</label>
            <select className={input} value={form.data.frequency} onChange={e => form.setData('frequency', e.target.value)}>{props.frequencies.map(p => <option key={p.key} value={p.key}>{p.label}</option>)}</select></div>
        {form.data.frequency !== 'daily' && <div><label className="text-xs">{form.data.frequency === 'weekly' ? t('Weekday (1 Monday to 7 Sunday)') : t('Day of the month (1 to 28)')}</label>
            <input type="number" min={1} max={form.data.frequency === 'weekly' ? 7 : 28} className={input} value={form.data.run_day ?? ''} onChange={e => form.setData('run_day', e.target.value)} />{err('run_day')}</div>}
        {schedule && <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={!!form.data.is_active} onChange={e => form.setData('is_active', e.target.checked)} />{t('Active')}</label>}
        <div className="md:col-span-4"><label className="text-xs">{t('Recipients (users of this company)')}</label>
            <div className="flex flex-wrap gap-3 rounded-md border p-2">{props.users.map(u => <label key={u.id} className="flex items-center gap-1 text-sm">
                <input type="checkbox" checked={form.data.recipient_ids.includes(u.id)} onChange={() => toggle(u.id)} />{u.name}</label>)}</div>{err('recipient_ids')}</div>
        <div className="flex gap-2"><Button type="submit" size="sm" disabled={form.processing}>{t('Save schedule')}</Button>
            {onDone && <Button type="button" size="sm" variant="outline" onClick={onDone}>{t('Cancel')}</Button>}</div>
    </form>;
}

/** Shakir Step 5 stage S12 (PROVISIONAL): cash-flow forecast switch and scheduled report emails (G1: sent by the server cron only while switched on and the email lock is open). */
export default function Index(props: Props) {
    const { forecastEnabled, schedulesEnabled, canForecast, canSchedules, schedules, reports, users, preview } = props;
    const { t } = useTranslation();
    useFlashMessages();
    const [editing, setEditing] = useState<number | null>(null);
    const title = (key: string) => reports.find(r => r.key === key)?.title ?? key;
    const userName = (id: number) => users.find(u => u.id === id)?.name ?? `#${id}`;

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Cash Forecast and Report Emails') }]} pageTitle={t('Cash Forecast and Report Emails')}>
        <Head title={t('Cash Forecast and Report Emails')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: the forecast method and the report email rules are waiting for approval by the accounts team. Nothing here changes a document or a journal. Report emails are sent only while they are switched on and the server allows finance emails.')}
            </p>

            {canForecast && <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{forecastEnabled ? t('The cash-flow forecast is switched on.') : t('The cash-flow forecast is switched off.')}</p>
                    {!forecastEnabled && <p className="text-sm text-muted-foreground">{t('While it is off, the Cash-Flow Forecast report is empty.')}</p>}
                    {forecastEnabled && <Link className="text-sm text-primary underline" href={route('double-entry.reports.finance.print', { report: 'cash-flow-forecast' })}>{t('Open the forecast')}</Link>}</div>
                <Button variant={forecastEnabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.report-schedules.forecast-switch'), { enabled: !forecastEnabled }, { preserveScroll: true })}>
                    {forecastEnabled ? t('Switch off') : t('Switch on')}</Button>
            </CardContent></Card>}

            {props.canAssumptions && forecastEnabled && <AssumptionsCard assumptions={props.assumptions ?? []} />}

            {canSchedules && <>
                <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                    <div><p className="font-medium">{schedulesEnabled ? t('Scheduled report emails are switched on.') : t('Scheduled report emails are switched off.')}</p>
                        <p className="text-sm text-muted-foreground">{props.emailLocked ? t('Finance emails are locked on this server until they have been approved.') : t('Due reports are sent by the server from 06:00 (Qatar time), every 5 minutes. Each recipient gets only the rows they may see.')}</p></div>
                    <Button variant={schedulesEnabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.report-schedules.switch'), { enabled: !schedulesEnabled }, { preserveScroll: true })}>
                        {schedulesEnabled ? t('Switch off') : t('Switch on')}</Button>
                </CardContent></Card>

                {schedulesEnabled && <Card><CardHeader><CardTitle>{t('New schedule')}</CardTitle></CardHeader><CardContent><ScheduleForm props={props} /></CardContent></Card>}

                <Card>
                    <CardHeader><CardTitle>{t('Schedules')}</CardTitle></CardHeader>
                    <CardContent className="space-y-3">
                        {schedules.length === 0 ? <p className="text-sm text-muted-foreground">{t('No schedules yet.')}</p> : schedules.map(s => <div key={s.id} className="rounded-md border p-3 text-sm">
                            {editing === s.id ? <ScheduleForm schedule={s} props={props} onDone={() => setEditing(null)} /> : <div className="flex flex-wrap items-center justify-between gap-2">
                                <div><p className="font-medium">{s.name}{!s.is_active && ` (${t('switched off')})`}</p>
                                    <p className="text-muted-foreground">{title(s.report)} · {props.periods.find(p => p.key === s.period)?.label} · {props.frequencies.find(f => f.key === s.frequency)?.label}{s.run_day ? ` (${s.run_day})` : ''}</p>
                                    <p className="text-muted-foreground">{t('Recipients')}: {s.recipient_ids.map(userName).join(', ')} · {t('Allowed now')}: {s.deliverable} · {t('Next due')}: {s.next_due}</p></div>
                                <div className="flex gap-2">
                                    <Button size="sm" variant="outline" onClick={() => router.get(route('double-entry.report-schedules.index'), { preview: s.id }, { preserveScroll: true, preserveState: true })}>{t('Preview what would be sent')}</Button>
                                    {schedulesEnabled && <Button size="sm" variant="outline" onClick={() => router.post(route('double-entry.report-schedules.test', s.id), {}, { preserveScroll: true })}>{t('Send me a test email')}</Button>}
                                    {schedulesEnabled && <Button size="sm" variant="outline" onClick={() => setEditing(s.id)}>{t('Edit')}</Button>}
                                </div></div>}
                        </div>)}
                    </CardContent>
                </Card>

                {(props.deliveries?.length ?? 0) > 0 && <Card>
                    <CardHeader><CardTitle>{t('Sent and pending report emails')}</CardTitle></CardHeader>
                    <CardContent><table className="w-full text-sm"><thead><tr className="text-left text-muted-foreground"><th className="py-1">{t('Due date')}</th><th>{t('Schedule')}</th><th>{t('Recipient')}</th><th>{t('Status')}</th><th>{t('Details')}</th></tr></thead>
                        <tbody>{props.deliveries!.map(d => <tr key={d.id} className="border-t align-top"><td className="py-1">{d.due_date}</td><td>{d.schedule}</td><td>{d.recipient}</td>
                            <td>{({ pending: t('Waiting'), sending: t('Sending'), sent: t('Sent'), retrying: t('Will try again'), failed: t('Failed'), skipped: t('Not sent'), unknown: t('Unknown: check before resending') } as Record<string, string>)[d.status] ?? d.status}{d.attempts > 1 ? ` (${d.attempts})` : ''}</td>
                            <td className="text-muted-foreground">{d.sent_at ? t('Sent at {{time}}', { time: d.sent_at }) : d.reason}</td></tr>)}</tbody></table></CardContent>
                </Card>}

                {preview && <Card>
                    <CardHeader><CardTitle>{t('Preview of the next email (this preview sends nothing)')}</CardTitle></CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        <p>{preview.title} · {preview.period} · {t('Run date')}: {preview.run_date}</p>
                        {preview.recipients.map(r => <div key={r.user_id} className={`rounded-md border p-3 ${r.would_receive ? '' : 'bg-amber-50 dark:bg-amber-950/30'}`}>
                            <p className="font-medium">{r.name} {r.email && <span className="text-muted-foreground">({r.email})</span>}: {r.would_receive ? t('would receive it') : t('would NOT receive it')}</p>
                            {r.reasons.length > 0 && <ul className="list-disc ps-6">{r.reasons.map(x => <li key={x}>{x}</li>)}</ul>}
                            {r.would_receive && <><p>{t('Subject')}: {r.subject} · {t('File')}: {r.file}{r.figures_hidden ? '' : ` · ${t('Rows')}: ${r.rows}`}</p>{r.figures_hidden && <p className="text-muted-foreground">{r.figures_hidden}</p>}
                                <ul className="list-disc ps-6">{r.summary?.map(x => <li key={x.label}>{x.label}: {String(x.value)}</li>)}</ul></>}
                        </div>)}
                    </CardContent>
                </Card>}
            </>}
        </div>
    </AuthenticatedLayout>;
}

/** Finance phase 2 D3c (PROVISIONAL): manual cash-forecast assumptions, shown in the forecast as estimates. */
function AssumptionsCard({ assumptions }: { assumptions: Assumption[] }) {
    const { t } = useTranslation();
    const form = useForm<any>({ expected_date: '', direction: 'in', amount: '', label: '', notes: '' });
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
    const error = (key: string) => (form.errors as any)[key] && <span className="block text-xs text-red-600 dark:text-red-300">{(form.errors as any)[key]}</span>;

    return <Card>
        <CardHeader><CardTitle>{t('Forecast assumptions')}</CardTitle></CardHeader>
        <CardContent className="space-y-4">
            <p className="text-sm text-muted-foreground">{t('Expected receipts or payments that are not documents yet, such as a planned capital injection or a tax payment. They are shown in the forecast as estimates, apart from documents. Nothing is posted.')}</p>
            <form className="grid gap-3 md:grid-cols-6 md:items-end" onSubmit={e => { e.preventDefault(); form.post(route('double-entry.report-schedules.assumptions.store'), { preserveScroll: true, onSuccess: () => form.reset() }); }}>
                <label className="text-sm">{t('Expected date')}<input className={input} type="date" value={form.data.expected_date} onChange={e => form.setData('expected_date', e.target.value)} aria-label={t('Expected date')} />{error('expected_date')}</label>
                <label className="text-sm">{t('Direction')}<select className={input} value={form.data.direction} onChange={e => form.setData('direction', e.target.value)} aria-label={t('Direction')}>
                    <option value="in">{t('Money in')}</option><option value="out">{t('Money out')}</option></select></label>
                <label className="text-sm">{t('Amount')}<input className={input} type="number" step="0.01" value={form.data.amount} onChange={e => form.setData('amount', e.target.value)} aria-label={t('Amount')} />{error('amount')}</label>
                <label className="text-sm">{t('Label')}<input className={input} value={form.data.label} onChange={e => form.setData('label', e.target.value)} aria-label={t('Label')} />{error('label')}</label>
                <label className="text-sm">{t('Notes')}<input className={input} value={form.data.notes} onChange={e => form.setData('notes', e.target.value)} aria-label={t('Notes')} /></label>
                <Button type="submit" disabled={form.processing}>{t('Add assumption')}</Button>
            </form>
            {assumptions.length === 0 ? <p className="text-sm text-muted-foreground">{t('No assumptions yet.')}</p> :
                <table className="w-full text-sm"><thead><tr className="border-b">
                    {[t('Expected date'), t('Direction'), t('Amount'), t('Label'), t('Notes'), ''].map((h, i) => <th key={i} className="p-2 text-start">{h}</th>)}
                </tr></thead><tbody>{assumptions.map(a => <tr key={a.id} className="border-b">
                    <td className="p-2">{a.expected_date}</td><td className="p-2">{a.direction === 'in' ? t('Money in') : t('Money out')}</td>
                    <td className="p-2 text-end">{a.amount.toFixed(2)}</td><td className="p-2">{a.label}</td><td className="p-2">{a.notes}</td>
                    <td className="p-2 text-end"><Button size="sm" variant="outline" onClick={() => router.delete(route('double-entry.report-schedules.assumptions.destroy', a.id), { preserveScroll: true })}>{t('Delete')}</Button></td>
                </tr>)}</tbody></table>}
        </CardContent>
    </Card>;
}
