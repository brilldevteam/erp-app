import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Row {
    asset_id: number; asset: string; serial_code: string | null; category: string | null; amount: number;
    expense_account: string | null; accumulated_account: string | null; status: string; journal_entry_id: number | null;
}
interface Category { id: number; name: string; expense_account_id: number | null; accumulated_account_id: number | null }
interface Account { id: number; label: string }
interface Sample { count: number; assets: { id: number; name: string }[] }
interface CheckAccount {
    account_id: number; account: string; categories: string[]; assets: number; disposed_before: number;
    register: number | null; ledger: number | null; difference: number | null; last_depreciation_month: string | null;
    other_entries: { count: number; last: string | null };
}
interface Checks {
    start: string | null; before_date: string | null; last_depreciation_month: string | null; blockers: string[];
    missing: { no_schedule: Sample; no_accounts: Sample; no_cost_centre: Sample };
    accounts: CheckAccount[]; months: { month: string; state: string; statuses: Record<string, number> }[];
}

const MONTH_STATE: Record<string, string> = { posted: 'Posted', due: 'Due', closed: 'Month is closed', nothing: 'Nothing to post' };
const MISSING: Record<string, string> = { no_schedule: 'Assets with no depreciation schedule', no_accounts: 'Assets whose category accounts are not set', no_cost_centre: 'Assets with no cost centre' };
const money = (v: number | null) => v === null ? '-' : v.toFixed(2);

function ChecksCard({ checks }: { checks: Checks }) {
    const { t } = useTranslation();
    return <Card>
        <CardHeader><CardTitle>{t('Before you switch on')}</CardTitle></CardHeader>
        <CardContent className="space-y-4 text-sm">
            {checks.blockers.length > 0
                ? <div className="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-red-900"><p className="font-medium">{t('Switching on and posting are blocked until these are resolved:')}</p>
                    <ul className="list-disc ps-5">{checks.blockers.map((b, i) => <li key={i}>{b}</li>)}</ul></div>
                : <p className="rounded-md border border-emerald-300 bg-emerald-50 px-3 py-2 text-emerald-900">{t('No blockers: the register and the ledger agree.')}</p>}
            <ul className="space-y-1">
                {Object.entries(checks.missing).map(([key, sample]) => <li key={key}>{t(MISSING[key])}: <span className="font-medium">{sample.count}</span>
                    {sample.count > 0 && <span className="text-muted-foreground"> ({sample.assets.map(a => a.name).join(', ')}{sample.count > sample.assets.length ? ', …' : ''})</span>}</li>)}
                <li>{t('Last month with depreciation already in the ledger')}: <span className="font-medium">{checks.last_depreciation_month ?? '-'}</span></li>
            </ul>
            <div className="overflow-x-auto"><table className="w-full">
                <thead><tr className="border-b text-muted-foreground">
                    <th className="py-2 text-start">{t('Accumulated depreciation account')}</th><th className="py-2 text-start">{t('Categories')}</th>
                    <th className="py-2 text-end">{t('Assets')}</th><th className="py-2 text-end">{t('Disposed before')}</th>
                    <th className="py-2 text-end">{t('Register on {{date}}', { date: checks.before_date ?? '-' })}</th><th className="py-2 text-end">{t('Ledger')}</th>
                    <th className="py-2 text-end">{t('Difference')}</th><th className="py-2 text-start">{t('Last depreciation month')}</th><th className="py-2 text-end">{t('Other entries')}</th></tr></thead>
                <tbody>{checks.accounts.map(a => <tr key={a.account_id} className="border-b">
                    <td className="py-2">{a.account}</td><td className="py-2">{a.categories.join(', ')}</td>
                    <td className="py-2 text-end">{a.assets}</td><td className="py-2 text-end">{a.disposed_before}</td>
                    <td className="py-2 text-end">{money(a.register)}</td><td className="py-2 text-end">{money(a.ledger)}</td>
                    <td className={`py-2 text-end ${a.difference !== null && Math.abs(a.difference) >= 0.005 ? 'font-medium text-red-700' : ''}`}>{money(a.difference)}</td>
                    <td className="py-2">{a.last_depreciation_month ?? '-'}</td>
                    <td className="py-2 text-end">{a.other_entries.count}{a.other_entries.last ? <span className="text-xs text-muted-foreground"> ({a.other_entries.last})</span> : null}</td>
                </tr>)}</tbody>
            </table></div>
            {checks.months.length > 0 && <div className="flex flex-wrap gap-2">{checks.months.map(m => <span key={m.month} className={`rounded border px-2 py-1 text-xs ${m.state === 'due' ? 'border-emerald-400' : m.state === 'closed' ? 'border-amber-400' : ''}`}>
                {m.month}: {t(MONTH_STATE[m.state] ?? m.state)}</span>)}</div>}
            <a className="text-sm underline" href={route('assets.depreciation-posting.checks.export')}>{t('Download the checks (Excel)')}</a>
        </CardContent>
    </Card>;
}

