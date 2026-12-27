import { useTranslation } from 'react-i18next';

interface Account { id: number; code: string; name: string }
export interface CwipOptions { accounts: Account[]; categories: { id: number; name: string }[]; sources: { value: string; label: string }[] }

/** Shakir Step 5 stage S9 (PROVISIONAL): the fields of a CWIP project, shared by the new-project and edit forms. */
export default function CwipFields({ form, options }: { form: any; options: CwipOptions }) {
    const { t } = useTranslation();
    const errors: any = form.errors;
    const error = (key: string) => errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>;
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
    const account = (key: string, label: string) => <label className="text-sm">{label}
        <select className={input} value={form.data[key] ?? ''} onChange={e => form.setData(key, e.target.value)} aria-label={label}>
            <option value="">{t('Not set')}</option>
            {options.accounts.map(a => <option key={a.id} value={a.id}>{a.code} - {a.name}</option>)}
        </select>{error(key)}</label>;

    return <div className="grid gap-3 md:grid-cols-3">
        <label className="text-sm">{t('Name')}<input className={input} value={form.data.name} onChange={e => form.setData('name', e.target.value)} aria-label={t('Name')} />{error('name')}</label>
        {account('cwip_account_id', t('CWIP account'))}
        {account('asset_account_id', t('Fixed asset account'))}
        <label className="text-sm">{t('Asset category')}
            <select className={input} value={form.data.asset_category_id ?? ''} onChange={e => form.setData('asset_category_id', e.target.value)} aria-label={t('Asset category')}>
                <option value="">{t('Not set')}</option>{options.categories.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>{error('asset_category_id')}</label>
        <label className="text-sm">{t('Expected completion date')}<input className={input} type="date" value={form.data.expected_completion_date ?? ''} onChange={e => form.setData('expected_completion_date', e.target.value)} aria-label={t('Expected completion date')} />{error('expected_completion_date')}</label>
        <label className="text-sm">{t('Notes')}<input className={input} value={form.data.notes ?? ''} onChange={e => form.setData('notes', e.target.value)} aria-label={t('Notes')} /></label>
    </div>;
}
