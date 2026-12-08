import React from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Retainer } from './types';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { getStatusBadgeClasses } from './utils';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Download, ArrowLeft, RefreshCw, FileText } from 'lucide-react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { useFormFields } from '@/hooks/useFormFields';
import { usePageButtons } from '@/hooks/usePageButtons';

interface ViewProps {
    retainer: Retainer;
    auth: any;
    [key: string]: any;
}

export default function View() {
    const { t } = useTranslation();
    const { retainer, auth } = usePage<ViewProps>().props;

    const customFields = useFormFields('getCustomFields', { ...retainer, module: 'Retainer', sub_module: 'Retainer', id: retainer.id }, () => { }, {}, 'view', t);
    const signatureStatusButtons = usePageButtons('signatureViewBtn', { invoice: retainer, invoiceType: 'retainer' });

    useFlashMessages();

    const isOverdue = new Date(retainer.due_date) < new Date();
    const billing = retainer.customer_details?.billing_address;
    const shipping = retainer.customer_details?.shipping_address;
    const hasAddress = !!(billing || shipping);

    const renderAddress = (addr: typeof billing) => {
        if (!addr) return null;
        const line2 = [addr.address_line_1, addr.address_line_2, addr.city].filter(Boolean).join(', ');
        const line3 = [addr.state, addr.country, addr.zip_code].filter(Boolean).join(', ');
        return (
            <div className="text-sm text-muted-foreground space-y-0.5">
                {addr.name && <div className="font-medium text-foreground">{addr.name}</div>}
                {line2 && <div>{line2}</div>}
                {line3 && <div>{line3}</div>}
            </div>
        );
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Retainer') },
                { label: t('Retainers'), url: route('retainers.index') },
                { label: t('Retainer Details') }
            ]}
            pageTitle={`${t('Retainer')} #${retainer.retainer_number}`}
            pageActions={
                <Button variant="outline" size="sm" onClick={() => router.visit(route('retainers.index'))}>
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={`${t('Retainer')} #${retainer.retainer_number}`} />

            <div className="space-y-4">
                {/* Main info card */}
                <Card>
                    <CardContent className="p-5">
                        <div className={`grid grid-cols-1 gap-5 ${hasAddress ? 'lg:grid-cols-3' : 'lg:grid-cols-2'}`}>

                            {/* Left: Retainer & Customer details */}
                            <div className="border rounded-lg p-2 space-y-2 text-sm">
                                {/* Group 1: Number & Status */}
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Retainer #')}</span>
                                        <span className="font-medium">{retainer.retainer_number}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Status')}</span>
                                        <span className={getStatusBadgeClasses(retainer.status)}>
                                            {t(retainer.status.charAt(0).toUpperCase() + retainer.status.slice(1))}
                                        </span>
                                    </div>
                                </div>
                                {/* Group 2: Customer & Email */}
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Customer')}</span>
                                        <span className="font-medium">{retainer.customer?.name}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Email')}</span>
                                        <span>{retainer.customer?.email}</span>
                                    </div>
                                </div>
                                {/* Group 3: Warehouse & Terms */}
                                {(retainer.warehouse?.name || retainer.payment_terms) && (
                                    <div className="rounded p-2 space-y-1.5">
                                        {retainer.warehouse?.name && (
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">{t('Warehouse')}</span>
                                                <span>{retainer.warehouse.name}</span>
                                            </div>
                                        )}
                                        {retainer.payment_terms && (
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">{t('Terms')}</span>
                                                <span>{retainer.payment_terms}</span>
                                            </div>
                                        )}
                                    </div>
                                )}
                                {/* Notes */}
                                {retainer.notes && (
                                    <div className="bg-muted rounded p-2 text-sm">
                                        <span className="font-medium">{t('Notes')}: </span>
                                        <span className="text-muted-foreground">{retainer.notes}</span>
                                    </div>
                                )}
                            </div>

                            {/* Address box */}
                            {hasAddress && (
                                <div className="border rounded-lg p-2 space-y-2 text-sm h-full">
                                    {billing && (
                                        <div className="rounded p-2 space-y-1">
                                            <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wide border-b pb-1 mb-2">{t('Billing Address')}</p>
                                            {renderAddress(billing)}
                                        </div>
                                    )}
                                    {shipping && (
                                        <div className="rounded p-2 space-y-1">
                                            <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wide border-b pb-1 mb-2">{t('Shipping Address')}</p>
                                            {renderAddress(shipping)}
                                        </div>
                                    )}
                                </div>
                            )}

                            {/* Right: Dates, Amounts & Actions */}
                            <div className="border rounded-lg p-2 space-y-2 text-sm">
                                {/* Group 1: Dates */}
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Retainer Date')}</span>
                                        <span className="font-medium text-foreground">{formatDate(retainer.retainer_date)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Due Date')}</span>
                                        <span className={isOverdue ? 'text-red-600 font-medium' : 'font-medium text-foreground'}>{formatDate(retainer.due_date)}</span>
                                    </div>
                                </div>
                                {/* Group 2: Amounts */}
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Subtotal')}</span>
                                        <span className="font-medium text-foreground">{formatCurrency(retainer.subtotal)}</span>
                                    </div>
                                    {retainer.discount_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Discount')}</span>
                                            <span className="font-medium text-red-600">-{formatCurrency(retainer.discount_amount)}</span>
                                        </div>
                                    )}
                                    {retainer.tax_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Tax')}</span>
                                            <span className="font-medium text-foreground">{formatCurrency(retainer.tax_amount)}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between border-t pt-1.5">
                                        <span className="font-semibold text-foreground">{t('Total')}</span>
                                        <span className="font-bold text-lg text-foreground">{formatCurrency(retainer.total_amount)}</span>
                                    </div>
                                    {retainer.paid_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Paid Amount')}</span>
                                            <span className="font-medium text-green-600">{formatCurrency(retainer.paid_amount)}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between border-t pt-1.5">
                                        <span className="font-semibold text-foreground">{t('Balance Due')}</span>
                                        <span className="font-bold text-lg text-primary">{formatCurrency(retainer.balance_amount)}</span>
                                    </div>
                                </div>
                                {/* Group 3: Actions */}
                                <div className="rounded p-2 flex flex-wrap gap-2 justify-end">
                                    {auth.user?.permissions?.includes('print-retainer') && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => {
                                                const isRTL = typeof document !== 'undefined' && (document.documentElement.dir === 'rtl' || document.body.classList.contains('rtl'));
                                                window.open(route('retainers.print', retainer.id) + '?download=pdf' + (isRTL ? '&direction=rtl' : ''), '_blank');
                                            }}
                                        >
                                            <Download className="h-4 w-4" />
                                            {t('Download PDF')}
                                        </Button>
                                    )}
                                    {retainer.status === 'draft' && auth.user?.permissions?.includes('post-retainer') && (
                                        <TooltipProvider>
                                            <Tooltip delayDuration={0}>
                                                <TooltipTrigger asChild>
                                                    <Button size="sm" onClick={() => router.post(route('retainers.post', retainer.id), {}, { onSuccess: () => router.reload() })}>
                                                        <FileText className="h-4 w-4" />
                                                        {t('Post Retainer')}
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent><p>{t('Post retainer to finalize and create journal entries')}</p></TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    )}
                                    {auth.user?.permissions?.includes('convert-to-invoice-retainer') && (retainer.status === 'partial' || retainer.status === 'paid') && retainer.paid_amount > 0 && (
                                        <TooltipProvider>
                                            <Tooltip delayDuration={0}>
                                                <TooltipTrigger asChild>
                                                    <Button size="sm" onClick={() => router.post(route('retainers.convert-to-invoice', retainer.id), {}, { onSuccess: () => router.reload() })}>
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
                            <div className="mt-4 pt-4 border-t grid grid-cols-1 md:grid-cols-2 gap-3">
                                {customFields.map((field, index) => (
                                    <div key={index}>
                                        <label className="text-xs font-semibold text-muted-foreground uppercase tracking-wide">{field.label}</label>
                                        <div className="text-sm text-muted-foreground mt-0.5">{field.component}</div>
                                    </div>
                                ))}
                            </div>
                        )}

                        {/* Signature */}
                        {signatureStatusButtons.length > 0 && (
                            <div className="mt-4 pt-4 border-t">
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
                        <div className="px-5 py-3 border-b">
                            <h3 className="text-sm font-semibold">{t('Retainer Items')}</h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-muted/50">
                                        <th className="px-4 py-2.5 text-left font-semibold text-muted-foreground">{t('Product')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-muted-foreground">{t('Qty')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-muted-foreground">{t('Unit Price')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-muted-foreground">{t('Discount')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-muted-foreground">{t('Tax')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-muted-foreground">{t('Total')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {retainer.items?.map((item, index) => (
                                        <tr key={index} className="hover:bg-muted/30">
                                            <td className="px-4 py-2.5">
                                                <div className="font-medium">{item.product?.name}</div>
                                                {item.product?.sku && <div className="text-xs text-muted-foreground">SKU: {item.product.sku}</div>}
                                                {item.product?.description && <div className="text-xs text-muted-foreground mt-0.5">{item.product.description}</div>}
                                            </td>
                                            <td className="px-4 py-2.5 text-right">{item.quantity}</td>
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
                                    <span className="font-medium text-foreground">{formatCurrency(retainer.subtotal)}</span>
                                </div>
                                {retainer.discount_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Discount')}</span>
                                        <span className="font-medium text-red-600">-{formatCurrency(retainer.discount_amount)}</span>
                                    </div>
                                )}
                                {retainer.tax_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Tax')}</span>
                                        <span className="font-medium text-foreground">{formatCurrency(retainer.tax_amount)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between border-t pt-2">
                                    <span className="font-semibold text-foreground">{t('Total Amount')}</span>
                                    <span className="font-bold text-base text-foreground">{formatCurrency(retainer.total_amount)}</span>
                                </div>
                                {retainer.paid_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Paid Amount')}</span>
                                        <span className="font-medium text-green-600">{formatCurrency(retainer.paid_amount)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between border-t pt-2">
                                    <span className="font-semibold text-foreground">{t('Balance Due')}</span>
                                    <span className="font-bold text-base text-primary">{formatCurrency(retainer.balance_amount)}</span>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
