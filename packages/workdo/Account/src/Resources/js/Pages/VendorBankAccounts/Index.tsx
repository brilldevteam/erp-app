import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Fragment, useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface BankAccount {
    id: number; bank_name: string; account_name: string; account_number: string; iban: string | null; swift_code: string | null; currency_code: string | null;
    is_active: boolean; trusted: boolean; trusted_by: string | null; trusted_at: string | null; entered_by: string | null; can_trust: boolean;
}
interface VendorRow { id: number; vendor_code: string | null; company_name: string | null; accounts: BankAccount[] }
interface Page { data: VendorRow[]; links: { url: string | null; label: string; active: boolean }[]; total: number }
type Form = { bank_name: string; account_name: string; account_number: string; iban: string; swift_code: string; currency_code: string };

const empty: Form = { bank_name: '', account_name: '', account_number: '', iban: '', swift_code: '', currency_code: '' };

/** Add or edit form. A trusted account only allows the account name and currency to change. */
function AccountForm({ vendorId, account, onDone }: { vendorId: number; account?: BankAccount; onDone: () => void }) {
    const { t } = useTranslation();
    const [form, setForm] = useState<Form>(account ? {
        bank_name: account.bank_name, account_name: account.account_name, account_number: account.account_number, iban: account.iban ?? '',
        swift_code: account.swift_code ?? '', currency_code: account.currency_code ?? '',
    } : empty);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const locked = !!account?.trusted;
    const field = (key: keyof Form, label: string, disabled = false) => <label className="space-y-1 text-sm">
        <span className="text-muted-foreground">{t(label)}</span>
        <input className="h-9 w-full rounded-md border bg-background px-2 text-sm disabled:opacity-60" value={form[key]} disabled={disabled}
            onChange={e => setForm({ ...form, [key]: e.target.value })} aria-label={t(label)} />
        {errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>}
    </label>;
    const submit = () => {
        setBusy(true);
        const options = { preserveScroll: true, onError: (e: Record<string, string>) => setErrors(e), onSuccess: () => { setErrors({}); onDone(); }, onFinish: () => setBusy(false) };
        account ? router.put(route('account.vendor-bank-accounts.update', account.id), form, options)
            : router.post(route('account.vendor-bank-accounts.store', vendorId), form, options);
    };

    return <div className="space-y-3 rounded-md border bg-slate-50/60 p-3 dark:bg-white/5">
        <div className="grid gap-3 sm:grid-cols-3">
            {field('bank_name', 'Bank Name', locked)}
            {field('account_name', 'Account Name')}
            {field('account_number', 'Account Number', locked)}
            {field('iban', 'IBAN', locked)}
            {field('swift_code', 'SWIFT', locked)}
            {field('currency_code', 'Currency')}
        </div>
        {locked && <p className="text-xs text-muted-foreground">{t('A trusted bank account cannot be changed. Switch it off and add the new details as a new account.')}</p>}
        <div className="flex gap-2">
            <Button size="sm" disabled={busy} onClick={submit}>{t('Save')}</Button>
            <Button size="sm" variant="ghost" onClick={onDone}>{t('Cancel')}</Button>
        </div>
    </div>;
}

