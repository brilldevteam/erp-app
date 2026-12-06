import React from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { SalesInvoice } from './types';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { getStatusBadgeClasses } from './utils';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { FileText, Download, ArrowLeft } from 'lucide-react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { usePageButtons } from '@/hooks/usePageButtons';
import { useFormFields } from '@/hooks/useFormFields';

interface ViewProps {
    invoice: SalesInvoice;
    auth: any;
    [key: string]: any;
}

export default function View() {
    const { t } = useTranslation();
    const { invoice, auth } = usePage<ViewProps>().props;

    useFlashMessages();
    const pageButtons = usePageButtons('zatcaQRCodeBtn', invoice);

    const customFields = useFormFields('getCustomFields', { ...invoice, module: 'General', sub_module: 'Sales Invoice', id: invoice.id }, () => {}, {}, 'view', t);

    const commissionFields = useFormFields('commissionPlanBtn', invoice, () => {}, {}, 'view');

    const signatureStatusButtons = usePageButtons('signatureViewBtn', {
        invoice: invoice,
        invoiceType: 'sales'
    });

    const downloadPDF = () => {
        const printUrl = route('sales-invoices.print', invoice.id) + '?download=pdf';
        window.open(printUrl, '_blank');
    };

    const isOverdue = new Date(invoice.due_date) < new Date();
    const billing = invoice.customer_details?.billing_address;
    const shipping = invoice.customer_details?.shipping_address;
    const hasAddress = !!(billing || shipping);

    const renderAddress = (addr: typeof billing) => {
        if (!addr) return null;
        const line2 = [addr.address_line_1, addr.address_line_2, addr.city].filter(Boolean).join(', ');
        const line3 = [addr.state, addr.country, addr.zip_code].filter(Boolean).join(', ');
        return (
            <div className="text-sm text-muted-foreground space-y-0.5">
                {addr.name && <div className="font-medium text-gray-700">{addr.name}</div>}
                {line2 && <div>{line2}</div>}
                {line3 && <div>{line3}</div>}
            </div>
        );
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Sales Invoice'), url: route('sales-invoices.index') },
                { label: t('Sales Invoice Details') }
            ]}
            pageTitle={`${t('Sales Invoice')} #${invoice.invoice_number}`}
            pageActions={
                <Button variant="outline" size="sm" onClick={() => router.visit(route('sales-invoices.index'))}>
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={`${t('Sales Invoice')} #${invoice.invoice_number}`} />

            <div className="space-y-4">
                {/* Main info card */}
                <Card>
                    <CardContent className="p-5">
                        <div className={`grid grid-cols-1 gap-5 ${hasAddress ? 'lg:grid-cols-3' : 'lg:grid-cols-2'}`}>

                            {/* Left: Invoice & Customer details */}
                            <div className="border rounded-lg p-2 space-y-2 text-sm">
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Invoice #')}</span>
                                        <span className="font-medium">{invoice.invoice_number}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Status')}</span>
                                        <span className={getStatusBadgeClasses(invoice.status)}>
                                            {t(invoice.status.charAt(0).toUpperCase() + invoice.status.slice(1))}
                                        </span>
                                    </div>
                                </div>
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Customer')}</span>
                                        <span className="font-medium">{invoice.customer?.name}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Email')}</span>
                                        <span>{invoice.customer?.email}</span>
                                    </div>
                                </div>
                                {(invoice.type === 'product' && invoice.warehouse || invoice.payment_terms) && (
                                    <div className="rounded p-2 space-y-1.5">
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
                                    </div>
                                )}
                                {invoice.notes && (
                                    <div className="bg-gray-50 rounded p-2 text-sm">
                                        <span className="font-medium">{t('Notes')}: </span>
                                        <span className="text-muted-foreground">{invoice.notes}</span>
                                    </div>
                                )}
                            </div>

                            {/* Address box */}
                            {hasAddress && (
                                <div className="border rounded-lg p-2 space-y-2 text-sm h-full">
                                    {billing && (
                                        <div className="rounded p-2 space-y-1">
                                            <p className="text-xs font-semibold text-gray-400 uppercase tracking-wide border-b pb-1 mb-2">{t('Billing Address')}</p>
                                            {renderAddress(billing)}
                                        </div>
                                    )}
                                    {shipping && (
                                        <div className="rounded p-2 space-y-1">
                                            <p className="text-xs font-semibold text-gray-400 uppercase tracking-wide border-b pb-1 mb-2">{t('Shipping Address')}</p>
                                            {renderAddress(shipping)}
                                        </div>
                                    )}
                                </div>
                            )}

                            {/* Right: Dates, Amounts & Actions */}
                            <div className="border rounded-lg p-2 space-y-2 text-sm">
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Invoice Date')}</span>
                                        <span className="font-medium text-gray-700">{formatDate(invoice.invoice_date)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Due Date')}</span>
                                        <span className={isOverdue ? 'text-red-600 font-medium' : 'font-medium text-gray-700'}>{formatDate(invoice.due_date)}</span>
                                    </div>
                                </div>
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Subtotal')}</span>
                                        <span className="font-medium text-gray-700">{formatCurrency(invoice.subtotal)}</span>
                                    </div>
                                    {invoice.discount_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Discount')}</span>
                                            <span className="font-medium text-green-600">-{formatCurrency(invoice.discount_amount)}</span>
                                        </div>
                                    )}
                                    {invoice.tax_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Tax')}</span>
                                            <span className="font-medium text-gray-700">{formatCurrency(invoice.tax_amount)}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between border-t pt-1.5">
                                        <span className="font-semibold text-gray-900">{t('Total')}</span>
                                        <span className="font-bold text-lg text-gray-900">{formatCurrency(invoice.total_amount)}</span>
                                    </div>
                                    {invoice.paid_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Paid Amount')}</span>
                                            <span className="font-medium text-green-600">{formatCurrency(invoice.paid_amount)}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between">
                                        <span className="font-semibold text-gray-900">{t('Balance Due')}</span>
                                        <span className="font-bold text-gray-900">{formatCurrency(invoice.balance_amount)}</span>
                                    </div>
                                </div>
                                <div className="rounded p-2 flex flex-wrap gap-2 justify-end">
                                    {auth.user?.permissions?.includes('print-sales-invoices') && (
                                        <Button variant="outline" size="sm" onClick={downloadPDF}>
                                            <Download className="h-4 w-4" />
                                            {t('Download PDF')}
                                        </Button>
                                    )}
                                    {invoice.status === 'draft' && auth.user?.permissions?.includes('post-sales-invoices') && (
                                        <TooltipProvider>
                                            <Tooltip delayDuration={0}>
                                                <TooltipTrigger asChild>
                                                    <Button
                                                        size="sm"
                                                        onClick={() => router.post(route('sales-invoices.post', invoice.id), {}, { onSuccess: () => router.reload() })}
                                                    >
                                                        <FileText className="h-4 w-4" />
                                                        {t('Post Invoice')}
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent>
                                                    <p>{t('Post invoice to finalize and create journal entries')}</p>
                                                </TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    )}
                                </div>

                                {/* ZATCA QR Code buttons */}
                                {pageButtons.length > 0 && (
                                    <div className="rounded p-2">
                                        {pageButtons.map((button, index) => (
                                            <div key={`${button.id}-${index}`}>{button.component}</div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Signature Status */}
                        {signatureStatusButtons.length > 0 && (
                            <div className="mt-4 pt-4 border-t">
                                {signatureStatusButtons.map((button) => (
                                    <div key={button.id}>{button.component}</div>
                                ))}
                            </div>
                        )}

                        {/* Custom Fields */}
                        {customFields.length > 0 && (
                            <div className="mt-4 pt-4 border-t grid grid-cols-1 md:grid-cols-2 gap-3">
                                {customFields.map((field, index) => (
                                    <div key={index}>
                                        <label className="text-xs font-semibold text-gray-400 uppercase tracking-wide">{(field as any).name || (field as any).label || 'Custom Field'}</label>
                                        <div className="text-sm text-muted-foreground mt-0.5">{field.component}</div>
                                    </div>
                                ))}
                            </div>
                        )}

                        {/* Commission Plan Fields */}
                        {commissionFields.length > 0 && (
                            <div className="mt-4 pt-4 border-t">
                                {commissionFields.map((field) => (
                                    <div key={field.id}>{field.component}</div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Items card */}
                <Card>
                    <CardContent className="p-0">
                        <div className="px-5 py-3 border-b">
                            <h3 className="text-sm font-semibold">{t('Invoice Items')}</h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-gray-50/60 dark:bg-slate-700 dark:border-slate-600">
                                        <th className="px-4 py-2.5 text-left font-semibold text-gray-600 dark:text-gray-200">{t('Product')}</th>
                                        {invoice.type === 'product' && (
                                            <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-200">{t('Qty')}</th>
                                        )}
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-200">{t('Unit Price')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-200">{t('Discount')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-200">{t('Tax')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-200">{t('Total')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {invoice.items?.map((item, index) => (
                                        <tr key={index} className="hover:bg-gray-50/50 dark:hover:bg-slate-600">
                                            <td className="px-4 py-2.5">
                                                <div className="font-medium">{item.product?.name}</div>
                                                {item.product?.sku && <div className="text-xs text-muted-foreground">SKU: {item.product.sku}</div>}
                                                {item.product?.description && <div className="text-xs text-muted-foreground mt-0.5">{item.product.description}</div>}
                                            </td>
                                            {invoice.type === 'product' && (
                                                <td className="px-4 py-2.5 text-right">{item.quantity}</td>
                                            )}
                                            <td className="px-4 py-2.5 text-right">{formatCurrency(item.unit_price)}</td>
                                            <td className="px-4 py-2.5 text-right">
                                                {item.discount_percentage > 0 ? (
                                                    <div>
                                                        <div>{item.discount_percentage}%</div>
                                                        <div className="text-xs text-muted-foreground">-{formatCurrency(item.discount_amount)}</div>
                                                    </div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-2.5 text-right">
                                                {item.taxes && item.taxes.length > 0 ? (
                                                    <div>
                                                        {item.taxes.map((tax, taxIndex) => (
                                                            <div key={taxIndex} className="text-xs">{tax.tax_name} ({tax.tax_rate}%)</div>
                                                        ))}
                                                        <div className="text-xs text-muted-foreground">{formatCurrency(item.tax_amount)}</div>
                                                    </div>
                                                ) : item.tax_percentage > 0 ? (
                                                    <div>
                                                        <div>{item.tax_percentage}%</div>
                                                        <div className="text-xs text-muted-foreground">{formatCurrency(item.tax_amount)}</div>
                                                    </div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-2.5 text-right font-semibold">{formatCurrency(item.total_amount)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex justify-end px-5 py-4 border-t">
                            <div className="w-64 space-y-1.5 text-sm">
                                <div className="flex justify-between text-muted-foreground">
                                    <span>{t('Subtotal')}</span>
                                    <span className="font-medium text-gray-700">{formatCurrency(invoice.subtotal)}</span>
                                </div>
                                {invoice.discount_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Discount')}</span>
                                        <span className="font-medium text-red-600">-{formatCurrency(invoice.discount_amount)}</span>
                                    </div>
                                )}
                                {invoice.tax_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Tax')}</span>
                                        <span className="font-medium text-gray-700">{formatCurrency(invoice.tax_amount)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between border-t pt-2">
                                    <span className="font-semibold text-gray-900">{t('Total Amount')}</span>
                                    <span className="font-bold text-base text-gray-900">{formatCurrency(invoice.total_amount)}</span>
                                </div>
                                {invoice.paid_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Paid Amount')}</span>
                                        <span className="font-medium text-green-600">{formatCurrency(invoice.paid_amount)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between border-t pt-2">
                                    <span className="font-semibold text-gray-900">{t('Balance Due')}</span>
                                    <span className="font-bold text-base text-gray-900">{formatCurrency(invoice.balance_amount)}</span>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
