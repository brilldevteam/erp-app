import { Head, Link, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Account { id: number; code: string; name: string; category: string }
interface TypeOption { value: string; label: string; categories: [string, string] }
interface Option { value: string; label: string }
interface SourceLine { line_id: number; document_id: number; number: string; date: string; status: string; label: string; amount: number; final: boolean; cancelled: boolean }
interface Row { id: number; number: string; type: string; status: string; source: string | null; source_url: string | null; amount: number; start_date: string; end_date: string; months: number; flags: string[] }

const money = (v: number) => v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** Shakir Step 5 stage S2 (PROVISIONAL): accrual, prepayment and deferred-revenue schedules. Preview only. */
export default function Index({ enabled, schedules, accounts, types, methods, lookup }: {
    enabled: boolean; schedules: Row[]; accounts: Account[]; types: TypeOption[]; methods: Option[];
    lookup: { type: string; number: string; lines: SourceLine[] } | null;
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const [type, setType] = useState(lookup?.type ?? 'prepayment');
    const [number, setNumber] = useState(lookup?.number ?? '');
    const form = useForm<any>({ type: lookup?.type ?? 'prepayment', source_line_id: '', amount: '', start_date: '', end_date: '', method: 'daily', balance_account_id: '', pl_account_id: '', notes: '' });
    const errors: any = form.errors;
    const error = (key: string) => errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>;
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
    const categories = types.find(x => x.value === form.data.type)?.categories ?? ['assets', 'expenses'];
    const accountOptions = (category: string) => accounts.filter(a => a.category === category);
    const sourceLabel: Record<string, string> = { accrual: t('Purchase order number'), prepayment: t('Bill number'), deferred_revenue: t('Sales invoice number') };

    const find = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(route('double-entry.period-schedules.index'), { lookup_type: type, lookup_number: number }, { preserveScroll: true, preserveState: true, only: ['lookup'] });
    };
    const pick = (line: SourceLine) => form.setData({ ...form.data, type: lookup!.type, source_line_id: String(line.line_id), amount: String(line.amount) });

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Accrual and Deferral Schedules') }]} pageTitle={t('Accrual and Deferral Schedules')}>
        <Head title={t('Accrual and Deferral Schedules')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: schedules and their journal shapes are waiting for approval by the accounts team. This is a preview: nothing is posted, and existing journals and statements do not change.')}
            </p>

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('Schedules are switched on.') : t('Schedules are switched off.')}</p>
                    <p className="text-sm text-muted-foreground">{t('While they are off, schedules cannot be added or changed and the report is empty.')}</p></div>
                <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.period-schedules.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}
                </Button>
            </CardContent></Card>

            {enabled && <Card>
                <CardHeader><CardTitle>{t('New schedule')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <form onSubmit={find} className="grid gap-3 md:grid-cols-4 md:items-end">
                        <label className="text-sm">{t('Type')}
                            <select className={input} value={type} onChange={e => setType(e.target.value)} aria-label={t('Type')}>
                                {types.map(x => <option key={x.value} value={x.value}>{x.label}</option>)}
                            </select></label>
                        <label className="text-sm md:col-span-2">{sourceLabel[type]}
                            <input className={input} value={number} onChange={e => setNumber(e.target.value)} aria-label={t('Source document number')} /></label>
                        <Button type="submit" variant="outline">{t('Find lines')}</Button>
                    </form>

                    {lookup && (lookup.lines.length === 0
                        ? <p className="text-sm text-red-600 dark:text-red-300">{t('No document {{number}} of this kind was found in this company.', { number: lookup.number })}</p>
                        : <table className="w-full text-sm"><thead><tr className="border-b text-start">
                            <th className="p-2 text-start">{t('Line')}</th><th className="p-2 text-start">{t('Status')}</th><th className="p-2 text-end">{t('Amount')}</th><th className="p-2" /></tr></thead>
                            <tbody>{lookup.lines.map(line => <tr key={line.line_id} className={`border-b ${String(line.line_id) === form.data.source_line_id ? 'bg-muted' : ''}`}>
                                <td className="p-2">{line.number} - {line.label}</td>
                                <td className="p-2">{line.status}{line.cancelled && ` (${t('cancelled')})`}</td>
                                <td className="p-2 text-end">{money(line.amount)}</td>
                                <td className="p-2 text-end"><Button size="sm" variant="outline" type="button" onClick={() => pick(line)}>{t('Use this line')}</Button></td>
                            </tr>)}</tbody></table>)}

                    {form.data.source_line_id && <form className="grid gap-3 md:grid-cols-3" onSubmit={e => { e.preventDefault(); form.post(route('double-entry.period-schedules.store')); }}>
                        <label className="text-sm">{t('Amount')}<input className={input} type="number" step="0.01" value={form.data.amount} onChange={e => form.setData('amount', e.target.value)} aria-label={t('Amount')} />{error('amount')}</label>
                        <label className="text-sm">{t('Start date')}<input className={input} type="date" value={form.data.start_date} onChange={e => form.setData('start_date', e.target.value)} aria-label={t('Start date')} />{error('start_date')}</label>
                        <label className="text-sm">{t('End date')}<input className={input} type="date" value={form.data.end_date} onChange={e => form.setData('end_date', e.target.value)} aria-label={t('End date')} />{error('end_date')}</label>
                        <label className="text-sm">{t('Method')}<select className={input} value={form.data.method} onChange={e => form.setData('method', e.target.value)} aria-label={t('Method')}>
                            {methods.map(m => <option key={m.value} value={m.value}>{m.label}</option>)}</select></label>
                        <label className="text-sm">{t('Balance sheet account')}<select className={input} value={form.data.balance_account_id} onChange={e => form.setData('balance_account_id', e.target.value)} aria-label={t('Balance sheet account')}>
                            <option value="">{t('Not set')}</option>{accountOptions(categories[0]).map(a => <option key={a.id} value={a.id}>{a.code} - {a.name}</option>)}</select>{error('balance_account_id')}</label>
                        <label className="text-sm">{t('Profit or loss account')}<select className={input} value={form.data.pl_account_id} onChange={e => form.setData('pl_account_id', e.target.value)} aria-label={t('Profit or loss account')}>
                            <option value="">{t('Not set')}</option>{accountOptions(categories[1]).map(a => <option key={a.id} value={a.id}>{a.code} - {a.name}</option>)}</select>{error('pl_account_id')}</label>
                        <label className="text-sm md:col-span-2">{t('Notes')}<input className={input} value={form.data.notes} onChange={e => form.setData('notes', e.target.value)} aria-label={t('Notes')} /></label>
                        <div className="flex items-end">{error('source_line_id')}<Button type="submit" disabled={form.processing}>{t('Save schedule')}</Button></div>
                    </form>}
                </CardContent>
            </Card>}

            <Card>
                <CardHeader><CardTitle>{t('Schedules')}</CardTitle></CardHeader>
                <CardContent className="overflow-x-auto">
                    {schedules.length === 0 ? <p className="text-sm text-muted-foreground">{t('No schedules yet.')}</p> :
                        <table className="w-full text-sm"><thead><tr className="border-b">
                            {[t('Schedule'), t('Type'), t('Source document'), t('From'), t('To'), t('Months'), t('Amount'), t('Status'), t('Needs a look')].map(h => <th key={h} className="p-2 text-start">{h}</th>)}
                        </tr></thead>
                            <tbody>{schedules.map(s => <tr key={s.id} className={`border-b ${s.flags.length ? 'bg-amber-50 dark:bg-amber-950/30' : ''}`}>
                                <td className="p-2"><Link className="text-primary underline" href={route('double-entry.period-schedules.show', s.id)}>{s.number}</Link></td>
                                <td className="p-2">{s.type}</td>
                                <td className="p-2">{s.source_url ? <a className="text-primary underline" href={s.source_url}>{s.source}</a> : (s.source ?? t('Source line no longer exists'))}</td>
                                <td className="p-2">{s.start_date}</td><td className="p-2">{s.end_date}</td><td className="p-2">{s.months}</td>
                                <td className="p-2 text-end">{money(s.amount)}</td>
                                <td className="p-2">{s.status === 'cancelled' ? t('Cancelled') : t('Active')}</td>
                                <td className="p-2 text-xs">{s.flags.join(' ')}</td>
                            </tr>)}</tbody></table>}
                </CardContent>
            </Card>
        </div>
    </AuthenticatedLayout>;
}
