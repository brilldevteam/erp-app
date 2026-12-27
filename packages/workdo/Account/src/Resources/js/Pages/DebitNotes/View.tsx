import { lineDiscountLabel } from '@/utils/line-discount';
import React, { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { CheckCircle, Download } from 'lucide-react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { displayEmail } from '@/utils/display-email';

interface DebitNote {
    cost_centre?: { code: string; name: string } | null;
    id: number;
    debit_note_number: string;
    debit_note_date: string;
    vendor: {
        name: string;
        email: string;
    };
    total_amount: number;
    applied_amount: number;
    balance_amount: number;
    subtotal: number;
    tax_amount: number;
    discount_amount: number;
    status: string;
    reason: string;
    notes?: string;
    items: Array<{
        id: number;
        account_id?: number | null;
        account?: { id: number; account_code: string; account_name: string } | null;
        product: {
            type?: string;
            name: string;
            sku?: string;
            description?: string;
        };
        quantity: number;
        unit_price: number;
        discount_percentage: number;
        discount_amount: number;
        tax_percentage: number;
        tax_amount: number;
        total_amount: number;
        taxes?: Array<{
            tax_name: string;
            tax_rate: number;
        }>;
    }>;
    invoice?: { id: number; invoice_number: string } | null;
    purchase_return?: {
        return_number: string;
    };
    applications: Array<{
        id: number;
        applied_amount: number;
        application_date: string;
        payment: {
            payment_number: string;
        };
    }>;
}

interface ViewProps {
    debitNote: DebitNote;
    auth: any;
    [key: string]: any;
}



function View() {
    const { t } = useTranslation();
    const { debitNote, auth, accountOptions = [] } = usePage<ViewProps>().props;
    const options: { id: number; account_code: string; account_name: string }[] = accountOptions;
    const canSetAccounts = debitNote.status === 'draft' && options.length > 0;
    const usable = (id?: number | null) => !!id && options.some(o => o.id === id);
    // A service line (or one whose product is gone) without a usable account cannot be approved until one is set.
    const needsAccount = (item: any) => !usable(item.account_id) && item.product?.type !== 'product';
    const [accounts, setAccounts] = useState<Record<number, string>>(
        Object.fromEntries(debitNote.items.map(item => [item.id, usable(item.account_id) ? String(item.account_id) : '']))
    );
    const missing = canSetAccounts ? debitNote.items.filter(item => needsAccount(item) && !accounts[item.id]).length : 0;
    const saveAccounts = () => router.put(route('account.debit-notes.accounts', debitNote.id), {
        accounts: Object.fromEntries(Object.entries(accounts).filter(([, value]) => value !== '').map(([id, value]) => [id, Number(value)])),
    }, { preserveScroll: true });

    useFlashMessages();

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Debit Notes'), url: route('account.debit-notes.index')},
                {label: t('Debit Note Details')}
            ]}
            pageTitle={`${t('Debit Note')} #${debitNote.debit_note_number}`}
        >
            <Head title={`${t('Debit Note')} #${debitNote.debit_note_number}`} />

            <div className="space-y-6">
                {/* Debit Note Header */}
                <Card>
                    <CardContent className="p-6">
                        <div className="flex justify-between items-center mb-6">
                            <div>
                                <p className="text-lg text-muted-foreground">#{debitNote.debit_note_number}</p>
                            </div>
                            <div className="flex items-center gap-4">
                                <span className={`px-2 py-1 rounded-full text-sm ${
                                    debitNote.status === 'approved' ? 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300' :
                                    debitNote.status === 'partial' ? 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300' :
                                    debitNote.status === 'applied' ? 'bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300' :
                                    'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100'
                                }`}>
                                    {t(debitNote.status.charAt(0).toUpperCase() + debitNote.status.slice(1))}
                                </span>
                                <div className="text-right">
                                    <div className="text-2xl font-bold">{formatCurrency(parseFloat(debitNote.total_amount.toString()))}</div>
                                    <div className="text-sm text-muted-foreground">{t('Total Amount')}</div>
                                </div>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <h3 className="font-semibold mb-2">{t('VENDOR')}</h3>
                                <div className="text-sm space-y-1">
                                    <div className="font-medium">{debitNote.vendor?.name}</div>
                                    {displayEmail(debitNote.vendor_details?.contact_person_email, debitNote.vendor?.email) && <div className="text-muted-foreground">{displayEmail(debitNote.vendor_details?.contact_person_email, debitNote.vendor?.email)}</div>}
                                </div>
                            </div>

                            <div>
                                <h3 className="font-semibold mb-2">{t('DETAILS')}</h3>
                                <div className="space-y-1 text-sm">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Date')}</span>
                                        <span>{formatDate(debitNote.debit_note_date)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Reason')}</span>
                                        <span>{debitNote.reason}</span>
                                    </div>
                                    {debitNote.cost_centre && <div className="flex justify-between gap-4"><span className="text-muted-foreground">{t('Cost Centre')}</span><span>{debitNote.cost_centre.code} - {debitNote.cost_centre.name}</span></div>}
                                    {debitNote.invoice && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Bill')}</span>
                                            {auth.user?.permissions?.includes('view-purchase-invoices')
                                                ? <button type="button" className="font-medium text-blue-600 hover:underline dark:text-blue-300" onClick={() => router.get(route('purchase-invoices.show', debitNote.invoice!.id))}>{debitNote.invoice.invoice_number}</button>
                                                : <span>{debitNote.invoice.invoice_number}</span>}
                                        </div>
                                    )}
                                    {debitNote.purchase_return && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Purchase Return')}</span>
                                            <span>{debitNote.purchase_return.return_number}</span>
                                        </div>
                                    )}
                                </div>
                                <div className="mt-4 p-3 bg-blue-50 dark:bg-blue-950/40 rounded">
                                    <div className="flex justify-between items-center">
                                        <div className="flex gap-2">
                                            {debitNote.status === 'draft' && auth.user?.permissions?.includes('approve-debit-notes') && (
                                                <Button
                                                    size="sm"
                                                    onClick={() => router.post(route('account.debit-notes.approve', debitNote.id), {}, {
                                                        onSuccess: () => {
                                                            router.reload();
                                                        }
                                                    })}
                                                >
                                                    <CheckCircle className="h-4 w-4 mr-2" />
                                                    {t('Approve Debit Note')}
                                                </Button>
                                            )}
                                        </div>
                                        <div className="text-right">
                                            <div className="text-xl font-bold text-green-600 dark:text-green-300">{formatCurrency(parseFloat(debitNote.balance_amount.toString()))}</div>
                                            <div className="text-sm text-muted-foreground">{t('Balance Amount')}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {debitNote.notes && (
                            <div className="mt-4 pt-4 border-t">
                                <span className="font-medium text-sm">{t('Notes')}:</span>
                                <span className="text-sm text-muted-foreground ml-2">{debitNote.notes}</span>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Debit Note Items */}
                <Card>
                    <CardHeader>
                        <h3 className="text-lg font-semibold">
                            {t('Debit Note Items')}
                        </h3>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="min-w-full">
                                <thead>
                                    <tr className="border-b">
                                        <th className="px-4 py-3 text-left text-sm font-semibold">{t('Product')}</th>
                                        {canSetAccounts && <th className="px-4 py-3 text-left text-sm font-semibold">{t('Purchase account')}</th>}
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Qty')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Unit Price')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Discount')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Tax')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Total')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {debitNote.items?.map((item, index) => (
                                        <tr key={index}>
                                            <td className="px-4 py-4">
                                                <div className="font-medium">{item.item_name || item.product?.name || item.account?.account_name}</div>
                                                {item.product?.sku && (
                                                    <div className="text-sm text-muted-foreground">SKU: {item.product.sku}</div>
                                                )}
                                                {(item.description || item.product?.description) && (
                                                    <div className="text-sm text-muted-foreground mt-1">{item.description || item.product?.description}</div>
                                                )}
                                            </td>
                                            {canSetAccounts && (
                                                <td className="px-4 py-4">
                                                    <select className="border rounded px-2 py-1 text-sm bg-background max-w-64" value={accounts[item.id] ?? ''}
                                                        onChange={e => setAccounts({ ...accounts, [item.id]: e.target.value })}>
                                                        <option value="">{item.product?.type === 'product' ? t('Inventory 1200 (stock item)') : t('Select account')}</option>
                                                        {options.map(o => <option key={o.id} value={o.id}>{o.account_code} - {o.account_name}</option>)}
                                                    </select>
                                                    {needsAccount(item) && !accounts[item.id] && <div className="text-xs text-red-600 dark:text-red-300 mt-1">{t('Needed before approval')}</div>}
                                                </td>
                                            )}
                                            <td className="px-4 py-4 text-right">{item.quantity}</td>
                                            <td className="px-4 py-4 text-right">{formatCurrency(parseFloat(item.unit_price.toString()))}</td>
                                            <td className="px-4 py-4 text-right">
                                                {lineDiscountLabel(item) ?? '-'}
                                            </td>
                                            <td className="px-4 py-4 text-right">
                                                {item.taxes && item.taxes.length > 0 ? (
                                                    <div>
                                                        {item.taxes.map((tax, taxIndex) => (
                                                            <div key={taxIndex} className="text-sm">{tax.tax_name} ({tax.tax_rate}%)</div>
                                                        ))}
                                                        <div className="text-sm text-muted-foreground">
                                                            {formatCurrency(parseFloat(item.tax_amount.toString()))}
                                                        </div>
                                                    </div>
                                                ) : item.tax_percentage > 0 ? (
                                                    <div>
                                                        <div>{item.tax_percentage}%</div>
                                                        <div className="text-sm text-muted-foreground">
                                                            {formatCurrency(parseFloat(item.tax_amount.toString()))}
                                                        </div>
                                                    </div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-4 text-right font-semibold">
                                                {formatCurrency(parseFloat(item.total_amount.toString()))}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {canSetAccounts && (
                            <div className="mt-4 flex items-center justify-end gap-3">
                                {missing > 0 && <span className="text-sm text-red-600 dark:text-red-300">{t(':count line(s) need a purchase account before approval.', { count: missing }).replace(':count', String(missing))}</span>}
                                <Button size="sm" variant="outline" onClick={saveAccounts}>{t('Save purchase accounts')}</Button>
                            </div>
                        )}

                        {/* Debit Note Summary */}
                        <div className="mt-6 flex justify-end">
                            <div className="w-80 space-y-3">
                                <div className="flex justify-between text-sm">
                                    <span className="text-muted-foreground">{t('Subtotal')}</span>
                                    <span className="font-medium">{formatCurrency(parseFloat(debitNote.subtotal.toString()))}</span>
                                </div>
                                {debitNote.discount_amount > 0 && (
                                    <div className="flex justify-between text-sm">
                                        <span className="text-muted-foreground">{t('Discount')}</span>
                                        <span className="font-medium text-red-600 dark:text-red-300">-{formatCurrency(parseFloat(debitNote.discount_amount.toString()))}</span>
                                    </div>
                                )}
                                {debitNote.tax_amount > 0 && (
                                    <div className="flex justify-between text-sm">
                                        <span className="text-muted-foreground">{t('Tax')}</span>
                                        <span className="font-medium">{formatCurrency(parseFloat(debitNote.tax_amount.toString()))}</span>
                                    </div>
                                )}
                                <div className="border-t pt-3">
                                    <div className="flex justify-between">
                                        <span className="font-semibold">{t('Total Debit Amount')}</span>
                                        <span className="font-bold text-lg">{formatCurrency(parseFloat(debitNote.total_amount.toString()))}</span>
                                    </div>
                                </div>
                                <div className="flex justify-between text-sm">
                                    <span className="text-muted-foreground">{t('Applied Amount')}</span>
                                    <span className="font-medium">{formatCurrency(parseFloat(debitNote.applied_amount.toString()))}</span>
                                </div>
                                <div className="border-t pt-3">
                                    <div className="flex justify-between">
                                        <span className="font-semibold text-green-600 dark:text-green-300">{t('Balance Amount')}</span>
                                        <span className="font-bold text-lg text-green-600 dark:text-green-300">{formatCurrency(parseFloat(debitNote.balance_amount.toString()))}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Applications */}
                {debitNote.applications.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Applications')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className="min-w-full">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="px-4 py-3 text-left text-sm font-semibold">{t('Payment')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold">{t('Applied Amount')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold">{t('Date')}</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {debitNote.applications.map((application) => (
                                            <tr key={application.id}>
                                                <td className="px-4 py-4 text-sm text-gray-900 dark:text-slate-100">{application.payment.payment_number}</td>
                                                <td className="px-4 py-4 text-right text-sm text-gray-500 dark:text-slate-400">{formatCurrency(parseFloat(application.applied_amount.toString()))}</td>
                                                <td className="px-4 py-4 text-right text-sm text-gray-500 dark:text-slate-400">{formatDate(application.application_date)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AuthenticatedLayout>
    );
}

export default View;
