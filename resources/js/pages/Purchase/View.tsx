import { lineDiscountLabel } from '@/utils/line-discount';
import React, { useState } from 'react';
import { Textarea } from '@/components/ui/textarea';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { PurchaseInvoice } from './types';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { formatTransactionMoney } from '@/utils/transaction-money';
import { getStatusBadgeClasses } from './utils';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Edit, FileText, ArrowLeft, Building2, User, Calendar, Package, MapPin, Download, Trash2, Paperclip } from 'lucide-react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { usePageButtons } from '@/hooks/usePageButtons';
import { useFormFields } from '@/hooks/useFormFields';
import DualCurrencyAmount from '@/components/dual-currency-amount';
import RevertInvoiceDialog from '@/components/revert-invoice-dialog';
import CancelInvoiceDialog from '@/components/cancel-invoice-dialog';
import InvoiceStatusHistory from '@/components/invoice-status-history';
import { displayEmail } from '@/utils/display-email';
import { addressLines } from '@/utils/address-lines';

interface ViewProps {
    invoice: PurchaseInvoice;
    auth: any;
    [key: string]: any;
}

export default function View() {
    const { t } = useTranslation();
    const { invoice, auth, closedThrough, monthClosed, grni, threeWay } = usePage<ViewProps>().props;
    const [overrideReason, setOverrideReason] = useState('');
    const cancellation = (invoice as any).status_history?.find((item: any) => item.action === 'cancelled')?.metadata;
    // Vendors without portal access have a hidden login email; show the contact email instead.
    const vendorEmail = displayEmail(invoice.vendor_details?.contact_person_email, invoice.vendor?.email);
    const billingLines = addressLines(invoice.vendor_details?.billing_address);
    const shippingLines = addressLines(invoice.vendor_details?.shipping_address);

    // Multi-currency: line and summary amounts are in the invoice currency (e.g. USD);
    // Balance Due is shown in the company's base currency at the invoice's exchange rate.
    const isForeignInvoice = Boolean(invoice.base_currency_code) && Boolean(invoice.currency_code) && invoice.currency_code !== invoice.base_currency_code;
    const money = (value: number | string) => isForeignInvoice ? formatTransactionMoney(value, invoice.currency_code!) : formatCurrency(value);
    const balanceDue = isForeignInvoice
        ? formatTransactionMoney(Number(invoice.balance_amount) * (Number(invoice.exchange_rate) || 1), invoice.base_currency_code!)
        : formatCurrency(invoice.balance_amount);

    useFlashMessages();

    const customFields = useFormFields('getCustomFields', { ...invoice, module: 'General', sub_module: 'Purchase Invoice', id: invoice.id }, () => {}, {}, 'view', t);

    const signatureStatusButtons = usePageButtons('signatureViewBtn', {
        invoice: invoice,
        invoiceType: 'purchase'
    });


    const downloadPDF = () => {
        const printUrl = route('purchase-invoices.print', invoice.id) + '?download=pdf';
        window.open(printUrl, '_blank');
    };



    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Purchase Invoice'), url: route('purchase-invoices.index')},
                {label: t('Purchase Invoice Details')}
            ]}
            pageTitle={`${t('Purchase Invoice')} #${invoice.invoice_number}`}

        >
            <Head title={`${t('Purchase Invoice')} #${invoice.invoice_number}`} />

            <div className="space-y-6">
                {/* Invoice Header */}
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

                        <div className={`grid grid-cols-1 gap-6 ${shippingLines.length > 0 ? 'md:grid-cols-3' : 'md:grid-cols-2'}`}>
                            <div>
                                <h3 className="font-semibold mb-2">{t('VENDOR')}</h3>
                                <div className="text-sm space-y-1">
                                    <div className="font-medium">
                                        {invoice.vendor_details?.company_name || invoice.vendor?.name || '-'}
                                    </div>
                                    {(invoice.vendor_details?.contact_person_name || invoice.vendor?.name) && (
                                        <div className="text-muted-foreground">
                                            {t('Contact Person')}: {invoice.vendor_details?.contact_person_name || invoice.vendor?.name}
                                        </div>
                                    )}
                                    {vendorEmail && <div className="text-muted-foreground">{vendorEmail}</div>}
                                </div>
                                {billingLines.length > 0 && (
                                    <div className="mt-3">
                                        <div className="font-medium text-sm mb-1">{t('Billing Address')}</div>
                                        <div className="text-sm text-muted-foreground space-y-1">
                                            {billingLines.map((line, index) => <div key={index}>{line}</div>)}
                                        </div>
                                    </div>
                                )}
                            </div>

                            {shippingLines.length > 0 && (
                                <div>
                                    <h3 className="font-semibold mb-2">{t('SHIPPING ADDRESS')}</h3>
                                    <div className="text-sm text-muted-foreground space-y-1">
                                        {shippingLines.map((line, index) => <div key={index}>{line}</div>)}
                                    </div>
                                </div>
                            )}

                            <div>
                                <h3 className="font-semibold mb-2">{t('DETAILS')}</h3>
                                <div className="space-y-2 text-sm">
                                    <div className="grid grid-cols-[minmax(7rem,auto)_1fr] gap-4">
                                        <span className="text-muted-foreground">{t('Invoice Date')}</span>
                                        <span className="text-right">{formatDate(invoice.invoice_date)}</span>
                                    </div>
                                    <div className="grid grid-cols-[minmax(7rem,auto)_1fr] gap-4">
                                        <span className="text-muted-foreground">{t('Due Date')}</span>
                                        <span className={`text-right ${new Date(invoice.due_date) < new Date() ? 'text-red-600 dark:text-red-300' : ''}`}>
                                            {formatDate(invoice.due_date)}
                                        </span>
                                    </div>
                                    {cancellation && (
                                        <div className="grid grid-cols-[minmax(7rem,auto)_1fr] gap-4">
                                            <span className="text-muted-foreground">{t('Cancelled with Debit Note')}</span>
                                            {auth.user?.permissions?.includes('view-debit-notes')
                                                ? <button type="button" className="text-right font-medium text-blue-600 hover:underline dark:text-blue-300" onClick={() => router.get(route('account.debit-notes.show', cancellation.debit_note_id))}>{cancellation.debit_note_number}</button>
                                                : <span className="text-right">{cancellation.debit_note_number}</span>}
                                        </div>
                                    )}
                                    <div className="grid grid-cols-[minmax(7rem,auto)_1fr] gap-4">
                                        <span className="text-muted-foreground">{t('Warehouse')}</span>
                                        <span className="text-right">{invoice.warehouse?.name || '-'}</span>
                                    </div>
                                    {invoice.payment_terms && (
                                        <div className="border-t pt-2">
                                            <div className="mb-1 text-muted-foreground">{t('Terms')}</div>
                                            <p className="whitespace-pre-wrap break-words leading-6">{invoice.payment_terms}</p>
                                        </div>
                                    )}
                                    {invoice.cost_centre && <div className="grid grid-cols-[minmax(7rem,auto)_1fr] gap-4"><span className="text-muted-foreground">{t('Cost Centre')}</span><span className="text-right">{invoice.cost_centre.code} - {invoice.cost_centre.name}</span></div>}
                                </div>
                                <div className="mt-5 rounded bg-blue-50 dark:bg-blue-950/40 p-4">
                                    <div className="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                                        <div className="flex flex-wrap gap-2">
                                            {auth.user?.permissions?.includes('download-purchase-invoices') && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={downloadPDF}
                                                >
                                                    <Download className="h-4 w-4 mr-2" />
                                                    {t('Download PDF')}
                                                </Button>
                                            )}
                                            {invoice.status === 'draft' && auth.user?.permissions?.includes('post-purchase-invoices') && (
                                                <TooltipProvider>
                                                    <Tooltip delayDuration={0}>
                                                        <TooltipTrigger asChild>
                                                            <Button
                                                                size="sm"
                                                                onClick={() => router.post(route('purchase-invoices.post', invoice.id), {}, {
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
                                            {invoice.status === 'posted' && auth.user?.permissions?.includes('revert-purchase-invoices-to-draft') && (
                                                monthClosed
                                                    ? <CancelInvoiceDialog routeName="purchase-invoices.cancel" invoiceId={invoice.id} closedThrough={closedThrough} document="bill" />
                                                    : <RevertInvoiceDialog routeName="purchase-invoices.revert-to-draft" invoiceId={invoice.id} />
                                            )}
                                        </div>
                                        <div className="shrink-0 whitespace-nowrap text-left xl:text-right">
                                            <div className="text-xl font-bold text-blue-600 dark:text-blue-300" dir="ltr">{balanceDue}</div>
                                            <div className="text-sm text-muted-foreground">{t('Balance Due')}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {(invoice.supplier_invoice_number || invoice.purchase_order_number) && (
                            <div className="mt-4 grid gap-3 border-t pt-4 sm:grid-cols-2">
                                {invoice.supplier_invoice_number && <div><span className="text-sm font-medium">{t('Supplier Invoice Number')}:</span> <span className="text-sm text-muted-foreground">{invoice.supplier_invoice_number}</span></div>}
                                {invoice.purchase_order_number && <div><span className="text-sm font-medium">{t('Purchase Order Number')}:</span> <span className="text-sm text-muted-foreground">{invoice.purchase_order_number}</span></div>}
                            </div>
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

                {grni && <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">{grni.preview ? t('Goods received preview') : t('Goods received on this bill')}</CardTitle>
                        <p className="text-sm text-muted-foreground">{grni.preview ? t('These quantities were already received into stock, so posting this bill does not add them to stock again. The bill journal posts the value as usual.') : t('These quantities were already received into stock, so the bill did not add them again.')}</p>
                    </CardHeader>
                    <CardContent>
                        <table className="w-full text-sm"><thead><tr className="text-muted-foreground"><th className="pb-2 text-start font-medium">{t('Item')}</th><th className="pb-2 text-end font-medium">{t('Quantity')}</th><th className="pb-2 text-start font-medium">{t('Receipt')}</th></tr></thead>
                            <tbody>{grni.rows.map((r: any, i: number) => <tr key={i} className="border-t"><td className="py-2">{r.item}</td><td className="py-2 text-end">{r.quantity}</td><td className="py-2">{r.receipt || '-'}</td></tr>)}</tbody>
                        </table>
                    </CardContent>
                </Card>}

                {threeWay && <Card>
                    <CardHeader>
                        <CardTitle className="text-lg">{t('Three-way match')}{threeWay.to_check && <span className="ms-2 rounded-full bg-amber-50 dark:bg-amber-950/40 px-2 py-1 text-xs font-medium text-amber-700 dark:text-amber-300">{t('To check')}</span>}</CardTitle>
                        <p className="text-sm text-muted-foreground">{threeWay.exceptions === 0
                            ? t('Every order line on this bill matches the order and the goods received.')
                            : threeWay.blocking ? t('Blocking is on: this bill posts only with an override and a reason.') : t('Warning only: these differences do not stop posting.')}</p>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {threeWay.vendor_bill_before_receipt && <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">{t('This vendor may bill goods before they are received.')}</p>}
                        {threeWay.goods_control === 'received' && <p className="text-xs text-muted-foreground">{t('Goods lines can be billed only up to the quantity received and not yet billed, and never above the ordered quantity.')}</p>}
                        <table className="w-full text-sm"><thead><tr className="text-muted-foreground"><th className="pb-2 text-start font-medium">{t('Item')}</th><th className="pb-2 text-start font-medium">{t('Purchase Order')}</th><th className="pb-2 text-end font-medium">{t('Ordered')}</th><th className="pb-2 text-end font-medium">{t('Received')}</th><th className="pb-2 text-end font-medium">{t('Billed to date')}</th><th className="pb-2 text-end font-medium">{t('Order price')}</th><th className="pb-2 text-end font-medium">{t('Bill price')}</th><th className="pb-2 text-start font-medium">{t('Result')}</th></tr></thead>
                            <tbody>{threeWay.lines.map((l: any, i: number) => <tr key={i} className={`border-t ${l.states[0] === 'matched' ? '' : 'bg-amber-50 dark:bg-amber-950/40'}`}><td className="py-2">{l.item}</td><td className="py-2">{l.po || '-'}</td><td className="py-2 text-end">{l.ordered ?? '-'}</td><td className="py-2 text-end">{l.received ?? '-'}</td><td className="py-2 text-end">{l.billed_to_date}</td><td className="py-2 text-end">{l.order_price ?? '-'}</td><td className="py-2 text-end">{l.bill_price}</td><td className="py-2">{l.labels.join(', ')}</td></tr>)}</tbody>
                        </table>
                        <p className="text-xs text-muted-foreground">{t('Tolerance: quantity {{qty}}%, price {{price}}%.', { qty: threeWay.tolerances.qty, price: threeWay.tolerances.price })}</p>
                        {threeWay.blocked && auth.user?.permissions?.includes('post-purchase-invoices') && (threeWay.can_override
                            ? <div className="space-y-2 rounded-md border border-amber-300 p-3">
                                <Textarea rows={2} placeholder={t('Reason for posting although it does not match')} value={overrideReason} onChange={e => setOverrideReason(e.target.value)} />
                                <Button size="sm" variant="destructive" disabled={!overrideReason.trim()} onClick={() => router.post(route('purchase-invoices.post', invoice.id), { three_way_override_reason: overrideReason }, { onSuccess: () => router.reload() })}>{t('Post with override')}</Button>
                            </div>
                            : <p className="text-sm text-red-600 dark:text-red-300">{t('Posting is blocked. Ask someone allowed to override the three-way match.')}</p>)}
                    </CardContent>
                </Card>}

                {/* Supporting Documents */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-lg">
                            <Paperclip className="h-5 w-5" />
                            {t('Supporting Documents')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {invoice.attachments && invoice.attachments.length > 0 ? (
                            <div className="space-y-3">
                                {invoice.attachments.map((attachment) => (
                                    <div key={attachment.id} className="flex flex-col gap-3 rounded-md border p-3 sm:flex-row sm:items-center sm:justify-between">
                                        <div className="min-w-0">
                                            <div className="truncate font-medium">{attachment.file_name}</div>
                                            <div className="text-sm text-muted-foreground">
                                                {attachment.formatted_size || '-'}
                                                {attachment.uploader?.name ? ` • ${t('Uploaded by')} ${attachment.uploader.name}` : ''}
                                            </div>
                                        </div>
                                        <div className="flex gap-2">
                                            <Button variant="outline" size="sm" asChild>
                                                <a href={attachment.download_url} target="_blank" rel="noreferrer">
                                                    <Download className="mr-2 h-4 w-4" />
                                                    {t('Download')}
                                                </a>
                                            </Button>
                                            {invoice.status === 'draft' && auth.user?.permissions?.includes('edit-purchase-invoices') && (
                                                <Button
                                                    variant="destructive"
                                                    size="sm"
                                                    onClick={() => {
                                                        if (confirm(t('Delete this attachment?'))) {
                                                            router.delete(route('purchase-invoices.attachments.destroy', [invoice.id, attachment.id]), {
                                                                preserveScroll: true,
                                                            });
                                                        }
                                                    }}
                                                >
                                                    <Trash2 className="mr-2 h-4 w-4" />
                                                    {t('Delete')}
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="rounded-md border border-dashed p-6 text-center text-muted-foreground">
                                {t('No supporting documents attached.')}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Invoice Items */}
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
                                        <th className="px-4 py-3 text-left text-sm font-semibold">{t('Item Type (Product / Service / Part)')}</th>
                                        <th className="px-4 py-3 text-left text-sm font-semibold">{t('Account')}</th>
                                        <th className="px-4 py-3 text-left text-sm font-semibold">{t('Cost Centre')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Qty')}</th>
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
                                                {item.product?.sku && (
                                                    <div className="text-sm text-muted-foreground">SKU: {item.product.sku}</div>
                                                )}
                                                {item.description && (
                                                    <div className="mt-1 whitespace-pre-wrap text-sm text-muted-foreground">{item.description}</div>
                                                )}
                                                {item.project && <div className="text-xs text-muted-foreground">{t('Project')}: {item.project.code}</div>}
                                            </td>
                                            <td className="px-4 py-4 text-sm">
                                                {item.account ? `${item.account.account_code} - ${item.account.account_name}` : <span className="text-muted-foreground">{t('Inventory (default)')}</span>}
                                            </td>
                                            <td className="px-4 py-4 text-sm">{item.cost_centre ? `${item.cost_centre.code} - ${item.cost_centre.name}` : '-'}</td>
                                            <td className="px-4 py-4 text-right">{Number(item.quantity)}</td>
                                            <td className="px-4 py-4 text-right">{money(item.unit_price)}</td>
                                            <td className="px-4 py-4 text-right">
                                                {lineDiscountLabel(item, money) ?? '-'}
                                            </td>
                                            <td className="px-4 py-4 text-right">
                                                {item.taxes && item.taxes.length > 0 ? (
                                                    <div>
                                                        {item.taxes.map((tax, taxIndex) => (
                                                            <div key={taxIndex} className="text-sm">{tax.tax_name} ({tax.tax_rate}%)</div>
                                                        ))}
                                                        <div className="text-sm text-muted-foreground">
                                                            {money(item.tax_amount)}
                                                        </div>
                                                    </div>
                                                ) : item.tax_percentage > 0 ? (
                                                    <div>
                                                        <div>{item.tax_percentage}%</div>
                                                        <div className="text-sm text-muted-foreground">
                                                            {money(item.tax_amount)}
                                                        </div>
                                                    </div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-4 text-right font-semibold">
                                                {money(item.total_amount)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {/* Invoice Summary */}
                        <div className="mt-6 flex justify-end">
                            <div className="w-80 space-y-3">
                                <div className="flex justify-between text-sm">
                                    <span className="text-muted-foreground">{t('Subtotal')}</span>
                                    <span className="font-medium">{money(invoice.subtotal)}</span>
                                </div>
                                {invoice.discount_amount > 0 && (
                                    <div className="flex justify-between text-sm">
                                        <span className="text-muted-foreground">{t('Discount')}</span>
                                        <span className="font-medium text-red-600 dark:text-red-300">-{money(invoice.discount_amount)}</span>
                                    </div>
                                )}
                                {invoice.tax_amount > 0 && (
                                    <div className="flex justify-between text-sm">
                                        <span className="text-muted-foreground">{t('Tax')}</span>
                                        <span className="font-medium">{money(invoice.tax_amount)}</span>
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
                                        <span className="font-medium text-green-600 dark:text-green-300">{money(invoice.paid_amount)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between">
                                    <span className="font-semibold">{t('Balance Due')}</span>
                                    <span className="font-bold text-lg">{balanceDue}</span>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
                <InvoiceStatusHistory items={(invoice as any).status_history} />
            </div>
        </AuthenticatedLayout>
    );
}
