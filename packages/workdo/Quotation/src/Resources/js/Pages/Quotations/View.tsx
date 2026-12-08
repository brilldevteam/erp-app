import React from 'react';
import { lineDiscountLabel } from '@/utils/line-discount';
import { AddressDisplay } from '@/components/address-display';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Quotation } from './types';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { getStatusBadgeClasses } from './utils';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Download, RefreshCw, ArrowLeft, FileSearch, Receipt } from 'lucide-react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { useFormFields } from '@/hooks/useFormFields';
import { usePageButtons } from '@/hooks/usePageButtons';

interface ViewProps {
    quotation: Quotation;
    auth: any;
    [key: string]: any;
}

export default function View() {
    const { t } = useTranslation();
    const { quotation, auth } = usePage<ViewProps>().props;

    const customFields = useFormFields('getCustomFields', { ...quotation, module: 'Quotation', sub_module: 'Quotation', id: quotation.id }, () => { }, {}, 'view', t);
    const signatureStatusButtons = usePageButtons('signatureViewBtn', { invoice: quotation, invoiceType: 'quotation' });

    useFlashMessages();

    const isOverdue = !quotation.converted_to_invoice && ['draft', 'sent', 'expired'].includes(quotation.status)
        && String(quotation.due_date).slice(0, 10) < new Date().toLocaleDateString('en-CA');
    const billing = quotation.customer_details?.billing_address;
    const shipping = quotation.customer_details?.shipping_address;
    const hasAddress = !!(billing || shipping);

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Quotations'), url: route('quotations.index') },
                { label: t('Quotation Details') }
            ]}
            pageTitle={`${t('Quotation')} #${quotation.quotation_number}`}
            pageActions={
                <Button variant="outline" size="sm" onClick={() => router.visit(route('quotations.index'))}>
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={`${t('Quotation')} #${quotation.quotation_number}`} />

            <div className="space-y-4">
                {/* Main info card */}
                <Card>
                    <CardContent className="p-5">
                        <div className={`grid grid-cols-1 gap-5 ${hasAddress ? 'lg:grid-cols-3' : 'lg:grid-cols-2'}`}>

                            {/* Left: All details */}
                            <div className="border border-border rounded-lg p-2 space-y-2 text-sm bg-card">
                                {/* Group 1: Quotation & Status */}
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Quotation #')}</span>
                                        <span className="font-medium text-foreground flex items-center gap-1.5">
                                            {quotation.quotation_number}
                                            {quotation.revision_number > 1 && (
                                                <span className="text-[10px] bg-blue-100 dark:bg-blue-900/50 text-blue-800 dark:text-blue-300 px-1.5 py-0.5 rounded-full font-medium">v{quotation.revision_number}</span>
                                            )}
                                        </span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Status')}</span>
                                        <span className={getStatusBadgeClasses(quotation.converted_to_invoice ? 'converted' : quotation.status)}>
                                            {quotation.converted_to_invoice ? t('Converted') : t(quotation.status.charAt(0).toUpperCase() + quotation.status.slice(1))}
                                        </span>
                                    </div>
                                </div>
                                {/* Group 2: Customer & Email */}
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Customer')}</span>
                                        <span className="font-medium text-foreground">{quotation.customer_details?.company_name || quotation.customer?.name || '-'}</span>
                                    </div>
                                    {quotation.customer_details?.contact_person_email && (
                                        <div className="flex justify-between gap-3">
                                            <span className="text-muted-foreground">{t('Email')}</span>
                                            <span className="min-w-0 break-all text-end text-foreground">{quotation.customer_details.contact_person_email}</span>
                                        </div>
                                    )}
                                </div>
                                {/* Group 3: Warehouse, Terms, Revision of */}
                                {(quotation.warehouse?.name || quotation.payment_terms || quotation.parent_quotation_id) && (
                                    <div className="rounded p-2 space-y-1.5">
                                        {quotation.warehouse?.name && (
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">{t('Warehouse')}</span>
                                                <span className="text-foreground">{quotation.warehouse.name}</span>
                                            </div>
                                        )}
                                        {quotation.payment_terms && (
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">{t('Terms')}</span>
                                                <span className="text-foreground">{quotation.payment_terms}</span>
                                            </div>
                                        )}
                                        {quotation.parent_quotation_id && (
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">{t('Revision of')}</span>
                                                <span className="text-foreground">#{quotation.parent_quotation?.quotation_number}</span>
                                            </div>
                                        )}
                                    </div>
                                )}
                                {/* Notes */}
                                {quotation.notes && (
                                    <div className="bg-muted rounded p-2 text-sm">
                                        <span className="font-medium text-foreground">{t('Notes')}: </span>
                                        <span className="text-muted-foreground">{quotation.notes}</span>
                                    </div>
                                )}
                            </div>

                            {/* Address box */}
                            {hasAddress && (
                                <div className="border border-border rounded-lg p-2 space-y-2 text-sm h-full bg-card">
                                    {billing && (
                                        <div className="rounded p-2 space-y-1">
                                            <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wide border-b border-border pb-1 mb-2">{t('Billing Address')}</p>
                                            <AddressDisplay address={billing} className="space-y-0.5 text-sm text-muted-foreground" />
                                        </div>
                                    )}
                                    {shipping && (
                                        <div className="rounded p-2 space-y-1">
                                            <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wide border-b border-border pb-1 mb-2">{t('Shipping Address')}</p>
                                            <AddressDisplay address={shipping} className="space-y-0.5 text-sm text-muted-foreground" />
                                        </div>
                                    )}
                                </div>
                            )}

                            {/* Right: Totals + actions */}
                            <div className="border border-border rounded-lg p-2 space-y-2 text-sm bg-card">
                                {/* Group 1: Dates */}
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Issue Date')}</span>
                                        <span className="font-medium text-foreground">{formatDate(quotation.quotation_date)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Due Date')}</span>
                                        <span className={isOverdue ? 'text-red-600 dark:text-red-400 font-medium' : 'font-medium text-foreground'}>{formatDate(quotation.due_date)}</span>
                                    </div>
                                </div>
                                {/* Group 2: Amounts */}
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Subtotal')}</span>
                                        <span className="font-medium text-foreground">{formatCurrency(quotation.subtotal)}</span>
                                    </div>
                                    {quotation.discount_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Discount')}</span>
                                            <span className="font-medium text-red-600 dark:text-red-400">-{formatCurrency(quotation.discount_amount)}</span>
                                        </div>
                                    )}
                                    {quotation.tax_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Tax')}</span>
                                            <span className="font-medium text-foreground">{formatCurrency(quotation.tax_amount)}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between border-t border-border pt-1.5">
                                        <span className="font-semibold text-foreground">{t('Total')}</span>
                                        <span className="font-bold text-lg text-foreground">{formatCurrency(quotation.total_amount)}</span>
                                    </div>
                                </div>
                                {/* Group 3: Actions */}
                                <div className="rounded p-2 flex flex-wrap gap-2 justify-end">
                                    {auth.user?.permissions?.includes('print-quotations') && (
                                        <Button variant="outline" size="sm" onClick={() => window.open(route('quotations.print', quotation.id), '_blank')}>
                                            <FileSearch className="h-4 w-4" />
                                            {t('Preview')}
                                        </Button>
                                    )}
                                    {auth.user?.permissions?.includes('print-quotations') && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => window.open(route('quotations.print', quotation.id) + '?download=pdf', '_blank')}
                                        >
                                            <Download className="h-4 w-4" />
                                            {t('Download PDF')}
                                        </Button>
                                    )}
                                    {quotation.converted_to_invoice && quotation.invoice_id && (
                                        <Button size="sm" onClick={() => router.get(route('sales-invoices.show', quotation.invoice_id))}>
                                            <Receipt className="h-4 w-4" />
                                            {t('View Invoice')}
                                        </Button>
                                    )}
                                    {!quotation.converted_to_invoice
                                        && auth.user?.permissions?.includes('convert-to-invoice-quotations')
                                        && auth.user?.permissions?.includes('create-sales-invoices')
                                        && ['draft', 'sent', 'accepted'].includes(quotation.status) && (
                                        <TooltipProvider>
                                            <Tooltip delayDuration={0}>
                                                <TooltipTrigger asChild>
                                                    <Button size="sm" onClick={() => router.get(route('quotations.convert-to-invoice', quotation.id))}>
                                                        <RefreshCw className="h-4 w-4" />
                                                        {t('Convert to Invoice')}
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent><p>{t('Convert to Invoice')}</p></TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* Custom Fields */}
                        {customFields && customFields.length > 0 && (
                            <div className="mt-4 pt-4 border-t border-border grid grid-cols-1 md:grid-cols-2 gap-3">
                                {customFields.map((field, index) => (
                                    <div key={index}>
                                        <label className="text-xs font-semibold text-muted-foreground uppercase tracking-wide">{field.label}</label>
                                        <div className="text-sm text-foreground mt-0.5">{field.component}</div>
                                    </div>
                                ))}
                            </div>
                        )}

                        {/* Signature */}
                        {signatureStatusButtons.length > 0 && (
                            <div className="mt-4 pt-4 border-t border-border">
                                {signatureStatusButtons.map((button) => (
                                    <div key={button.id}>{button.component}</div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Items card */}
                <Card>
                    <CardContent className="p-0">
                        <div className="px-5 py-3 border-b border-border">
                            <h3 className="text-sm font-semibold text-foreground">{t('Quotation Items')}</h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full text-sm">
                                <thead>
                                    <tr className="border-b border-border bg-muted/50">
                                        <th className="px-4 py-2.5 text-left font-semibold text-muted-foreground">{t('Product')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-muted-foreground">{t('Qty')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-muted-foreground">{t('Unit Price')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-muted-foreground">{t('Discount')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-muted-foreground">{t('Tax')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-muted-foreground">{t('Total')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {quotation.items?.map((item, index) => (
                                        <tr key={index} className="hover:bg-muted/30">
                                            <td className="px-4 py-2.5">
                                                <div className="font-medium text-foreground">{item.product?.name || item.item_name}</div>
                                                {item.product?.sku && <div className="text-xs text-muted-foreground">SKU: {item.product.sku}</div>}
                                                {item.description && <div className="mt-0.5 whitespace-pre-wrap break-words text-xs text-muted-foreground">{item.description}</div>}
                                            </td>
                                            <td className="px-4 py-2.5 text-right text-foreground">{item.quantity}</td>
                                            <td className="px-4 py-2.5 text-right text-foreground">{formatCurrency(item.unit_price)}</td>
                                            <td className="px-4 py-2.5 text-right text-foreground">
                                                {lineDiscountLabel(item) ?? '-'}
                                            </td>
                                            <td className="px-4 py-2.5 text-right text-foreground">
                                                {item.taxes && item.taxes.length > 0 ? (
                                                    <div>
                                                        {item.taxes.map((tax, i) => <div key={i} className="text-xs">{tax.tax_name} ({tax.tax_rate}%)</div>)}
                                                        <div className="text-xs text-muted-foreground">{formatCurrency(item.tax_amount)}</div>
                                                    </div>
                                                ) : item.tax_percentage > 0 ? (
                                                    <div>
                                                        <div>{item.tax_percentage}%</div>
                                                        <div className="text-xs text-muted-foreground">{formatCurrency(item.tax_amount)}</div>
                                                    </div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-2.5 text-right font-semibold text-foreground">{formatCurrency(item.total_amount)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex justify-end px-5 py-4 border-t border-border">
                            <div className="w-64 space-y-1.5 text-sm">
                                <div className="flex justify-between text-muted-foreground">
                                    <span>{t('Subtotal')}</span>
                                    <span className="font-medium text-foreground">{formatCurrency(quotation.subtotal)}</span>
                                </div>
                                {quotation.discount_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Discount')}</span>
                                        <span className="font-medium text-red-600 dark:text-red-400">-{formatCurrency(quotation.discount_amount)}</span>
                                    </div>
                                )}
                                {quotation.tax_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Tax')}</span>
                                        <span className="font-medium text-foreground">{formatCurrency(quotation.tax_amount)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between border-t border-border pt-2">
                                    <span className="font-semibold text-foreground">{t('Total Amount')}</span>
                                    <span className="font-bold text-base text-foreground">{formatCurrency(quotation.total_amount)}</span>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
