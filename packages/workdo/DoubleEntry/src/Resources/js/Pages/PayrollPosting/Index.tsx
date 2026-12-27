import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Option { id: number; name: string }
interface Account { id: number; label: string; category: string | null }
interface Line { name: string; base: number | null; target: number | null; previous: number | null; amount: number }
interface Preview { lines: Line[]; blocked: { name: string; reason: string }[]; total: number }
interface Run { id: number; month: string; amount: number; employees: number; blocked: number; reversed: boolean; reason: string | null }
interface Employee {
    id: number; user_id: number; name: string | null; visa_id: string | null; wps_bank_code: string | null; has_qid: boolean; has_account: boolean;
    opening: number | null; opening_as_of: string | null;
}
interface Props {
    month: string;
    switches: Record<string, { on: boolean; locked: boolean }>;
    blockers: Record<string, string[]>;
    posting: { start: string | null; expense: number | null; payable: number | null; loans: number | null; deductions: Record<string, number>; centres: Record<string, number> };
    accrualAccounts: Record<string, number | null>;
    pension: { base: string | null; cap: number | 'none' | null; housing: number | null };
    wps: { employer_eid: string; payer_eid: string; payer_bank: string; payer_iban_set: boolean; version: string; reasons: Record<string, string>; loan_reason: string; leave_reason: string };
    accounts: Account[]; deductionTypes: Option[]; allowanceTypes: Option[]; departments: Option[]; costCentres: { id: number; code: string; name: string }[];
    employees: Employee[]; previews: Record<string, Preview>; runs: Record<string, Run[]>;
    payrolls: { id: number; title: string; pay_date: string; payroll_frequency: string }[];
    exports: { id: number; payroll_id: number; file_name: string; records: number; total: number; created_at: string; user: string | null }[];
    banks: Record<string, string>; reasonCodes: Record<string, string>;
    can: { post: boolean; reverse: boolean; export: boolean };
}

const SWITCH_LABELS: Record<string, string> = {
    payroll_gross_posting: 'Full payroll journal (gross pay, deductions, net pay, then payment)',
    gratuity_accrual_posting: 'Monthly gratuity accrual',
    pension_accrual_posting: 'Monthly employer pension accrual',
    wps_file_export: 'WPS salary information file (SIF)',
};
const money = (v: number | null | undefined) => v === null || v === undefined ? '-' : Number(v).toFixed(2);
const box = 'h-9 rounded-md border bg-background px-2 text-sm';

function AccountSelect({ value, onChange, accounts, category, label }: { value: string; onChange: (v: string) => void; accounts: Account[]; category: string; label: string }) {
    const { t } = useTranslation();
    return <label className="space-y-1 text-sm"><span className="block text-muted-foreground">{t(label)}</span>
        <select className={`${box} w-72`} value={value} onChange={e => onChange(e.target.value)} aria-label={t(label)}>
            <option value="">{t('Not set')}</option>
            {accounts.filter(a => a.category === category).map(a => <option key={a.id} value={a.id}>{a.label}</option>)}
        </select></label>;
}

function Blockers({ list }: { list: string[] }) {
    const { t } = useTranslation();
    if (!list.length) return <p className="text-sm text-emerald-700">{t('Ready: nothing blocks switching on.')}</p>;
    return <ul className="list-disc ps-5 text-sm text-red-800">{list.map((b, i) => <li key={i}>{b}</li>)}</ul>;
}