/** Finance phase 2 stage C2 (Shakir #20): vendor bank accounts with a trust step. */
export default function Index({ vendors, search, show, canManage }: { vendors: Page; search: string; show: 'all' | 'untrusted'; canManage: boolean }) {
    const { t } = useTranslation();
    useFlashMessages();
    const [query, setQuery] = useState(search);
    const [editing, setEditing] = useState<string | null>(null);
    const go = (params: Record<string, string>) => router.get(route('account.vendor-bank-accounts.index'), { search, show, ...params }, { preserveState: true });

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Purchases') }, { label: t('Vendor Bank Accounts') }]} pageTitle={t('Vendor Bank Accounts')}>
        <Head title={t('Vendor Bank Accounts')} />
        <div className="space-y-6">
            <p className="text-sm text-muted-foreground">
                {t('New or changed bank details are not trusted until a second person with the trust right checks them. The person who entered them cannot trust them. Once trusted, the bank, number, IBAN and SWIFT are locked. The payment run shows each vendor\'s trusted account.')}
            </p>
            <Card>
                <CardHeader><CardTitle>{t('Vendors')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <div className="flex flex-wrap gap-2">
                        <form className="flex gap-2" onSubmit={e => { e.preventDefault(); go({ search: query }); }}>
                            <input className="h-9 w-64 rounded-md border bg-background px-3 text-sm" value={query} onChange={e => setQuery(e.target.value)} placeholder={t('Search vendor')} aria-label={t('Search vendor')} />
                            <Button type="submit" variant="outline">{t('Search')}</Button>
                        </form>
                        <Button variant={show === 'untrusted' ? 'default' : 'outline'} onClick={() => go({ show: show === 'untrusted' ? 'all' : 'untrusted' })}>{t('Waiting to be trusted')}</Button>
                    </div>
                    {vendors.data.length === 0 && <p className="text-sm text-muted-foreground">{t('No vendors found.')}</p>}
                    {vendors.data.map(vendor => <div key={vendor.id} className="space-y-2 border-b pb-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="font-medium">{vendor.company_name} <span className="text-xs text-muted-foreground">{vendor.vendor_code}</span></p>
                            {canManage && editing !== `new-${vendor.id}` && <Button size="sm" variant="outline" onClick={() => setEditing(`new-${vendor.id}`)}>{t('Add bank account')}</Button>}
                        </div>
                        {editing === `new-${vendor.id}` && <AccountForm vendorId={vendor.id} onDone={() => setEditing(null)} />}
                        {vendor.accounts.length === 0 ? <p className="text-sm text-muted-foreground">{t('No bank account')}</p> :
                            <table className="w-full text-sm">
                                <thead><tr className="text-muted-foreground"><th className="py-1 text-start">{t('Bank Name')}</th><th className="py-1 text-start">{t('Account Name')}</th>
                                    <th className="py-1 text-start">{t('Account Number')}</th><th className="py-1 text-start">{t('IBAN')}</th><th className="py-1 text-start">{t('Status')}</th><th /></tr></thead>
                                <tbody>{vendor.accounts.map(a => <Fragment key={a.id}>
                                    <tr className={a.is_active ? '' : 'text-muted-foreground line-through'}>
                                        <td className="py-1">{a.bank_name}{a.swift_code ? ` (${a.swift_code})` : ''}</td>
                                        <td className="py-1">{a.account_name}{a.currency_code ? ` · ${a.currency_code}` : ''}</td>
                                        <td className="py-1 font-mono">{a.account_number}</td>
                                        <td className="py-1 font-mono">{a.iban}</td>
                                        <td className="py-1 no-underline">{!a.is_active ? t('Switched off') : a.trusted
                                            ? <span className="text-emerald-700 dark:text-emerald-300">{t('Trusted by {{name}}', { name: a.trusted_by ?? '' })}</span>
                                            : <span className="text-amber-700 dark:text-amber-300">{t('Not trusted yet')}{a.entered_by ? ` · ${t('entered by {{name}}', { name: a.entered_by })}` : ''}</span>}</td>
                                        <td className="py-1 text-end whitespace-nowrap">
                                            {a.can_trust && <Button size="sm" onClick={() => router.post(route('account.vendor-bank-accounts.trust', a.id), {}, { preserveScroll: true })}>{t('Trust')}</Button>}
                                            {canManage && a.is_active && <Button size="sm" variant="ghost" onClick={() => setEditing(`edit-${a.id}`)}>{t('Edit')}</Button>}
                                            {canManage && <Button size="sm" variant="ghost" onClick={() => router.put(route('account.vendor-bank-accounts.active', a.id), { is_active: !a.is_active }, { preserveScroll: true })}>
                                                {a.is_active ? t('Switch off') : t('Switch on')}</Button>}
                                        </td>
                                    </tr>
                                    {editing === `edit-${a.id}` && <tr><td colSpan={6}><AccountForm vendorId={vendor.id} account={a} onDone={() => setEditing(null)} /></td></tr>}
                                </Fragment>)}</tbody>
                            </table>}
                    </div>)}
                    <div className="flex flex-wrap gap-1">{vendors.links.map((l, i) => <Button key={i} size="sm" variant={l.active ? 'default' : 'outline'} disabled={!l.url}
                        onClick={() => l.url && router.get(l.url, {}, { preserveState: true })}><span dangerouslySetInnerHTML={{ __html: l.label }} /></Button>)}</div>
                </CardContent>
            </Card>
        </div>
    </AuthenticatedLayout>;
}
