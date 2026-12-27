import { Head, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';

/** Goods receipt switches and GRNI accounts (Shakir Part C, provisional: off until the accounts team approves). */
export default function Settings({ settings, accounts, billInventoryAccountId }: any) {
    const { t } = useTranslation();
    const form = useForm({ ...settings });
    const errors: any = form.errors;
    const select = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
    const account = (key: string, label: string, hint: string) => <label className="block space-y-1 text-sm">
        <span className="font-medium">{label}</span>
        <select className={select} value={form.data[key] || ''} onChange={e => form.setData(key, e.target.value)}>
            <option value="">{t('Not set')}</option>
            {accounts.map((a: any) => <option key={a.id} value={String(a.id)}>{a.account_code} - {a.account_name}</option>)}
        </select>
        <span className="block text-xs text-muted-foreground">{hint}</span>
        {errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>}
    </label>;
    const toggle = (key: string, label: string, hint: string) => <label className="flex items-start gap-3 text-sm">
        <input type="checkbox" className="mt-1" checked={Boolean(form.data[key])} onChange={e => form.setData(key, e.target.checked)} />
        <span><span className="font-medium">{label}</span><span className="block text-xs text-muted-foreground">{hint}</span>
            {errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>}</span>
    </label>;

    const billAccount = accounts.find((a: any) => String(a.id) === String(billInventoryAccountId));
    const inventoryDiffers = Boolean(form.data.inventory_account_id && billInventoryAccountId && String(form.data.inventory_account_id) !== String(billInventoryAccountId));
    const number = (key: string, label: string, hint: string) => <label className="block space-y-1 text-sm">
        <span className="font-medium">{label}</span>
        <input type="number" min="0" max="100" step="0.01" className="h-9 w-40 rounded-md border bg-background px-3 text-sm" value={form.data[key]} onChange={e => form.setData(key, e.target.value)} />
        <span className="block text-xs text-muted-foreground">{hint}</span>
        {errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>}
    </label>;

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Goods Receipts'), url: route('goods-receipts.index') }, { label: t('Settings') }]} pageTitle={t('Goods receipt settings')}>
        <Head title={t('Goods receipt settings')} />
        <form className="max-w-2xl space-y-6" onSubmit={e => { e.preventDefault(); form.put(route('goods-receipts.settings.update'), { preserveScroll: true }); }}>
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">{t('Provisional: these rules are waiting for approval by the accounts team. Keep them off for live work until they are approved.')}</p>
            <Card><CardHeader><CardTitle>{t('Switches')}</CardTitle></CardHeader><CardContent className="space-y-4">
                {toggle('enabled', t('Use goods receipts'), t('Record what arrived against an issued purchase order, and returns before billing.'))}
                <p className="text-sm text-muted-foreground">{t('Receiving stock items moves them into the warehouse and posts no journal. The bill posts the value. Goods received but not billed at month end are accrued to GRNI.')}</p>
            </CardContent></Card>
            <Card><CardHeader><CardTitle>{t('Accounts')}</CardTitle></CardHeader><CardContent className="space-y-4">
                {account('grni_account_id', t('GRNI account'), t('A liability account for goods received not invoiced.'))}
                {account('inventory_account_id', t('Inventory account'), t('Debited by the month-end accrual for goods received but not billed.'))}
                {inventoryDiffers && <div className="space-y-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    <p>{t('Bills post stock lines to {{account}}. With a different inventory account here, inventory is split across two accounts.', { account: billAccount ? `${billAccount.account_code} - ${billAccount.account_name}` : '-' })}</p>
                    {toggle('accept_inventory_difference', t('I accept the difference'), t('Only if your accountant wants receipts in a separate account.'))}
                </div>}
            </CardContent></Card>
            <Card><CardHeader><CardTitle>{t('Three-way match')}</CardTitle></CardHeader><CardContent className="space-y-4">
                <p className="text-sm text-muted-foreground">{t('Bills linked to a purchase order are compared with the order and the goods received. Differences are shown as warnings on the bill and in the Three-Way Match Exceptions report.')}</p>
                <label className="block space-y-1 text-sm">
                    <span className="font-medium">{t('Goods lines are billed on')}</span>
                    <select className={select} value={form.data.goods_control || 'received'} onChange={e => form.setData('goods_control', e.target.value)}>
                        <option value="received">{t('Received quantity (a bill cannot be posted before the goods arrive)')}</option>
                        <option value="ordered">{t('Ordered quantity (billing more than received is only a warning)')}</option>
                    </select>
                    <span className="block text-xs text-muted-foreground">{t('Services are always billed on the ordered quantity. A bill can never take a line above the ordered quantity.')}</span>
                    {errors.goods_control && <span className="block text-xs text-red-600 dark:text-red-300">{errors.goods_control}</span>}
                </label>
                {number('qty_tolerance', t('Quantity tolerance (%)'), t('How much more than received or ordered may be billed before it is an exception. 0 = exact.'))}
                {number('price_tolerance', t('Price tolerance (%)'), t('How far the bill price may differ from the order price. 0 = exact.'))}
                {toggle('block', t('Block posting of bills that do not match'), t('Off: warnings only. On: such a bill posts only for a user allowed to override, with a reason kept in the bill history.'))}
            </CardContent></Card>
            <Button type="submit" disabled={form.processing}>{t('Save')}</Button>
        </form>
    </AuthenticatedLayout>;
}