function ReverseCard({ month, posted }: { month: string; posted: number }) {
    const { t } = useTranslation();
    const [reason, setReason] = useState('');
    const [date, setDate] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    return <div className="space-y-2 rounded-md border p-3">
        <p className="text-sm font-medium">{t('Reverse {{month}}', { month })} ({posted})</p>
        <p className="text-xs text-muted-foreground">{t('An open month is reversed in the month itself. A closed month stays as it is: the correcting journal goes on the date you choose. Switching off does not undo posted journals.')}</p>
        <div className="flex flex-wrap items-end gap-2">
            <label className="space-y-1 text-sm"><span className="text-muted-foreground">{t('Reason')}</span>
                <input className="block h-9 w-72 rounded-md border bg-background px-2 text-sm" value={reason} onChange={e => setReason(e.target.value)} /></label>
            <label className="space-y-1 text-sm"><span className="text-muted-foreground">{t('Correcting journal date (closed month only)')}</span>
                <input type="date" className="block h-9 rounded-md border bg-background px-2 text-sm" value={date} onChange={e => setDate(e.target.value)} /></label>
            <Button size="sm" variant="outline" onClick={() => router.post(route('assets.depreciation-posting.reverse'), { month, reason, date: date || null },
                { preserveScroll: true, onError: e => setErrors(e), onSuccess: () => { setErrors({}); setReason(''); } })}>{t('Reverse month')}</Button>
        </div>
        {Object.values(errors).map((e, i) => <span key={i} className="block text-xs text-red-600">{e}</span>)}
    </div>;
}

const STATUS: Record<string, string> = {
    ready: 'Ready to post',
    posted: 'Posted',
    no_schedule: 'No depreciation schedule',
    disposed: 'Disposed before this month',
    nothing_due: 'Nothing due this month',
    missing_accounts: 'Category accounts not set',
    before_start: 'Before the first month to post',
    future: 'Month not ended yet',
    closed_month: 'Month is closed',
};