function Switches({ switches, blockers }: Pick<Props, 'switches' | 'blockers'>) {
    const { t } = useTranslation();
    return <Card><CardHeader><CardTitle>{t('Switches')}</CardTitle></CardHeader><CardContent className="space-y-4">
        {Object.entries(switches).map(([key, s]) => <div key={key} className="flex flex-wrap items-start justify-between gap-3 border-b pb-3">
            <div className="space-y-1"><p className="font-medium">{t(SWITCH_LABELS[key])}: {s.on ? t('On') : t('Off')}</p>
                {s.locked && <p className="text-sm text-muted-foreground">{t('Provisional finance features are locked on this server until the accounts team has approved them.')}</p>}
                {!s.on && !s.locked && <Blockers list={blockers[key] ?? []} />}</div>
            <Button variant={s.on ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.payroll-posting.switch'), { key, enabled: !s.on }, { preserveScroll: true })}>
                {s.on ? t('Switch off') : t('Switch on')}</Button>
        </div>)}
    </CardContent></Card>;
}

function PostingSettings({ posting, accounts, deductionTypes, departments, costCentres }: Pick<Props, 'posting' | 'accounts' | 'deductionTypes' | 'departments' | 'costCentres'>) {
    const { t } = useTranslation();
    const str = (v: number | null | undefined) => v ? String(v) : '';
    const [start, setStart] = useState(posting.start ?? '');
    const [expense, setExpense] = useState(str(posting.expense));
    const [payable, setPayable] = useState(str(posting.payable));
    const [loans, setLoans] = useState(str(posting.loans));
    const [deductions, setDeductions] = useState<Record<string, string>>(Object.fromEntries(deductionTypes.map(d => [d.id, str(posting.deductions[d.id])])));
    const [centres, setCentres] = useState<Record<string, string>>(Object.fromEntries(departments.map(d => [d.id, str(posting.centres[d.id])])));
    const [errors, setErrors] = useState<Record<string, string>>({});
    return <Card><CardHeader><CardTitle>{t('Full payroll journal settings')}</CardTitle></CardHeader><CardContent className="space-y-4">
        <p className="text-sm text-muted-foreground">{t('Applies only to payslips paid from the first month below. Payslips already paid are never posted again.')}</p>
        <div className="flex flex-wrap gap-4">
            <label className="space-y-1 text-sm"><span className="block text-muted-foreground">{t('First month to post this way')}</span>
                <input type="month" className={box} value={start} onChange={e => setStart(e.target.value)} /></label>
            <AccountSelect value={expense} onChange={setExpense} accounts={accounts} category="expenses" label="Salary expense account" />
            <AccountSelect value={payable} onChange={setPayable} accounts={accounts} category="liabilities" label="Salaries payable account" />
            <AccountSelect value={loans} onChange={setLoans} accounts={accounts} category="assets" label="Employee loans account" />
        </div>
        <div className="grid gap-4 md:grid-cols-2">
            <table className="w-full text-sm"><thead><tr className="border-b text-muted-foreground"><th className="py-2 text-start">{t('Deduction type')}</th><th className="py-2 text-start">{t('Liability account')}</th></tr></thead>
                <tbody>{deductionTypes.map(d => <tr key={d.id} className="border-b"><td className="py-2">{d.name}</td><td className="py-2">
                    <select className={`${box} w-64`} value={deductions[d.id] ?? ''} aria-label={t('Liability account') + ' ' + d.name} onChange={e => setDeductions({ ...deductions, [d.id]: e.target.value })}>
                        <option value="">{t('Not set')}</option>{accounts.filter(a => a.category === 'liabilities').map(a => <option key={a.id} value={a.id}>{a.label}</option>)}</select></td></tr>)}</tbody></table>
            <table className="w-full text-sm"><thead><tr className="border-b text-muted-foreground"><th className="py-2 text-start">{t('Department')}</th><th className="py-2 text-start">{t('Cost centre')}</th></tr></thead>
                <tbody>{departments.map(d => <tr key={d.id} className="border-b"><td className="py-2">{d.name}</td><td className="py-2">
                    <select className={`${box} w-64`} value={centres[d.id] ?? ''} aria-label={t('Cost centre') + ' ' + d.name} onChange={e => setCentres({ ...centres, [d.id]: e.target.value })}>
                        <option value="">{t('No cost centre')}</option>{costCentres.map(c => <option key={c.id} value={c.id}>{c.code} {c.name}</option>)}</select></td></tr>)}</tbody></table>
        </div>
        {Object.values(errors).length > 0 && <p className="text-sm text-red-600">{Object.values(errors)[0]}</p>}
        <Button variant="outline" onClick={() => router.put(route('double-entry.payroll-posting.settings'), {
            start: start || null, expense: expense || null, payable: payable || null, loans: loans || null, deductions, centres,
        }, { preserveScroll: true, onError: e => setErrors(e), onSuccess: () => setErrors({}) })}>{t('Save')}</Button>
    </CardContent></Card>;
}

function AccrualSettings({ accrualAccounts, pension, accounts, allowanceTypes }: Pick<Props, 'accrualAccounts' | 'pension' | 'accounts' | 'allowanceTypes'>) {
    const { t } = useTranslation();
    const [a, setA] = useState<Record<string, string>>(Object.fromEntries(Object.entries(accrualAccounts).map(([k, v]) => [k, v ? String(v) : ''])));
    const [base, setBase] = useState(pension.base ?? '');
    const [noCap, setNoCap] = useState(pension.cap === 'none');
    const [cap, setCap] = useState(typeof pension.cap === 'number' ? String(pension.cap) : '');
    const [housing, setHousing] = useState(pension.housing ? String(pension.housing) : '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const set = (k: string) => (v: string) => setA({ ...a, [k]: v });
    return <Card><CardHeader><CardTitle>{t('Gratuity and pension accrual settings')}</CardTitle></CardHeader><CardContent className="space-y-4">
        <p className="text-sm text-muted-foreground">{t('The gratuity formula is set on the Gratuity page and the pension nationalities and rates on the Pension page. Nothing here is a Qatar legal default: enter the values your accounts team has approved.')}</p>
        <div className="flex flex-wrap gap-4">
            <AccountSelect value={a.gratuity_expense} onChange={set('gratuity_expense')} accounts={accounts} category="expenses" label="Gratuity expense account" />
            <AccountSelect value={a.gratuity_provision} onChange={set('gratuity_provision')} accounts={accounts} category="liabilities" label="Gratuity provision account" />
            <AccountSelect value={a.pension_expense} onChange={set('pension_expense')} accounts={accounts} category="expenses" label="Pension expense account" />
            <AccountSelect value={a.pension_payable} onChange={set('pension_payable')} accounts={accounts} category="liabilities" label="Pension payable account" />
        </div>
        <div className="flex flex-wrap items-end gap-4">
            <label className="space-y-1 text-sm"><span className="block text-muted-foreground">{t('Pension salary base')}</span>
                <select className={`${box} w-56`} value={base} onChange={e => setBase(e.target.value)}>
                    <option value="">{t('Not set')}</option><option value="basic">{t('Basic salary')}</option>
                    <option value="basic_housing">{t('Basic salary + housing allowance')}</option><option value="gross">{t('Gross pay')}</option></select></label>
            {base === 'basic_housing' && <label className="space-y-1 text-sm"><span className="block text-muted-foreground">{t('Housing allowance type')}</span>
                <select className={`${box} w-56`} value={housing} onChange={e => setHousing(e.target.value)}>
                    <option value="">{t('Not set')}</option>{allowanceTypes.map(x => <option key={x.id} value={x.id}>{x.name}</option>)}</select></label>}
            <label className="space-y-1 text-sm"><span className="block text-muted-foreground">{t('Monthly salary cap')}</span>
                <input type="number" step="0.01" min="0" className={`${box} w-40`} value={cap} disabled={noCap} onChange={e => setCap(e.target.value)} /></label>
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={noCap} onChange={e => setNoCap(e.target.checked)} />{t('No cap applies')}</label>
        </div>
        {Object.values(errors).length > 0 && <p className="text-sm text-red-600">{Object.values(errors)[0]}</p>}
        <Button variant="outline" onClick={() => router.put(route('double-entry.payroll-posting.accrual-settings'), {
            ...Object.fromEntries(Object.entries(a).map(([k, v]) => [k, v || null])), base: base || null, no_cap: noCap, cap: noCap ? null : (cap || null), housing: housing || null,
        }, { preserveScroll: true, onError: e => setErrors(e), onSuccess: () => setErrors({}) })}>{t('Save')}</Button>
    </CardContent></Card>;
}

function OpeningRow({ e }: { e: Employee }) {
    const { t } = useTranslation();
    const [amount, setAmount] = useState(e.opening === null ? '' : String(e.opening));
    const [asOf, setAsOf] = useState(e.opening_as_of ?? '');
    return <tr className="border-b">
        <td className="py-2">{e.name}</td>
        <td className="py-2"><input type="number" step="0.01" min="0" className={`${box} w-36`} value={amount} aria-label={t('Opening provision') + ' ' + e.name} onChange={x => setAmount(x.target.value)} /></td>
        <td className="py-2"><input type="date" className={box} value={asOf} aria-label={t('As of') + ' ' + e.name} onChange={x => setAsOf(x.target.value)} /></td>
        <td className="py-2">{e.opening === null ? <span className="text-amber-700">{t('Unknown')}</span> : money(e.opening)}</td>
        <td className="py-2"><Button size="sm" variant="outline" onClick={() => router.put(route('double-entry.payroll-posting.opening'),
            { employee_id: e.user_id, amount, as_of: asOf }, { preserveScroll: true })}>{t('Save')}</Button></td>
    </tr>;
}

function AccrualCard({ kind, month, preview, runs, enabled, can }: { kind: 'gratuity' | 'pension'; month: string; preview: Preview; runs: Run[]; enabled: boolean; can: Props['can'] }) {
    const { t } = useTranslation();
    const [confirm, setConfirm] = useState(false);
    const [reason, setReason] = useState('');
    const [date, setDate] = useState('');
    const posted = runs.find(r => r.month === month && !r.reversed);
    return <Card><CardHeader><CardTitle>{kind === 'gratuity' ? t('Gratuity accrual for {{month}}', { month }) : t('Employer pension for {{month}}', { month })}</CardTitle></CardHeader>
        <CardContent className="space-y-3 text-sm">
            <div className="flex flex-wrap items-center gap-3">
                <span>{t('Ready')}: {preview.lines.length} · {money(preview.total)}</span>
                {preview.blocked.length > 0 && <label className="flex items-center gap-2"><input type="checkbox" checked={confirm} onChange={e => setConfirm(e.target.checked)} />
                    {t('Post the others; {{n}} employees stay blocked', { n: preview.blocked.length })}</label>}
                {can.post && <Button disabled={!enabled || !!posted || preview.lines.length === 0} onClick={() => router.post(route('double-entry.payroll-posting.post', kind),
                    { month, confirm_blocked: confirm }, { preserveScroll: true })}>{t('Post')}</Button>}
                {posted && <span className="text-emerald-700">{t('Posted')}</span>}
            </div>
            {posted && can.reverse && enabled && <div className="flex flex-wrap items-end gap-2 rounded-md border p-3">
                <label className="space-y-1"><span className="block text-muted-foreground">{t('Reason')}</span><input className={`${box} w-72`} value={reason} onChange={e => setReason(e.target.value)} /></label>
                <label className="space-y-1"><span className="block text-muted-foreground">{t('Date (only for a closed month)')}</span><input type="date" className={box} value={date} onChange={e => setDate(e.target.value)} /></label>
                <Button variant="outline" disabled={!reason.trim()} onClick={() => router.post(route('double-entry.payroll-posting.reverse', kind), { month, reason, date: date || null }, { preserveScroll: true })}>{t('Reverse this month')}</Button>
            </div>}
            {preview.blocked.length > 0 && <div className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-amber-900"><p className="font-medium">{t('Blocked')}</p>
                <ul className="list-disc ps-5">{preview.blocked.map((b, i) => <li key={i}>{b.name}: {b.reason}</li>)}</ul></div>}
            <table className="w-full"><thead><tr className="border-b text-muted-foreground"><th className="py-2 text-start">{t('Employee')}</th><th className="py-2 text-end">{t('Base')}</th>
                {kind === 'gratuity' && <><th className="py-2 text-end">{t('Provision due')}</th><th className="py-2 text-end">{t('Already held')}</th></>}<th className="py-2 text-end">{t('Amount')}</th></tr></thead>
                <tbody>{preview.lines.map((l, i) => <tr key={i} className="border-b"><td className="py-2">{l.name}</td><td className="py-2 text-end">{money(l.base)}</td>
                    {kind === 'gratuity' && <><td className="py-2 text-end">{money(l.target)}</td><td className="py-2 text-end">{money(l.previous)}</td></>}<td className="py-2 text-end">{money(l.amount)}</td></tr>)}</tbody></table>
            {runs.length > 0 && <div><p className="font-medium">{t('Runs')}</p><ul className="space-y-1">{runs.map(r => <li key={r.id} className={r.reversed ? 'text-muted-foreground line-through' : ''}>
                {r.month}: {r.employees} · {money(r.amount)}{r.blocked ? ' · ' + t('{{n}} blocked', { n: r.blocked }) : ''}{r.reversed && r.reason ? ' (' + r.reason + ')' : ''}</li>)}</ul></div>}
        </CardContent></Card>;
}

function WpsSettings({ wps, banks, reasonCodes, deductionTypes }: Pick<Props, 'wps' | 'banks' | 'reasonCodes' | 'deductionTypes'>) {
    const { t } = useTranslation();
    const [v, setV] = useState({ employer_eid: wps.employer_eid, payer_eid: wps.payer_eid, payer_bank: wps.payer_bank, payer_iban: '', version: wps.version, loan_reason: wps.loan_reason, leave_reason: wps.leave_reason });
    const [reasons, setReasons] = useState<Record<string, string>>(Object.fromEntries(deductionTypes.map(d => [d.id, wps.reasons[d.id] ?? ''])));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const field = (k: keyof typeof v, label: string, extra: object = {}) => <label className="space-y-1 text-sm"><span className="block text-muted-foreground">{t(label)}</span>
        <input className={`${box} w-56`} value={v[k]} onChange={e => setV({ ...v, [k]: e.target.value })} {...extra} /></label>;
    const reasonSelect = (value: string, on: (x: string) => void, label: string) => <select className={`${box} w-64`} value={value} aria-label={label} onChange={e => on(e.target.value)}>
        <option value="">{t('Not set')}</option>{Object.entries(reasonCodes).map(([c, m]) => <option key={c} value={c}>{c} {t(m)}</option>)}</select>;
    return <Card><CardHeader><CardTitle>{t('WPS file settings')}</CardTitle></CardHeader><CardContent className="space-y-4 text-sm">
        <p className="text-muted-foreground">{t('The file follows the published Qatar WPS SIF layout. Check the accepted SIF version and a sample file with your bank before the first real upload.')}</p>
        <div className="flex flex-wrap gap-4">
            {field('employer_eid', 'Employer establishment ID')}{field('payer_eid', 'Payer establishment ID')}
            <label className="space-y-1"><span className="block text-muted-foreground">{t('Payer bank')}</span>
                <select className={`${box} w-56`} value={v.payer_bank} onChange={e => setV({ ...v, payer_bank: e.target.value })}>
                    <option value="">{t('Not set')}</option>{Object.entries(banks).map(([c, n]) => <option key={c} value={c}>{c} {n}</option>)}</select></label>
            {field('payer_iban', wps.payer_iban_set ? 'Payer IBAN (saved; leave empty to keep)' : 'Payer IBAN', { autoComplete: 'off' })}
            {field('version', 'SIF version')}
        </div>
        <div className="flex flex-wrap gap-4">
            <label className="space-y-1"><span className="block text-muted-foreground">{t('Reason code for loan repayments')}</span>{reasonSelect(v.loan_reason, x => setV({ ...v, loan_reason: x }), t('Reason code for loan repayments'))}</label>
            <label className="space-y-1"><span className="block text-muted-foreground">{t('Reason code for absence and unpaid leave')}</span>{reasonSelect(v.leave_reason, x => setV({ ...v, leave_reason: x }), t('Reason code for absence and unpaid leave'))}</label>
        </div>
        <table className="w-full"><thead><tr className="border-b text-muted-foreground"><th className="py-2 text-start">{t('Deduction type')}</th><th className="py-2 text-start">{t('WPS reason code')}</th></tr></thead>
            <tbody>{deductionTypes.map(d => <tr key={d.id} className="border-b"><td className="py-2">{d.name}</td><td className="py-2">{reasonSelect(reasons[d.id] ?? '', x => setReasons({ ...reasons, [d.id]: x }), t('WPS reason code') + ' ' + d.name)}</td></tr>)}</tbody></table>
        {Object.values(errors).length > 0 && <p className="text-red-600">{Object.values(errors)[0]}</p>}
        <Button variant="outline" onClick={() => router.put(route('double-entry.payroll-posting.wps-settings'), { ...v, payer_iban: v.payer_iban || null, reasons },
            { preserveScroll: true, onError: e => setErrors(e), onSuccess: () => { setErrors({}); setV(x => ({ ...x, payer_iban: '' })); } })}>{t('Save')}</Button>
    </CardContent></Card>;
}

function EmployeeWpsRow({ e, banks }: { e: Employee; banks: Record<string, string> }) {
    const { t } = useTranslation();
    const [visa, setVisa] = useState(e.visa_id ?? '');
    const [bank, setBank] = useState(e.wps_bank_code ?? '');
    return <tr className="border-b">
        <td className="py-2">{e.name}</td>
        <td className="py-2">{e.has_qid ? t('On file') : <span className="text-amber-700">{t('Missing')}</span>}</td>
        <td className="py-2"><input className={`${box} w-36`} value={visa} maxLength={12} aria-label={t('Visa ID') + ' ' + e.name} onChange={x => setVisa(x.target.value)} /></td>
        <td className="py-2"><select className={`${box} w-48`} value={bank} aria-label={t('WPS bank') + ' ' + e.name} onChange={x => setBank(x.target.value)}>
            <option value="">{t('Not set')}</option>{Object.entries(banks).map(([c, n]) => <option key={c} value={c}>{c} {n}</option>)}</select></td>
        <td className="py-2">{e.has_account ? t('On file') : <span className="text-amber-700">{t('Missing')}</span>}</td>
        <td className="py-2"><Button size="sm" variant="outline" onClick={() => router.put(route('double-entry.payroll-posting.employee-wps', e.id),
            { visa_id: visa || null, wps_bank_code: bank || null }, { preserveScroll: true })}>{t('Save')}</Button></td>
    </tr>;
}

/** G3 (Shakir #52, PROVISIONAL): payroll journal, gratuity and pension accruals, WPS file. */
export default function Index(props: Props) {
    const { t } = useTranslation();
    useFlashMessages();
    const { month, switches, employees, payrolls, exports, banks, can } = props;

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Accounting') }, { label: t('Payroll Posting') }]} pageTitle={t('Payroll Posting')}>
        <Head title={t('Payroll Posting')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: every rate, cap, account and file setting here is entered by your company and must be approved by your accounts team. Nothing is assumed as Qatar law. Each part stays switched off until it is approved.')}
            </p>
            <Switches switches={switches} blockers={props.blockers} />
            <PostingSettings posting={props.posting} accounts={props.accounts} deductionTypes={props.deductionTypes} departments={props.departments} costCentres={props.costCentres} />
            <AccrualSettings accrualAccounts={props.accrualAccounts} pension={props.pension} accounts={props.accounts} allowanceTypes={props.allowanceTypes} />

            <Card><CardHeader><CardTitle>{t('Opening gratuity provision per employee')}</CardTitle></CardHeader><CardContent className="space-y-2">
                <p className="text-sm text-muted-foreground">{t('The provision each employee already holds in the books before the first accrual run. Enter 0 when none is held. An employee without it is blocked from the run.')}</p>
                <table className="w-full text-sm"><thead><tr className="border-b text-muted-foreground"><th className="py-2 text-start">{t('Employee')}</th><th className="py-2 text-start">{t('Opening provision')}</th>
                    <th className="py-2 text-start">{t('As of')}</th><th className="py-2 text-start">{t('Saved')}</th><th /></tr></thead>
                    <tbody>{employees.map(e => <OpeningRow key={e.id} e={e} />)}</tbody></table>
            </CardContent></Card>

            <div className="flex items-center gap-2">
                <input type="month" className={box} value={month} aria-label={t('Month')}
                    onChange={e => e.target.value && router.get(route('double-entry.payroll-posting.index'), { month: e.target.value }, { preserveScroll: true })} />
            </div>
            <AccrualCard kind="gratuity" month={month} preview={props.previews.gratuity} runs={props.runs.gratuity} enabled={switches.gratuity_accrual_posting.on} can={can} />
            <AccrualCard kind="pension" month={month} preview={props.previews.pension} runs={props.runs.pension} enabled={switches.pension_accrual_posting.on} can={can} />

            <WpsSettings wps={props.wps} banks={banks} reasonCodes={props.reasonCodes} deductionTypes={props.deductionTypes} />
            <Card><CardHeader><CardTitle>{t('Employee WPS details')}</CardTitle></CardHeader><CardContent className="space-y-2">
                <p className="text-sm text-muted-foreground">{t('QID and bank account come from the employee record and are not shown here. Enter the visa ID only for an employee without a QID.')}</p>
                <table className="w-full text-sm"><thead><tr className="border-b text-muted-foreground"><th className="py-2 text-start">{t('Employee')}</th><th className="py-2 text-start">{t('QID')}</th>
                    <th className="py-2 text-start">{t('Visa ID')}</th><th className="py-2 text-start">{t('WPS bank')}</th><th className="py-2 text-start">{t('Bank account')}</th><th /></tr></thead>
                    <tbody>{employees.map(e => <EmployeeWpsRow key={e.id} e={e} banks={banks} />)}</tbody></table>
            </CardContent></Card>
            <Card><CardHeader><CardTitle>{t('WPS file')}</CardTitle></CardHeader><CardContent className="space-y-3 text-sm">
                {!switches.wps_file_export.on && <p className="text-muted-foreground">{t('The WPS file export is switched off.')}</p>}
                <ul className="space-y-1">{payrolls.map(p => <li key={p.id} className="flex flex-wrap items-center gap-3">
                    <span>{p.title} · {p.pay_date}</span>
                    {can.export && switches.wps_file_export.on && <a className="underline" href={route('double-entry.payroll-posting.wps-export', p.id)}>{t('Download SIF')}</a>}
                </li>)}</ul>
                {exports.length > 0 && <div><p className="font-medium">{t('Exports')}</p><ul className="space-y-1">{exports.map(x => <li key={x.id}>
                    {x.created_at} · {x.file_name} · {x.records} · {money(x.total)} · {x.user ?? ''}</li>)}</ul></div>}
            </CardContent></Card>
        </div>
    </AuthenticatedLayout>;
}
