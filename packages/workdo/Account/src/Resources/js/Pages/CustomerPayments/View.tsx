import { useEffect, useState } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Download, Eye } from 'lucide-react';
import { DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import InputError from '@/components/ui/input-error';
import { CustomerPaymentViewProps, SalesInvoice } from './types';
import { formatDate, formatCurrency, getCurrencySymbolForCode } from '@/utils/helpers';

export default function View({ payment, canApplyDeposit = false, onApplied }: CustomerPaymentViewProps) {
    const { t } = useTranslation();
    const page = usePage().props as any;
    // The payment's own base currency; the company setting only when the payment has none.
    const baseCurrency = (payment.base_currency_code || page.companyAllSetting?.defaultCurrency || 'USD').toUpperCase();
    const paymentCurrency = payment.currency_code || baseCurrency;
    const formatMoney = (amount: number | string, currency: string) =>
        `${getCurrencySymbolForCode(currency, page)} ${Number(amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    const [outstandingInvoices, setOutstandingInvoices] = useState<SalesInvoice[]>([]);
    const { data, setData, post, processing, errors } = useForm({
        invoice_id: '',
        amount: '',
    });

    useEffect(() => {
        if (payment.status !== 'cleared' || Number(payment.available_deposit) <= 0 || !canApplyDeposit) {
            return;
        }

        fetch(route('account.customer-payments.outstanding-invoices', payment.customer_id))
            .then((response) => response.json())
            .then((result) => setOutstandingInvoices(result.invoices || []))
            .catch(() => setOutstandingInvoices([]));
    }, [payment.customer_id, payment.status, payment.available_deposit, canApplyDeposit]);

    const handleInvoiceSelect = (invoiceId: string) => {
        const invoice = outstandingInvoices.find((item) => item.id.toString() === invoiceId);
        setData((current) => ({
            ...current,
            invoice_id: invoiceId,
            amount: invoice
                ? Math.min(Number(payment.available_deposit), Number(invoice.balance_amount)).toFixed(2)
                : '',
        }));
    };

    const applyDeposit = (event: React.FormEvent) => {
        event.preventDefault();
        post(route('account.customer-payments.apply-deposit', payment.id), {
            preserveScroll: true,
            onSuccess: () => onApplied?.(),
        });
    };

    const previewReceipt = () => {
        window.open(route('account.customer-payments.receipt', payment.id), '_blank');
    };

    const downloadReceipt = () => {
        window.open(route('account.customer-payments.receipt', payment.id) + '?download=pdf', '_blank');
    };

    const getStatusColor = (status: string) => {
        switch (status) {
            case 'cleared':
                return 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300';
            case 'pending':
                return 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300';
            case 'cancelled':
                return 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300';
            default:
                return 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100';
        }
    };

    return (
        <DialogContent className="max-w-3xl max-h-[90vh] overflow-y-auto">
            <DialogHeader>
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <DialogTitle>{t('Payment Details')} - {payment.payment_number || `#${payment.id}`}</DialogTitle>
                    <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                        <Button type="button" size="sm" variant="outline" onClick={previewReceipt} className="w-full sm:w-auto">
                            <Eye className="mr-2 h-4 w-4" />
                            {t('Preview')}
                        </Button>
                        <Button type="button" size="sm" onClick={downloadReceipt} className="w-full sm:w-auto">
                            <Download className="mr-2 h-4 w-4" />
                            {t('Download Receipt')}
                        </Button>
                    </div>
                </div>
            </DialogHeader>

            <div className="space-y-6 mt-3">
                {/* Payment Information */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('Payment Information')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                            <div>
                                <span className="font-semibold">{t('Payment Number')}</span>
                                <p className="mt-1 text-gray-500 dark:text-slate-400">{payment.payment_number || `#${payment.id}`}</p>
                            </div>
                            <div>
                                <span className="font-semibold">{t('Received Date')}</span>
                                <p className="mt-1 text-gray-500 dark:text-slate-400">{formatDate(payment.payment_date)}</p>
                            </div>
                            <div>
                                <span className="font-semibold">{t('Customer')}</span>
                                <p className="mt-1 text-gray-500 dark:text-slate-400">{payment.customer?.name || '-'}</p>
                            </div>
                            <div>
                                <span className="font-semibold">{t('Payment Mode')}</span>
                                <p className="mt-1 text-gray-500 dark:text-slate-400">{payment.payment_mode ? t({cash: 'Cash', bank_transfer: 'Bank Transfer', cheque: 'Cheque'}[payment.payment_mode]) : '-'}</p>
                            </div>
                            <div>
                                <span className="font-semibold">{t('Receiving Account')}</span>
                                <p className="mt-1 text-gray-500 dark:text-slate-400">
                                    {payment.bank_account?.account_name || '-'}
                                    {payment.bank_account?.account_number && ` (${payment.bank_account.account_number})`}
                                </p>
                            </div>
                            <div>
                                <span className="font-semibold">{t('Payment Amount')}</span>
                                <p className="mt-1 text-lg font-bold text-green-600 dark:text-green-300">{formatMoney(payment.payment_amount, paymentCurrency)}</p>
                                {paymentCurrency !== baseCurrency && (
                                    <p className="mt-1 text-xs text-gray-500 dark:text-slate-400">{t('Base-currency equivalent')}: {formatMoney(payment.base_amount || 0, baseCurrency)}</p>
                                )}
                            </div>
                            <div>
                                <span className="font-semibold">{t('Available Deposit')}</span>
                                <p className="mt-1 text-lg font-bold text-blue-600 dark:text-blue-300">
                                    {Number(payment.available_deposit) > 0 ? formatMoney(payment.available_deposit, paymentCurrency) : '-'}
                                </p>
                                {Number(payment.available_deposit) > 0 && paymentCurrency !== baseCurrency && (
                                    <p className="mt-1 text-xs text-gray-500 dark:text-slate-400">{t('Base-currency equivalent')}: {formatMoney(payment.available_deposit_base || 0, baseCurrency)}</p>
                                )}
                            </div>
                            <div>
                                <span className="font-semibold">{t('Status')}</span>
                                <div className="mt-1">
                                    <span className={`px-2 py-1 rounded-full text-sm ${
                                        payment.status === 'cleared' ? 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300' :
                                        payment.status === 'pending' ? 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300' :
                                        'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300'
                                    }`}>
                                        {t(payment.status).charAt(0).toUpperCase() + t(payment.status).slice(1)}
                                    </span>
                                </div>
                            </div>
                            {payment.reference_number && (
                                <div>
                                    <span className="font-semibold">{t('Reference Number')}</span>
                                    <p className="mt-1 text-gray-500 dark:text-slate-400">{payment.reference_number}</p>
                                </div>
                            )}
                            <div>
                                <span className="font-semibold">{t('Created Date')}</span>
                                <p className="mt-1 text-gray-500 dark:text-slate-400">{formatDate(payment.created_at)}</p>
                            </div>
                        </div>
                        {payment.notes && (
                            <div className="mt-4">
                                <span className="text-gray-500 dark:text-slate-400">{t('Notes')}</span>
                                <p className="mt-1 p-3 bg-gray-50 dark:bg-white/5 rounded text-sm">{payment.notes}</p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {payment.status === 'cleared' && Number(payment.available_deposit) > 0 && canApplyDeposit && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('Apply Customer Deposit')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={applyDeposit} className="space-y-4">
                                <div>
                                    <span className="text-sm text-gray-600 dark:text-slate-300">
                                        {t('Available Deposit')}: {formatMoney(payment.available_deposit, paymentCurrency)}
                                    </span>
                                    {paymentCurrency !== baseCurrency && (
                                        <p className="mt-1 text-xs text-gray-500 dark:text-slate-400">{t('Base-currency equivalent')}: {formatMoney(payment.available_deposit_base || 0, baseCurrency)}</p>
                                    )}
                                </div>
                                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                    <div>
                                        <Select value={data.invoice_id} onValueChange={handleInvoiceSelect}>
                                            <SelectTrigger>
                                                <SelectValue placeholder={t('Select Outstanding Invoice')} />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {outstandingInvoices.map((invoice) => (
                                                    <SelectItem key={invoice.id} value={invoice.id.toString()}>
                                                        {invoice.invoice_number} - {formatCurrency(invoice.balance_amount)}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError message={errors.invoice_id} />
                                    </div>
                                    <div>
                                        <Input
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            value={data.amount}
                                            onChange={(event) => setData('amount', event.target.value)}
                                            placeholder={t('Amount to Apply')}
                                        />
                                        <InputError message={errors.amount} />
                                    </div>
                                </div>
                                {outstandingInvoices.length === 0 ? (
                                    <p className="text-sm text-gray-500 dark:text-slate-400">{t('No outstanding invoices found for this customer')}</p>
                                ) : (
                                    <div className="flex justify-end">
                                        <Button type="submit" disabled={processing || !data.invoice_id || Number(data.amount) <= 0}>
                                            {processing ? t('Applying...') : t('Apply Deposit')}
                                        </Button>
                                    </div>
                                )}
                            </form>
                        </CardContent>
                    </Card>
                )}

                {/* Invoice Allocations */}
                {payment.allocations && payment.allocations.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('Invoice Allocations')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="text-left py-2">{t('Invoice Number')}</th>
                                            <th className="text-left py-2">{t('Invoice Date')}</th>
                                            <th className="text-right py-2">{t('Invoice Total')}</th>
                                            <th className="text-right py-2">{t('Allocated Amount')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {payment.allocations.map((allocation) => (
                                            <tr key={allocation.id} className="border-b">
                                                <td className="py-2 font-medium">{allocation.invoice?.invoice_number}</td>
                                                <td className="py-2">{formatDate(allocation.invoice?.invoice_date)}</td>
                                                <td className="py-2 text-right">{formatCurrency(allocation.invoice?.total_amount)}</td>
                                                <td className="py-2 text-right font-semibold">{formatCurrency(allocation.allocated_amount)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                    <tfoot>
                                        <tr className="border-t-2 font-semibold">
                                            <td colSpan={3} className="py-2 text-right">{t('Total Payment:')}</td>
                                            <td className="py-2 text-right text-lg">{formatCurrency(payment.payment_amount)}</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Credit Note History */}
                {payment.credit_note_applications && payment.credit_note_applications.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('Credit Note History')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="text-left py-2">{t('Credit Note Number')}</th>
                                            <th className="text-left py-2">{t('Application Date')}</th>
                                            <th className="text-right py-2">{t('Applied Amount')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {payment.credit_note_applications.map((application) => (
                                            <tr key={application.id} className="border-b">
                                                <td className="py-2 font-medium">{application.credit_note?.credit_note_number}</td>
                                                <td className="py-2">{formatDate(application.application_date)}</td>
                                                <td className="py-2 text-right font-semibold">{formatCurrency(application.applied_amount)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                    <tfoot>
                                        <tr className="border-t-2 font-semibold">
                                            <td colSpan={2} className="py-2 text-right">{t('Total Applied Credit Note:')}</td>
                                            <td className="py-2 text-right text-lg">{formatCurrency(payment.credit_note_applications.reduce((sum, app) => sum + parseFloat(app.applied_amount), 0))}</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>
        </DialogContent>
    );
}