function CategoryAccounts({ category, accounts }: { category: Category; accounts: Account[] }) {
    const { t } = useTranslation();
    const [expense, setExpense] = useState(category.expense_account_id ? String(category.expense_account_id) : '');
    const [accumulated, setAccumulated] = useState(category.accumulated_account_id ? String(category.accumulated_account_id) : '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const select = (value: string, set: (v: string) => void, label: string) => <select className="h-9 w-64 rounded-md border bg-background px-2 text-sm"
        value={value} onChange={e => set(e.target.value)} aria-label={t(label) + ' ' + category.name}>
        <option value="">{t('Not set')}</option>
        {accounts.map(a => <option key={a.id} value={a.id}>{a.label}</option>)}
    </select>;

    return <tr className="border-b align-top">
        <td className="py-2">{category.name}</td>
        <td className="py-2">{select(expense, setExpense, 'Depreciation expense account')}{errors.expense_account_id && <span className="block text-xs text-red-600">{errors.expense_account_id}</span>}</td>
        <td className="py-2">{select(accumulated, setAccumulated, 'Accumulated depreciation account')}{errors.accumulated_account_id && <span className="block text-xs text-red-600">{errors.accumulated_account_id}</span>}</td>
        <td className="py-2"><Button size="sm" variant="outline" onClick={() => router.put(route('assets.depreciation-posting.accounts', category.id),
            { expense_account_id: expense || null, accumulated_account_id: accumulated || null },
            { preserveScroll: true, onError: e => setErrors(e), onSuccess: () => setErrors({}) })}>{t('Save')}</Button></td>
    </tr>;
}

/** Finance phase 2 stage C5 (Shakir #38, PROVISIONAL): monthly depreciation journals. */
export default function Index({ month, rows, total, enabled, locked, canReverse, checks, startMonth, categories, accounts, baseCurrency }: {
    month: string; rows: Row[]; total: number; enabled: boolean; locked: boolean; canReverse: boolean; checks: Checks; startMonth: string | null; categories: Category[]; accounts: Account[]; baseCurrency: string;
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const [start, setStart] = useState(startMonth ?? '');
    const [startError, setStartError] = useState('');
    const ready = rows.filter(r => r.status === 'ready').length;
    const posted = rows.filter(r => r.status === 'posted').length;

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Assets') }, { label: t('Depreciation Posting') }]} pageTitle={t('Depreciation Posting')}>
        <Head title={t('Depreciation Posting')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: posts one journal per asset and month, debit the category\'s depreciation expense account and credit its accumulated depreciation account, for the amount in the Fixed Asset Register. Months before the first month to post are never posted, because their depreciation is already in the books.')}
            </p>

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('Depreciation posting is switched on.') : t('Depreciation posting is switched off.')}</p>
                    {locked && <p className="text-sm text-muted-foreground">{t('Provisional finance features are locked on this server until the accounts team has approved them.')}</p>}
                    {!enabled && !locked && <p className="text-sm text-muted-foreground">{t('While it is off, the table below is a preview only.')}</p>}</div>
                <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('assets.depreciation-posting.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}</Button>
            </CardContent></Card>

            <Card>
                <CardHeader><CardTitle>{t('Settings')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <div className="flex flex-wrap items-end gap-2">
                        <label className="space-y-1 text-sm"><span className="text-muted-foreground">{t('First month to post')}</span>
                            <input type="month" className="block h-9 rounded-md border bg-background px-2 text-sm" value={start} onChange={e => setStart(e.target.value)} /></label>
                        <Button size="sm" variant="outline" onClick={() => router.put(route('assets.depreciation-posting.start'), { start_month: start },
                            { preserveScroll: true, onError: e => setStartError(e.start_month || ''), onSuccess: () => setStartError('') })}>{t('Save')}</Button>
                        {!startMonth && <span className="text-sm text-amber-700">{t('Not set: nothing can be posted until it is.')}</span>}
                        {startError && <span className="block w-full text-xs text-red-600">{startError}</span>}
                    </div>
                    <table className="w-full text-sm">
                        <thead><tr className="border-b text-muted-foreground"><th className="py-2 text-start">{t('Category')}</th>
                            <th className="py-2 text-start">{t('Depreciation expense account')}</th><th className="py-2 text-start">{t('Accumulated depreciation account')}</th><th /></tr></thead>
                        <tbody>{categories.map(c => <CategoryAccounts key={c.id} category={c} accounts={accounts} />)}</tbody>
                    </table>
                </CardContent>
            </Card>

            <ChecksCard checks={checks} />

            <Card>
                <CardHeader><CardTitle>{t('Depreciation for {{month}}', { month })}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <div className="flex flex-wrap items-center gap-2">
                        <input type="month" className="h-9 rounded-md border bg-background px-2 text-sm" value={month} aria-label={t('Month')}
                            onChange={e => e.target.value && router.get(route('assets.depreciation-posting.index'), { month: e.target.value }, { preserveScroll: true })} />
                        <span className="text-sm">{t('Ready to post')}: {ready} · {total.toFixed(2)} {baseCurrency}</span>
                        <Button disabled={!enabled || ready === 0} onClick={() => router.post(route('assets.depreciation-posting.post'), { month }, { preserveScroll: true })}>{t('Post depreciation')}</Button>
                    </div>
                    {canReverse && enabled && posted > 0 && <ReverseCard month={month} posted={posted} />}
                    <table className="w-full text-sm">
                        <thead><tr className="border-b text-muted-foreground"><th className="py-2 text-start">{t('Asset')}</th><th className="py-2 text-start">{t('Category')}</th>
                            <th className="py-2 text-end">{t('Amount')}</th><th className="py-2 text-start">{t('Debit')}</th><th className="py-2 text-start">{t('Credit')}</th><th className="py-2 text-start">{t('Status')}</th></tr></thead>
                        <tbody>{rows.map(r => <tr key={r.asset_id} className="border-b">
                            <td className="py-2">{r.asset}{r.serial_code ? <span className="text-xs text-muted-foreground"> {r.serial_code}</span> : null}</td>
                            <td className="py-2">{r.category}</td>
                            <td className="py-2 text-end">{r.amount.toFixed(2)}</td>
                            <td className="py-2">{r.expense_account ?? '-'}</td>
                            <td className="py-2">{r.accumulated_account ?? '-'}</td>
                            <td className={`py-2 ${r.status === 'ready' ? 'text-emerald-700' : r.status === 'posted' ? '' : 'text-muted-foreground'}`}>
                                {r.journal_entry_id ? <a className="underline" href={route('account.journal-entries.show', r.journal_entry_id)}>{t(STATUS[r.status] ?? r.status)}</a> : t(STATUS[r.status] ?? r.status)}</td>
                        </tr>)}</tbody>
                    </table>
                </CardContent>
            </Card>
        </div>
    </AuthenticatedLayout>;
}
