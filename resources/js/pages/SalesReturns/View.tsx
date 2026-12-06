import React from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { SalesReturn } from './types';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { getStatusBadgeClasses } from './utils';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Download, CheckCircle, ArrowLeft } from 'lucide-react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { usePageButtons } from '@/hooks/usePageButtons';

interface ViewProps {
    return: SalesReturn;
    auth: any;
    [key: string]: any;
}

function View() {
    const { t } = useTranslation();
    const { return: salesReturn, auth } = usePage<ViewProps>().props;

    useFlashMessages();

    const signatureStatusButtons = usePageButtons('signatureViewBtn', {
        invoice: salesReturn,
        invoiceType: 'sales_return'
    });

    const downloadPDF = () => {
        const printUrl = route('sales-returns.print', salesReturn.id) + '?download=pdf';
        window.open(printUrl, '_blank');
    };

    const billing = salesReturn.customer_details?.billing_address;
    const shipping = salesReturn.customer_details?.shipping_address;
    const hasAddress = !!(billing || shipping);

    const renderAddress = (addr: typeof billing) => {
        if (!addr) return null;
        const line2 = [addr.address_line_1, addr.address_line_2, addr.city].filter(Boolean).join(', ');
        const line3 = [addr.state, addr.country, addr.zip_code].filter(Boolean).join(', ');
        return (
            <div className="text-sm text-muted-foreground space-y-0.5">
                {addr.name && <div className="font-medium text-gray-700 dark:text-gray-300">{addr.name}</div>}
                {line2 && <div>{line2}</div>}
                {line3 && <div>{line3}</div>}
            </div>
        );
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Sales Returns'), url: route('sales-returns.index') },
                { label: t('Sales Return Details') }
            ]}
            pageTitle={`${t('Sales Return')} #${salesReturn.return_number}`}
            pageActions={
                <Button variant="outline" size="sm" onClick={() => router.visit(route('sales-returns.index'))}>
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={`${t('Sales Return')} #${salesReturn.return_number}`} />

            <div className="space-y-4">
                {/* Main info card */}
                <Card className="border border-gray-200 dark:border-gray-700">
                    <CardContent className="p-5">
                        <div className={`grid grid-cols-1 gap-5 ${hasAddress ? 'lg:grid-cols-3' : 'lg:grid-cols-2'}`}>

                            {/* Left: Return & Customer details */}
                            <div className="border border-gray-200 dark:border-gray-700 rounded-lg p-2 space-y-2 text-sm">
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Return #')}</span>
                                        <span className="font-medium text-gray-900 dark:text-gray-100">{salesReturn.return_number}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Status')}</span>
                                        <span className={getStatusBadgeClasses(salesReturn.status)}>
                                            {t(salesReturn.status.charAt(0).toUpperCase() + salesReturn.status.slice(1))}
                                        </span>
                                    </div>
                                </div>
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Customer')}</span>
                                        <span className="font-medium text-gray-900 dark:text-gray-100">{salesReturn.customer?.name}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Email')}</span>
                                        <span className="text-gray-900 dark:text-gray-100">{salesReturn.customer?.email}</span>
                                    </div>
                                </div>
                                {salesReturn.warehouse?.name && (
                                    <div className="rounded p-2 space-y-1.5">
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Warehouse')}</span>
                                            <span className="text-gray-900 dark:text-gray-100">{salesReturn.warehouse.name}</span>
                                        </div>
                                    </div>
                                )}
                                {salesReturn.notes && (
                                    <div className="bg-gray-50 dark:bg-gray-800 rounded p-2 text-sm">
                                        <span className="font-medium text-gray-900 dark:text-gray-100">{t('Notes')}: </span>
                                        <span className="text-muted-foreground">{salesReturn.notes}</span>
                                    </div>
                                )}
                            </div>

                            {/* Address box */}
                            {hasAddress && (
                                <div className="border border-gray-200 dark:border-gray-700 rounded-lg p-2 space-y-2 text-sm h-full">
                                    {billing && (
                                        <div className="rounded p-2 space-y-1">
                                            <p className="text-xs font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wide border-b border-gray-200 dark:border-gray-700 pb-1 mb-2">{t('Billing Address')}</p>
                                            {renderAddress(billing)}
                                        </div>
                                    )}
                                    {shipping && (
                                        <div className="rounded p-2 space-y-1">
                                            <p className="text-xs font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wide border-b border-gray-200 dark:border-gray-700 pb-1 mb-2">{t('Shipping Address')}</p>
                                            {renderAddress(shipping)}
                                        </div>
                                    )}
                                </div>
                            )}

                            {/* Right: Date, Amounts & Actions */}
                            <div className="border border-gray-200 dark:border-gray-700 rounded-lg p-2 space-y-2 text-sm">
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Return Date')}</span>
                                        <span className="font-medium text-gray-700 dark:text-gray-300">{formatDate(salesReturn.return_date)}</span>
                                    </div>
                                </div>
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Subtotal')}</span>
                                        <span className="font-medium text-gray-700 dark:text-gray-300">{formatCurrency(salesReturn.subtotal)}</span>
                                    </div>
                                    {salesReturn.discount_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Discount')}</span>
                                            <span className="font-medium text-green-600 dark:text-green-400">-{formatCurrency(salesReturn.discount_amount)}</span>
                                        </div>
                                    )}
                                    {salesReturn.tax_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Tax')}</span>
                                            <span className="font-medium text-gray-700 dark:text-gray-300">{formatCurrency(salesReturn.tax_amount)}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between border-t border-gray-200 dark:border-gray-700 pt-1.5">
                                        <span className="font-semibold text-gray-900 dark:text-gray-100">{t('Total')}</span>
                                        <span className="font-bold text-lg text-gray-900 dark:text-gray-100">{formatCurrency(salesReturn.total_amount)}</span>
                                    </div>
                                </div>
                                <div className="rounded p-2 flex flex-wrap gap-2 justify-end">
                                    {auth.user?.permissions?.includes('print-sales-returns') && (
                                        <Button variant="outline" size="sm" onClick={downloadPDF}>
                                            <Download className="h-4 w-4" />
                                            {t('Download PDF')}
                                        </Button>
                                    )}
                                    {salesReturn.status === 'draft' && auth.user?.permissions?.includes('approve-sales-returns-invoices') && (
                                        <Button
                                            size="sm"
                                            onClick={() => router.post(route('sales-returns.approve', salesReturn.id), {}, { onSuccess: () => router.reload() })}
                                        >
                                            <CheckCircle className="h-4 w-4" />
                                            {t('Approve Return')}
                                        </Button>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* Signature Status */}
                        {signatureStatusButtons.length > 0 && (
                            <div className="mt-4 pt-4 border-t border-gray-200 dark:border-gray-700">
                                {signatureStatusButtons.map((button) => (
                                    <div key={button.id}>{button.component}</div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Items card */}
                <Card className="border border-gray-200 dark:border-gray-700">
                    <CardContent className="p-0">
                        <div className="px-5 py-3 border-b border-gray-200 dark:border-gray-700">
                            <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">{t('Return Items')}</h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full text-sm">
                                <thead>
                                    <tr className="border-b border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-800/50">
                                        <th className="px-4 py-2.5 text-left font-semibold text-gray-600 dark:text-gray-400">{t('Product')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-400">{t('Qty')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-400">{t('Unit Price')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-400">{t('Discount')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-400">{t('Tax')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-400">{t('Total')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                    {salesReturn.items?.map((item, index) => (
                                        <tr key={index} className="hover:bg-gray-50/50 dark:hover:bg-gray-800/50">
                                            <td className="px-4 py-2.5">
                                                <div className="font-medium text-gray-900 dark:text-gray-100">{item.product?.name}</div>
                                                {item.product?.sku && <div className="text-xs text-muted-foreground">SKU: {item.product.sku}</div>}
                                                {item.reason && (
                                                    <div className="text-xs text-muted-foreground mt-0.5">
                                                        <span className="font-medium">{t('Reason')}:</span> {item.reason}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-2.5 text-right text-gray-900 dark:text-gray-100">{item.return_quantity || item.quantity}</td>
                                            <td className="px-4 py-2.5 text-right text-gray-900 dark:text-gray-100">{formatCurrency(item.unit_price)}</td>
                                            <td className="px-4 py-2.5 text-right text-gray-900 dark:text-gray-100">
                                                {item.discount_percentage > 0 ? (
                                                    <div>
                                                        <div>{item.discount_percentage}%</div>
                                                        <div className="text-xs text-muted-foreground">-{formatCurrency(item.discount_amount)}</div>
                                                    </div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-2.5 text-right text-gray-900 dark:text-gray-100">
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
                                            <td className="px-4 py-2.5 text-right font-semibold text-gray-900 dark:text-gray-100">{formatCurrency(item.total_amount)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex justify-end px-5 py-4 border-t border-gray-200 dark:border-gray-700">
                            <div className="w-64 space-y-1.5 text-sm">
                                <div className="flex justify-between text-muted-foreground">
                                    <span>{t('Subtotal')}</span>
                                    <span className="font-medium text-gray-700 dark:text-gray-300">{formatCurrency(salesReturn.subtotal)}</span>
                                </div>
                                {salesReturn.discount_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Discount')}</span>
                                        <span className="font-medium text-red-600 dark:text-red-400">-{formatCurrency(salesReturn.discount_amount)}</span>
                                    </div>
                                )}
                                {salesReturn.tax_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Tax')}</span>
                                        <span className="font-medium text-gray-700 dark:text-gray-300">{formatCurrency(salesReturn.tax_amount)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between border-t border-gray-200 dark:border-gray-700 pt-2">
                                    <span className="font-semibold text-gray-900 dark:text-gray-100">{t('Total Return Amount')}</span>
                                    <span className="font-bold text-base text-gray-900 dark:text-gray-100">{formatCurrency(salesReturn.total_amount)}</span>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}

export default View;
