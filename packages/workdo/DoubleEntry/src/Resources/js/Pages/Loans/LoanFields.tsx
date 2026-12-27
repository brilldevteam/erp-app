import { useTranslation } from 'react-i18next';

interface Account { id: number; code: string; name: string; category: string }
interface Option { value: string; label: string }
export interface LoanOptions { accounts: Account[]; frequencies: Option[]; methods: Option[] }

/** Shakir Step 5 stage S9 (PROVISIONAL): the fields of a loan, shared by the new-loan and edit forms. */
export default function LoanFields({ form, options }: { form: any; options: LoanOptions }) {
    const { t } = useTranslation();
    const errors: any = form.errors;
    const error = (key: string) => errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>;
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
    const text = (key: string, label: string, type = 'text', extra: any = {}) => <label className="text-sm">{label}
        <input className={input} type={type} value={form.data[key] ?? ''} onChange={e => form.setData(key, e.target.value)} aria-label={label} {...extra} />{error(key)}</label>;
    const account = (key: string, label: string, category: string) => <label className="text-sm">{label}
        <select className={input} value={form.data[key] ?? ''} onChange={e => form.setData(key, e.target.value)} aria-label={label}>
            <option value="">{t('Not set')}</option>
            {options.accounts.filter(a => a.category === category).map(a => <option key={a.id} value={a.id}>{a.code} - {a.name}</option>)}
        </select>{error(key)}</label>;
    const select = (key: string, label: string, list: Option[]) => <label className="text-sm">{label}
        <select className={input} value={form.data[key]} onChange={e => form.setData(key, e.target.value)} aria-label={label}>
            {list.map(o => <option key={o.value} value={o.value}>{o.label}</option>)}
        </select>{error(key)}</label>;

    return <div className="grid gap-3 md:grid-cols-3">
        {text('lender', t('Lender'))}
        {text('reference', t('Loan reference'))}
        {text('principal', t('Loan amount'), 'number', { step: '0.01' })}
        {text('annual_rate', t('Interest rate % a year (empty = not known)'), 'number', { step: '0.0001' })}
        {text('start_date', t('Drawdown date'), 'date')}
        {text('first_payment_date', t('First instalment date'), 'date')}
        {text('instalments', t('Number of instalments'), 'number', { step: '1' })}
        {select('frequency', t('Frequency'), options.frequencies)}
        {select('method', t('Repayment method'), options.methods)}
        {account('liability_account_id', t('Loan liability account'), 'liabilities')}
        {account('interest_account_id', t('Interest expense account'), 'expenses')}
        {account('bank_account_id', t('Bank account'), 'assets')}
        {account('short_term_account_id', t('Short-term loan account'), 'liabilities')}
        {text('drawdown_journal_number', t('Drawdown journal number'))}
        <div className="md:col-span-2">{text('notes', t('Notes'))}</div>
    </div>;
}
