import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { PosReturn } from './types';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { getStatusBadgeClasses } from './utils';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { CheckCircle, ArrowLeft } from 'lucide-react';

interface ViewProps {
    return: PosReturn;
    auth: any;
    [key: string]: any;
}

function View() {
    const { t } = useTranslation();
    const { return: posReturn, auth } = usePage<ViewProps>().props;

    useFlashMessages();

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('POS Returns'), url: route('pos.returns.index') },
                { label: t('POS Return Details') }
            ]}
            pageTitle={`${t('POS Return')} #${posReturn.return_number}`}
            pageActions={
                <Button variant="outline" size="sm" onClick={() => router.visit(route('pos.returns.index'))}>
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={`${t('POS Return')} #${posReturn.return_number}`} />

            <div className="space-y-4">
                {/* Main info card */}
                <Card className="dark:bg-black dark:border-gray-800">
                    <CardContent className="p-5">
                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">

                            {/* Left: Identity + Customer */}
                            <div className="border dark:border-gray-800 rounded-lg p-2 space-y-2 text-sm">
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Return #')}</span>
                                        <span className="font-medium">{posReturn.return_number}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Status')}</span>
                                        <span className={getStatusBadgeClasses(posReturn.status)}>
                                            {t(posReturn.status.charAt(0).toUpperCase() + posReturn.status.slice(1))}
                                        </span>
                                    </div>
                                </div>
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Customer')}</span>
                                        <span className="font-medium">{posReturn.customer?.name || t('Walk-in Customer')}</span>
                                    </div>
                                    {posReturn.customer?.email && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Email')}</span>
                                            <span>{posReturn.customer.email}</span>
                                        </div>
                                    )}
                                </div>
                                {posReturn.customer_details?.billing_address && (
                                    <div className="rounded p-2 space-y-1">
                                        <div className="text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">{t('Billing Address')}</div>
                                        <div className="text-muted-foreground">{posReturn.customer_details.billing_address.address_line_1}</div>
                                        <div className="text-muted-foreground">
                                            {posReturn.customer_details.billing_address.city}, {posReturn.customer_details.billing_address.state} {posReturn.customer_details.billing_address.zip_code}
                                        </div>
                                    </div>
                                )}
                            </div>

                            {/* Right: Return details + Totals + actions */}
                            <div className="border dark:border-gray-800 rounded-lg p-2 space-y-2 text-sm">
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Return Date')}</span>
                                        <span className="font-medium text-gray-700 dark:text-gray-300">{formatDate(posReturn.return_date)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Original POS Order')}</span>
                                        <span className="font-medium text-gray-700 dark:text-gray-300">{posReturn.original_pos?.sale_number || '-'}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Warehouse')}</span>
                                        <span className="font-medium text-gray-700 dark:text-gray-300">{posReturn.warehouse?.name || '-'}</span>
                                    </div>
                                    {posReturn.reason && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Reason')}</span>
                                            <span className="font-medium text-gray-700 dark:text-gray-300 text-right max-w-[60%] capitalize">
                                                {t(posReturn.reason.replace(/_/g, ' '))}
                                            </span>
                                        </div>
                                    )}
                                </div>
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Subtotal')}</span>
                                        <span className="font-medium text-gray-700 dark:text-gray-300">{formatCurrency(posReturn.subtotal)}</span>
                                    </div>
                                    {posReturn.discount_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Discount')}</span>
                                            <span className="font-medium text-green-600 dark:text-green-400">-{formatCurrency(posReturn.discount_amount)}</span>
                                        </div>
                                    )}
                                    {posReturn.tax_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Tax')}</span>
                                            <span className="font-medium text-gray-700 dark:text-gray-300">{formatCurrency(posReturn.tax_amount)}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between border-t dark:border-gray-800 pt-1.5">
                                        <span className="font-semibold text-gray-900 dark:text-white">{t('Total')}</span>
                                        <span className="font-bold text-lg text-gray-900 dark:text-white">{formatCurrency(posReturn.total_amount)}</span>
                                    </div>
                                </div>
                                {posReturn.notes && (
                                    <div className="bg-gray-50 dark:bg-black rounded p-2">
                                        <span className="font-medium">{t('Notes')}: </span>
                                        <span className="text-muted-foreground">{posReturn.notes}</span>
                                    </div>
                                )}
                                {posReturn.status === 'draft' && auth.user?.permissions?.includes('approve-pos-returns') && (
                                    <div className="rounded p-2 flex justify-end">
                                        <Button
                                            size="sm"
                                            onClick={() => router.post(route('pos.returns.approve', posReturn.id), {}, { onSuccess: () => router.reload() })}
                                        >
                                            <CheckCircle className="h-4 w-4" />
                                            {t('Approve Return')}
                                        </Button>
                                    </div>
                                )}
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Items card */}
                <Card className="dark:bg-black dark:border-gray-800">
                    <CardContent className="p-0">
                        <div className="px-5 py-3 border-b dark:border-gray-800">
                            <h3 className="text-sm font-semibold">{t('Return Items')}</h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full text-sm">
                                <thead>
                                    <tr className="border-b dark:border-gray-800 bg-gray-50/60 dark:bg-black/50">
                                        <th className="px-4 py-2.5 text-left font-semibold text-gray-600 dark:text-gray-400">{t('Product')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-400">{t('Qty')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-400">{t('Unit Price')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-400">{t('Discount')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-400">{t('Tax')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600 dark:text-gray-400">{t('Total')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y dark:divide-gray-800">
                                    {posReturn.items?.map((item, index) => (
                                        <tr key={index} className="hover:bg-gray-50/50 dark:hover:bg-black/50">
                                            <td className="px-4 py-2.5">
                                                <div className="font-medium">{item.product?.name}</div>
                                                {item.product?.sku && <div className="text-xs text-muted-foreground">SKU: {item.product.sku}</div>}
                                                {item.product?.description && <div className="text-xs text-muted-foreground mt-0.5">{item.product.description}</div>}
                                                {item.reason && (
                                                    <div className="text-xs text-muted-foreground mt-0.5">
                                                        <span className="font-medium">{t('Reason')}:</span> {item.reason}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-2.5 text-right">{item.return_quantity}</td>
                                            <td className="px-4 py-2.5 text-right">{formatCurrency(item.unit_price)}</td>
                                            <td className="px-4 py-2.5 text-right">
                                                {item.discount_amount > 0 ? (
                                                    <div>
                                                        {item.discount_percentage > 0 && <div>{item.discount_percentage}%</div>}
                                                        <div className="text-xs text-muted-foreground">-{formatCurrency(item.discount_amount)}</div>
                                                    </div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-2.5 text-right">
                                                {item.tax_amount > 0 ? (
                                                    <div className="text-xs text-muted-foreground">{formatCurrency(item.tax_amount)}</div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-2.5 text-right font-semibold">{formatCurrency(item.total_amount)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex justify-end px-5 py-4 border-t dark:border-gray-800">
                            <div className="w-64 space-y-1.5 text-sm">
                                <div className="flex justify-between text-muted-foreground">
                                    <span>{t('Subtotal')}</span>
                                    <span className="font-medium text-gray-700 dark:text-gray-300">{formatCurrency(posReturn.subtotal)}</span>
                                </div>
                                {posReturn.discount_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Discount')}</span>
                                        <span className="font-medium text-red-600 dark:text-red-400">-{formatCurrency(posReturn.discount_amount)}</span>
                                    </div>
                                )}
                                {posReturn.tax_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Tax')}</span>
                                        <span className="font-medium text-gray-700 dark:text-gray-300">{formatCurrency(posReturn.tax_amount)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between border-t dark:border-gray-800 pt-2">
                                    <span className="font-semibold text-gray-900 dark:text-white">{t('Total Return Amount')}</span>
                                    <span className="font-bold text-base text-gray-900 dark:text-white">{formatCurrency(posReturn.total_amount)}</span>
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
