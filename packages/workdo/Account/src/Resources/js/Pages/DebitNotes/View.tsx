import React from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { CheckCircle, ArrowLeft } from 'lucide-react';

interface DebitNote {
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
        product: {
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

const getStatusBadgeClasses = (status: string) => {
    const base = 'px-2 py-0.5 rounded-full text-sm';
    if (status === 'approved') return `${base} bg-green-100 text-green-800`;
    if (status === 'partial') return `${base} bg-yellow-100 text-yellow-800`;
    if (status === 'applied') return `${base} bg-blue-100 text-blue-800`;
    return `${base} bg-gray-100 text-gray-800`;
};

function View() {
    const { t } = useTranslation();
    const { debitNote, auth } = usePage<ViewProps>().props;

    useFlashMessages();

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Accounting'), url: route('account.index') },
                { label: t('Debit Notes'), url: route('account.debit-notes.index') },
                { label: t('Debit Note Details') }
            ]}
            pageTitle={`${t('Debit Note')} #${debitNote.debit_note_number}`}
            pageActions={
                <Button variant="outline" size="sm" onClick={() => router.visit(route('account.debit-notes.index'))}>
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={`${t('Debit Note')} #${debitNote.debit_note_number}`} />

            <div className="space-y-4">
                {/* Main info card */}
                <Card>
                    <CardContent className="p-5">
                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">

                            {/* Left: Debit Note details + Vendor */}
                            <div className="border rounded-lg p-2 space-y-2 text-sm">
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Debit Note #')}</span>
                                        <span className="font-medium">{debitNote.debit_note_number}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Status')}</span>
                                        <span className={getStatusBadgeClasses(debitNote.status)}>
                                            {t(debitNote.status.charAt(0).toUpperCase() + debitNote.status.slice(1))}
                                        </span>
                                    </div>
                                </div>
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Vendor')}</span>
                                        <span className="font-medium">{debitNote.vendor?.name}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Email')}</span>
                                        <span>{debitNote.vendor?.email}</span>
                                    </div>
                                </div>
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Date')}</span>
                                        <span className="font-medium text-gray-700">{formatDate(debitNote.debit_note_date)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Reason')}</span>
                                        <span className="font-medium text-gray-700 text-right max-w-[60%]">{debitNote.reason}</span>
                                    </div>
                                    {debitNote.purchase_return && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Purchase Return')}</span>
                                            <span>{debitNote.purchase_return.return_number}</span>
                                        </div>
                                    )}
                                </div>
                                {debitNote.notes && (
                                    <div className="bg-gray-50 rounded p-2 text-sm">
                                        <span className="font-medium">{t('Notes')}: </span>
                                        <span className="text-muted-foreground">{debitNote.notes}</span>
                                    </div>
                                )}
                            </div>

                            {/* Right: Totals + actions */}
                            <div className="border rounded-lg p-2 space-y-2 text-sm">
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Subtotal')}</span>
                                        <span className="font-medium text-gray-700">{formatCurrency(parseFloat(debitNote.subtotal.toString()))}</span>
                                    </div>
                                    {debitNote.discount_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Discount')}</span>
                                            <span className="font-medium text-green-600">-{formatCurrency(parseFloat(debitNote.discount_amount.toString()))}</span>
                                        </div>
                                    )}
                                    {debitNote.tax_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Tax')}</span>
                                            <span className="font-medium text-gray-700">{formatCurrency(parseFloat(debitNote.tax_amount.toString()))}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between border-t pt-1.5">
                                        <span className="font-semibold text-gray-900">{t('Total')}</span>
                                        <span className="font-bold text-lg text-gray-900">{formatCurrency(parseFloat(debitNote.total_amount.toString()))}</span>
                                    </div>
                                </div>
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Applied Amount')}</span>
                                        <span className="font-medium text-gray-700">{formatCurrency(parseFloat(debitNote.applied_amount.toString()))}</span>
                                    </div>
                                    <div className="flex justify-between border-t pt-1.5">
                                        <span className="font-semibold text-green-600">{t('Balance Amount')}</span>
                                        <span className="font-bold text-green-600">{formatCurrency(parseFloat(debitNote.balance_amount.toString()))}</span>
                                    </div>
                                </div>
                                {debitNote.status === 'draft' && auth.user?.permissions?.includes('approve-debit-notes') && (
                                    <div className="rounded p-2 flex justify-end">
                                        <Button
                                            size="sm"
                                            onClick={() => router.post(route('account.debit-notes.approve', debitNote.id), {}, { onSuccess: () => router.reload() })}
                                        >
                                            <CheckCircle className="h-4 w-4" />
                                            {t('Approve Debit Note')}
                                        </Button>
                                    </div>
                                )}
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Items card */}
                <Card>
                    <CardContent className="p-0">
                        <div className="px-5 py-3 border-b">
                            <h3 className="text-sm font-semibold">{t('Debit Note Items')}</h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-gray-50/60">
                                        <th className="px-4 py-2.5 text-left font-semibold text-gray-600">{t('Product')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600">{t('Qty')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600">{t('Unit Price')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600">{t('Discount')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600">{t('Tax')}</th>
                                        <th className="px-4 py-2.5 text-right font-semibold text-gray-600">{t('Total')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {debitNote.items?.map((item, index) => (
                                        <tr key={index} className="hover:bg-gray-50/50">
                                            <td className="px-4 py-2.5">
                                                <div className="font-medium">{item.product?.name}</div>
                                                {item.product?.sku && <div className="text-xs text-muted-foreground">SKU: {item.product.sku}</div>}
                                                {item.product?.description && <div className="text-xs text-muted-foreground mt-0.5">{item.product.description}</div>}
                                            </td>
                                            <td className="px-4 py-2.5 text-right">{item.quantity}</td>
                                            <td className="px-4 py-2.5 text-right">{formatCurrency(parseFloat(item.unit_price.toString()))}</td>
                                            <td className="px-4 py-2.5 text-right">
                                                {item.discount_percentage > 0 ? (
                                                    <div>
                                                        <div>{item.discount_percentage}%</div>
                                                        <div className="text-xs text-muted-foreground">-{formatCurrency(parseFloat(item.discount_amount.toString()))}</div>
                                                    </div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-2.5 text-right">
                                                {item.taxes && item.taxes.length > 0 ? (
                                                    <div>
                                                        {item.taxes.map((tax, i) => <div key={i} className="text-xs">{tax.tax_name} ({tax.tax_rate}%)</div>)}
                                                        <div className="text-xs text-muted-foreground">{formatCurrency(parseFloat(item.tax_amount.toString()))}</div>
                                                    </div>
                                                ) : item.tax_percentage > 0 ? (
                                                    <div>
                                                        <div>{item.tax_percentage}%</div>
                                                        <div className="text-xs text-muted-foreground">{formatCurrency(parseFloat(item.tax_amount.toString()))}</div>
                                                    </div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-2.5 text-right font-semibold">{formatCurrency(parseFloat(item.total_amount.toString()))}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex justify-end px-5 py-4 border-t">
                            <div className="w-64 space-y-1.5 text-sm">
                                <div className="flex justify-between text-muted-foreground">
                                    <span>{t('Subtotal')}</span>
                                    <span className="font-medium text-gray-700">{formatCurrency(parseFloat(debitNote.subtotal.toString()))}</span>
                                </div>
                                {debitNote.discount_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Discount')}</span>
                                        <span className="font-medium text-red-600">-{formatCurrency(parseFloat(debitNote.discount_amount.toString()))}</span>
                                    </div>
                                )}
                                {debitNote.tax_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Tax')}</span>
                                        <span className="font-medium text-gray-700">{formatCurrency(parseFloat(debitNote.tax_amount.toString()))}</span>
                                    </div>
                                )}
                                <div className="flex justify-between border-t pt-2">
                                    <span className="font-semibold text-gray-900">{t('Total Debit Amount')}</span>
                                    <span className="font-bold text-base text-gray-900">{formatCurrency(parseFloat(debitNote.total_amount.toString()))}</span>
                                </div>
                                <div className="flex justify-between text-muted-foreground">
                                    <span>{t('Applied Amount')}</span>
                                    <span className="font-medium text-gray-700">{formatCurrency(parseFloat(debitNote.applied_amount.toString()))}</span>
                                </div>
                                <div className="flex justify-between border-t pt-2">
                                    <span className="font-semibold text-green-600">{t('Balance Amount')}</span>
                                    <span className="font-bold text-base text-green-600">{formatCurrency(parseFloat(debitNote.balance_amount.toString()))}</span>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Applications */}
                {debitNote.applications.length > 0 && (
                    <Card>
                        <CardContent className="p-0">
                            <div className="px-5 py-3 border-b">
                                <h3 className="text-sm font-semibold">{t('Applications')}</h3>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="min-w-full text-sm">
                                    <thead>
                                        <tr className="border-b bg-gray-50/60">
                                            <th className="px-4 py-2.5 text-left font-semibold text-gray-600">{t('Payment')}</th>
                                            <th className="px-4 py-2.5 text-right font-semibold text-gray-600">{t('Applied Amount')}</th>
                                            <th className="px-4 py-2.5 text-right font-semibold text-gray-600">{t('Date')}</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {debitNote.applications.map((application) => (
                                            <tr key={application.id} className="hover:bg-gray-50/50">
                                                <td className="px-4 py-2.5">{application.payment.payment_number}</td>
                                                <td className="px-4 py-2.5 text-right">{formatCurrency(parseFloat(application.applied_amount.toString()))}</td>
                                                <td className="px-4 py-2.5 text-right">{formatDate(application.application_date)}</td>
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
