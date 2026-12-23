import { Head, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';

/** Stock count switches, valuation and accounts (Shakir Part C stage C4, provisional: off until approved). */
export default function Settings({ settings, accounts, methods, billInventoryAccountId }: any) {
    const { t } = useTranslation();
    const form = useForm({ ...settings });
    const errors: any = form.errors;
    const error = (key: string) => errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>;
    const select = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
    const account = (key: string, label: string, hint: string) => <label className="block space-y-1 text-sm">
        <span className="font-medium">{label}</span>
        <select className={select} value={form.data[key] || ''} onChange={e => form.setData(key, e.target.value)}>
            <option value="">{t('Not set')}</option>
            {accounts.map((a: any) => <option key={a.id} value={String(a.id)}>{a.account_code} - {a.account_name}</option>)}
        </select>
        <span className="block text-xs text-muted-foreground">{hint}</span>{error(key)}
    </label>;
    const toggle = (key: string, label: string, hint: string) => <label className="flex items-start gap-3 text-sm">
        <input type="checkbox" className="mt-1" checked={Boolean(form.data[key])} onChange={e => form.setData(key, e.target.checked)} />
        <span><span className="font-medium">{label}</span><span className="block text-xs text-muted-foreground">{hint}</span>{error(key)}</span>
    </label>;
    const billAccount = accounts.find((a: any) => String(a.id) === String(billInventoryAccountId));
    const inventoryDiffers = Boolean(form.data.inventory_account_id && billInventoryAccountId && String(form.data.inventory_account_id) !== String(billInventoryAccountId));

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Stock Counts'), url: route('product-service.stock-counts.index') }, { label: t('Settings') }]} pageTitle={t('Stock count settings')}>
        <Head title={t('Stock count settings')} />
        <form className="max-w-2xl space-y-6" onSubmit={e => { e.preventDefault(); form.put(route('product-service.stock-counts.settings.update'), { preserveScroll: true }); }}>
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">{t('Provisional: these rules are waiting for approval by the accounts team. Keep them off for live work until they are approved.')}</p>
            <Card><CardHeader><CardTitle>{t('Switches')}</CardTitle></CardHeader><CardContent className="space-y-4">
                {toggle('enabled', t('Use stock counts'), t('Count a warehouse, submit the count for review, and approve it to set the stock to the counted quantities.'))}
                {toggle('posting', t('Post count journals'), t('An approved count posts shortages as Dr count loss / Cr inventory and surpluses as Dr inventory / Cr count gain.'))}
            </CardContent></Card>
            <Card><CardHeader><CardTitle>{t('Valuation')}</CardTitle></CardHeader><CardContent className="space-y-2">
                <select className={select} value={form.data.valuation} onChange={e => form.setData('valuation', e.target.value)} aria-label={t('Valuation')}>
                    {methods.map((m: any) => <option key={m.value} value={m.value}>{m.label}</option>)}
                </select>
                <span className="block text-xs text-muted-foreground">{t('The cost used for each difference. A product with no cost cannot be approved with a difference.')}</span>{error('valuation')}
            </CardContent></Card>
            <Card><CardHeader><CardTitle>{t('Accounts')}</CardTitle></CardHeader><CardContent className="space-y-4">
                {account('inventory_account_id', t('Inventory account'), t('Credited for shortages and debited for surpluses.'))}
                {inventoryDiffers && <div className="space-y-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    <p>{t('Bills post stock lines to {{account}}. With a different inventory account here, inventory is split across two accounts.', { account: billAccount ? `${billAccount.account_code} - ${billAccount.account_name}` : '-' })}</p>
                    {toggle('accept_inventory_difference', t('I accept the difference'), t('Only if your accountant wants count differences in a separate account.'))}
                </div>}
                {account('loss_account_id', t('Count loss account'), t('Debited with the value of missing stock.'))}
                {account('gain_account_id', t('Count gain account'), t('Credited with the value of extra stock found.'))}
            </CardContent></Card>
            <Button type="submit" disabled={form.processing}>{t('Save')}</Button>
        </form>
    </AuthenticatedLayout>;
}
