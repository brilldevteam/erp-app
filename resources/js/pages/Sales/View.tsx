import { lineDiscountLabel } from '@/utils/line-discount';
import React, { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { SalesInvoice } from './types';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { getStatusBadgeClasses } from './utils';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { FileText, Download, FileSearch, CreditCard } from 'lucide-react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { AddressDisplay } from '@/components/address-display';
import { usePageButtons } from '@/hooks/usePageButtons';
import { useFormFields } from '@/hooks/useFormFields';
import { displayEmail } from '@/utils/display-email';
import { Dialog } from '@/components/ui/dialog';
import CreateCustomerPayment from '../../../../packages/workdo/Account/src/Resources/js/Pages/CustomerPayments/Create';
import DualCurrencyAmount from '@/components/dual-currency-amount';
import RevertInvoiceDialog from '@/components/revert-invoice-dialog';
import CancelInvoiceDialog from '@/components/cancel-invoice-dialog';
import InvoiceStatusHistory from '@/components/invoice-status-history';
import InvoiceWriteOffPanel from '@/components/invoice-write-off-panel';

interface ViewProps {
    invoice: SalesInvoice;
    customers: Array<{ id: number; name: string; email: string }>;
    bankAccounts: Array<{ id: number; account_name: string; account_number: string; bank_name: string }>;
    auth: any;
    [key: string]: any;
}

export default function View() {
    const { t } = useTranslation();
    const { invoice, customers, bankAccounts, auth, closedThrough, monthClosed } = usePage<ViewProps>().props;
    const creditCheck = (usePage().props as any).creditCheck as any;
    const writeOffInfo = (usePage().props as any).writeOff ?? null;
    const [creditReason, setCreditReason] = useState('');
    const canOverrideCredit = Boolean(auth.user?.permissions?.includes('override-credit-limit'));
    const cancellation = (invoice as any).status_history?.find((item: any) => item.action === 'cancelled')?.metadata;
    const [isRecordPaymentOpen, setIsRecordPaymentOpen] = useState(false);

    useFlashMessages();
    const pageButtons = usePageButtons('zatcaQRCodeBtn', invoice);

    const customFields = useFormFields('getCustomFields', { ...invoice, module: 'General', sub_module: 'Sales Invoice', id: invoice.id }, () => {}, {}, 'view', t);
    const customerEmail = displayEmail(invoice.customer_details?.contact_person_email, invoice.customer?.email);

    const signatureStatusButtons = usePageButtons('signatureViewBtn', {
        invoice: invoice,
        invoiceType: 'sales'
    });

    const canRecordPayment = auth.user?.permissions?.includes('create-customer-payments')
        && Number(invoice.balance_amount) > 0
        && !['draft', 'cancelled'].includes(invoice.status);

    const previewPDF = () => {
        const printUrl = route('sales-invoices.print', invoice.id);
        window.open(printUrl, '_blank');
    };

    const downloadPDF = () => {
        const printUrl = route('sales-invoices.print', invoice.id) + '?download=pdf';
        window.open(printUrl, '_blank');
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Sales Invoice'), url: route('sales-invoices.index')},
                {label: t('Sales Invoice Details')}
            ]}
            pageTitle={`${t('Sales Invoice')} #${invoice.invoice_number}`}
        >
            <Head title={`${t('Sales Invoice')} #${invoice.invoice_number}`} />

            <div className="space-y-6">
                {creditCheck && (creditCheck.over || creditCheck.unknown) && (
                    <div className="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 space-y-2">
                        <p className="font-medium">{creditCheck.unknown
                            ? t('Credit limit :limit: the exposure is Unknown because an amount in another currency has no confirmed rate.').replace(':limit', Number(creditCheck.limit).toFixed(2))
                            : t('Credit limit :limit exceeded by :excess: exposure after this invoice is :after.').replace(':limit', Number(creditCheck.limit).toFixed(2)).replace(':excess', Number(creditCheck.excess).toFixed(2)).replace(':after', Number(creditCheck.after).toFixed(2))}</p>
                        <p>{creditCheck.restrict ? t('Posting is restricted: only a user who may override the credit limit can post it, with a reason.') : t('Posting is allowed; the excess is kept in the invoice history.')}</p>
                        {creditCheck.restrict && canOverrideCredit && auth.user?.permissions?.includes('post-sales-invoices') && (
                            <div className="flex flex-wrap items-center gap-2">
                                <input className="h-9 min-w-64 rounded-md border bg-background px-3 text-sm" value={creditReason} onChange={e => setCreditReason(e.target.value)} placeholder={t('Reason for posting over the credit limit')} />
                                <Button size="sm" variant="destructive" disabled={!creditReason.trim()} onClick={() => router.post(route('sales-invoices.post', invoice.id), { credit_limit_override_reason: creditReason }, { onSuccess: () => router.reload() })}>{t('Post with override')}</Button>
                            </div>
                        )}
                    </div>
                )}
                <InvoiceWriteOffPanel invoice={invoice} writeOff={writeOffInfo} />
                <Card>
                    <CardContent className="p-6">
                        <div className="flex justify-between items-center mb-6">
                            <div>
                                <p className="text-lg text-muted-foreground">#{invoice.invoice_number}</p>
                            </div>
                            <div className="flex items-center gap-4">
                                <span className={getStatusBadgeClasses(cancellation ? 'cancelled' : invoice.status)}>
                                    {t(cancellation ? 'CANCELLED' : invoice.status.toUpperCase())}
                                </span>
                                <div className="text-right">
                                    <DualCurrencyAmount className="text-2xl font-bold" amount={invoice.total_amount} currencyCode={invoice.currency_code} baseAmount={invoice.base_amount} baseCurrencyCode={invoice.base_currency_code} />
                                    <div className="text-sm text-muted-foreground">{t('Total Amount')}</div>
                                </div>
                            </div>
                        </div>

                        <div className={`grid grid-cols-1 gap-6 ${pageButtons.length > 0 ? (invoice.customer_details?.billing_address || invoice.customer_details?.shipping_address ? 'md:grid-cols-4' : 'md:grid-cols-3') : (invoice.customer_details?.billing_address || invoice.customer_details?.shipping_address ? 'md:grid-cols-3' : 'md:grid-cols-2')}`}>
                            <div>
                                <h3 className="font-semibold mb-2">{t('CUSTOMER')}</h3>
                                <div className="text-sm space-y-1">
                                    <div className="font-medium">
                                        {invoice.customer_details?.company_name || invoice.customer?.name || '-'}
                                    </div>
                                    {(invoice.customer_details?.contact_person_name || invoice.customer?.name) && (
                                        <div className="text-muted-foreground">
                                            {t('Contact Person')}: {invoice.customer_details?.contact_person_name || invoice.customer?.name}
                                        </div>
                                    )}
                                    {customerEmail && <div className="text-muted-foreground">{customerEmail}</div>}
                                </div>
                                {invoice.customer_details?.billing_address && (
                                    <div className="mt-3">
                                        <div className="font-medium text-sm mb-1">{t('Billing Address')}</div>
                                        <AddressDisplay address={invoice.customer_details.billing_address} className="space-y-1 text-sm text-muted-foreground" />
                                    </div>
                                )}
                            </div>

                            {invoice.customer_details?.shipping_address && (
                                <div>
                                    <h3 className="font-semibold mb-2">{t('SHIPPING ADDRESS')}</h3>
                                    <AddressDisplay address={invoice.customer_details.shipping_address} className="space-y-1 text-sm text-muted-foreground" />
                                </div>
                            )}
                            {pageButtons.length > 0 && pageButtons.map((button, index) => (
                                <div key={`${button.id}-${index}`}>{button.component}</div>
                            ))}
                            <div>
                                <h3 className="font-semibold mb-2">{t('DETAILS')}</h3>
                                <div className="space-y-1 text-sm">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Invoice Date')}</span>
                                        <span>{formatDate(invoice.invoice_date)}</span>
                                    </div>
                                    {invoice.quotation && (
                                        <div className="flex justify-between gap-4">
                                            <span className="text-muted-foreground">{t('Quotation Reference')}</span>
                                            <button
                                                type="button"
                                                className="font-medium text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300"
                                                onClick={() => router.get(route('quotations.show', invoice.quotation!.id))}
                                            >
                                                {invoice.quotation.quotation_number}
                                            </button>
                                        </div>
                                    )}
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Due Date')}</span>
                                        <span className={new Date(invoice.due_date) < new Date() ? 'text-red-600 dark:text-red-300' : ''}>
                                            {formatDate(invoice.due_date)}
                                        </span>
                                    </div>
                                    {invoice.type === 'product' && invoice.warehouse && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Warehouse')}</span>
                                            <span>{invoice.warehouse.name}</span>
                                        </div>
                                    )}
                                    {invoice.payment_terms && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Terms')}</span>
                                            <span>{invoice.payment_terms}</span>
                                        </div>
                                    )}
                                    {cancellation && (
                                        <div className="flex justify-between gap-4">
                                            <span className="text-muted-foreground">{t('Cancelled with Credit Note')}</span>
                                            {auth.user?.permissions?.includes('view-credit-notes')
                                                ? <button type="button" className="font-medium text-blue-600 hover:underline dark:text-blue-300" onClick={() => router.get(route('account.credit-notes.show', cancellation.credit_note_id))}>{cancellation.credit_note_number}</button>
                                                : <span>{cancellation.credit_note_number}</span>}
                                        </div>
                                    )}
                                    {invoice.revenue_account && (
                                        <div className="flex justify-between gap-4">
                                            <span className="text-muted-foreground">{t('Revenue Category')}</span>
                                            <span className="text-right">{invoice.revenue_account.account_name}</span>
                                        </div>
                                    )}
                                    {invoice.cost_centre && <div className="flex justify-between gap-4"><span className="text-muted-foreground">{t('Cost Centre')}</span><span>{invoice.cost_centre.code} - {invoice.cost_centre.name}</span></div>}
                                </div>
                                <div className="mt-4 p-3 bg-blue-50 dark:bg-blue-950/40 rounded">
                                    <div className="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
                                        <div className="flex flex-wrap gap-2">
                                            {auth.user?.permissions?.includes('download-sales-invoices') && (
                                                <>
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={previewPDF}
                                                    >
                                                        <FileSearch className="h-4 w-4 mr-2" />
                                                        {t('Preview')}
                                                    </Button>
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={downloadPDF}
                                                    >
                                                        <Download className="h-4 w-4 mr-2" />
                                                        {t('Download PDF')}
                                                    </Button>
                                                </>
                                            )}
                                            {canRecordPayment && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => setIsRecordPaymentOpen(true)}
                                                >
                                                    <CreditCard className="h-4 w-4 mr-2" />
                                                    {t('Record Payment')}
                                                </Button>
                                            )}
                                            {invoice.status === 'draft' && auth.user?.permissions?.includes('post-sales-invoices') && (
                                                <TooltipProvider>
                                                    <Tooltip delayDuration={0}>
                                                        <TooltipTrigger asChild>
                                                            <Button
                                                                size="sm"
                                                                onClick={() => router.post(route('sales-invoices.post', invoice.id), {}, {
                                                                    onSuccess: () => {
                                                                        router.reload();
                                                                    }
                                                                })}
                                                            >
                                                                <FileText className="h-4 w-4 mr-2" />
                                                                {t('Post Invoice')}
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent>
                                                            <p>{t('Post invoice to finalize and create journal entries')}</p>
                                                        </TooltipContent>
                                                    </Tooltip>
                                                </TooltipProvider>
                                            )}
                                            {invoice.status === 'posted' && auth.user?.permissions?.includes('revert-sales-invoices-to-draft') && (
                                                monthClosed
                                                    ? <CancelInvoiceDialog routeName="sales-invoices.cancel" invoiceId={invoice.id} closedThrough={closedThrough} />
                                                    : <RevertInvoiceDialog routeName="sales-invoices.revert-to-draft" invoiceId={invoice.id} />
                                            )}
                                        </div>
                                        <div className="text-right sm:text-right">
                                            <div className="text-lg sm:text-xl font-bold text-blue-600 dark:text-blue-300">{formatCurrency(invoice.balance_amount)}</div>
                                            <div className="text-xs sm:text-sm text-muted-foreground">{t('Balance Due')}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {invoice.sales_order_reference && (
                            <div className="mt-4 border-t pt-4"><span className="text-sm font-medium">{t('Sales Order Reference')}:</span> <span className="text-sm text-muted-foreground">{invoice.sales_order_reference}</span></div>
                        )}
                        {invoice.notes && (
                            <div className="mt-4 pt-4 border-t">
                                <span className="font-medium text-sm">{t('Notes')}:</span>
                                <span className="text-sm text-muted-foreground ml-2">{invoice.notes}</span>
                            </div>
                        )}

                        {/* Signature Status */}
                        {signatureStatusButtons.length > 0 && signatureStatusButtons.map((button) => (
                                <div key={button.id} className="mt-4 pt-4 border-t">{button.component}</div>
                        ))}
                        {/* Custom Fields */}
                        {customFields.length > 0 && (
                            <div className="mt-4 pt-4 border-t">
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    {customFields.map((field, index) => (
                                        <div key={index} className="space-y-2">
                                            <label className="font-medium text-sm">{(field as any).name || (field as any).label || 'Custom Field'}</label>
                                            <div className="text-sm text-muted-foreground ml-2">
                                                {field.component}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <h3 className="text-lg font-semibold">
                            {t('Invoice Items')}
                        </h3>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="min-w-full">
                                <thead>
                                    <tr className="border-b">
                                        <th className="px-4 py-3 text-left text-sm font-semibold">
                                            {invoice.type === 'service' ? t('Service') : t('Product')}
                                        </th>
                                        {invoice.type === 'product' && (
                                            <th className="px-4 py-3 text-right text-sm font-semibold">{t('Qty')}</th>
                                        )}
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Unit Price')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Discount')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Tax')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Total')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {invoice.items?.map((item, index) => (
                                        <tr key={index}>
                                            <td className="px-4 py-4">
                                                <div className="font-medium">{item.product?.name || item.item_name}</div>
                                                {item.project && <div className="text-xs text-muted-foreground">{t('Project')}: {item.project.code}</div>}
                                                {item.product?.sku && (
                                                    <div className="text-sm text-muted-foreground">SKU: {item.product.sku}</div>
                                                )}
                                                {item.description && (
                                                    <div className="text-sm text-muted-foreground mt-1 whitespace-pre-wrap break-words">{item.description}</div>
                                                )}
                                            </td>
                                            {invoice.type === 'product' && (
                                                <td className="px-4 py-4 text-right">{item.quantity}</td>
                                            )}
                                            <td className="px-4 py-4 text-right">{formatCurrency(item.unit_price)}</td>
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
                                                            {formatCurrency(item.tax_amount)}
                                                        </div>
                                                    </div>
                                                ) : item.tax_percentage > 0 ? (
                                                    <div>
                                                        <div>{item.tax_percentage}%</div>
                                                        <div className="text-sm text-muted-foreground">
                                                            {formatCurrency(item.tax_amount)}
                                                        </div>
                                                    </div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-4 text-right font-semibold">
                                                {formatCurrency(item.total_amount)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="mt-6 flex justify-end">
                            <div className="w-80 space-y-3">
                                <div className="flex justify-between text-sm">
                                    <span className="text-muted-foreground">{t('Subtotal')}</span>
                                    <span className="font-medium">{formatCurrency(invoice.subtotal)}</span>
                                </div>
                                {invoice.discount_amount > 0 && (
                                    <div className="flex justify-between text-sm">
                                        <span className="text-muted-foreground">{t('Discount')}</span>
                                        <span className="font-medium text-red-600 dark:text-red-300">-{formatCurrency(invoice.discount_amount)}</span>
                                    </div>
                                )}
                                {invoice.tax_amount > 0 && (
                                    <div className="flex justify-between text-sm">
                                        <span className="text-muted-foreground">{t('Tax')}</span>
                                        <span className="font-medium">{formatCurrency(invoice.tax_amount)}</span>
                                    </div>
                                )}
                                <div className="border-t pt-3">
                                    <div className="flex justify-between">
                                        <span className="font-semibold">{t('Total Amount')}</span>
                                        <DualCurrencyAmount className="text-lg font-bold" amount={invoice.total_amount} currencyCode={invoice.currency_code} baseAmount={invoice.base_amount} baseCurrencyCode={invoice.base_currency_code} />
                                    </div>
                                </div>
                                {invoice.paid_amount > 0 && (
                                    <div className="flex justify-between text-sm">
                                        <span className="text-muted-foreground">{t('Paid Amount')}</span>
                                        <span className="font-medium text-green-600 dark:text-green-300">{formatCurrency(invoice.paid_amount)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between">
                                    <span className="font-semibold">{t('Balance Due')}</span>
                                    <span className="font-bold text-lg">{formatCurrency(invoice.balance_amount)}</span>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
                <InvoiceStatusHistory items={(invoice as any).status_history} />
            </div>

            <Dialog open={isRecordPaymentOpen} onOpenChange={setIsRecordPaymentOpen}>
                {isRecordPaymentOpen && (
                    <CreateCustomerPayment
                        customers={customers}
                        bankAccounts={bankAccounts}
                        defaultCustomerId={invoice.customer_id}
                        defaultInvoiceId={invoice.id}
                        defaultInvoiceBalance={invoice.balance_amount}
                        returnTo={window.location.href}
                        onSuccess={() => {
                            setIsRecordPaymentOpen(false);
                            router.reload();
                        }}
                    />
                )}
            </Dialog>
        </AuthenticatedLayout>
    );
}
