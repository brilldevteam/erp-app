import React from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { RefreshCw, Download, ArrowLeft } from 'lucide-react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { useFormFields } from '@/hooks/useFormFields';

interface SalesProposal {
    id: number;
    proposal_number: string;
    proposal_date: string;
    due_date: string;
    customer: { id: number; name: string; email: string };
    subtotal: number;
    tax_amount: number;
    discount_amount: number;
    total_amount: number;
    status: string;
    converted_to_invoice: boolean;
    invoice_id?: number;
    notes?: string;
    payment_terms?: string;
    warehouse?: { id: number; name: string };
    items?: Array<{
        id: number;
        product_id: number;
        quantity: number;
        unit_price: number;
        discount_percentage: number;
        discount_amount: number;
        tax_percentage: number;
        tax_amount: number;
        total_amount: number;
        product?: {
            id: number;
            name: string;
            sku?: string;
            description?: string;
        };
        taxes?: Array<{
            id: number;
            tax_name: string;
            tax_rate: number;
        }>;
    }>;
}

interface ViewProps {
    proposal: SalesProposal;
    auth: any;
    [key: string]: any;
}

export default function View() {
    const { t } = useTranslation();
    const { proposal, auth } = usePage<ViewProps>().props;

    useFlashMessages();

    const customFields = useFormFields('getCustomFields', { module: 'General', sub_module: 'Proposal', id: proposal.id }, () => {}, {}, 'view', t);

    const getProposalStatusColor = (status: string) => {
        switch (status?.toLowerCase()) {
            case 'draft': return 'bg-gray-100 text-gray-700 px-2 py-1 rounded-full text-sm';
            case 'sent': return 'bg-blue-100 text-blue-700 px-2 py-1 rounded-full text-sm';
            case 'accepted': return 'bg-green-100 text-green-700 px-2 py-1 rounded-full text-sm';
            case 'rejected': return 'bg-red-100 text-red-700 px-2 py-1 rounded-full text-sm';
            case 'expired': return 'bg-orange-100 text-orange-700 px-2 py-1 rounded-full text-sm';
            default: return 'bg-gray-100 text-gray-700 px-2 py-1 rounded-full text-sm';
        }
    };

    const isOverdue = new Date(proposal.due_date) < new Date();

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Sales Proposal'), url: route('sales-proposals.index') },
                { label: t('Sales Proposal Details') }
            ]}
            pageTitle={`${t('Sales Proposal')} #${proposal.proposal_number}`}
            pageActions={
                <Button variant="outline" size="sm" onClick={() => router.visit(route('sales-proposals.index'))}>
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={`${t('Sales Proposal')} #${proposal.proposal_number}`} />

            <div className="space-y-4">
                {/* Main info card */}
                <Card>
                    <CardContent className="p-5">
                        <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">

                            {/* Left: Proposal & Customer details */}
                            <div className="border rounded-lg p-2 space-y-2 text-sm">
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Proposal #')}</span>
                                        <span className="font-medium">{proposal.proposal_number}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Status')}</span>
                                        <span className={getProposalStatusColor(proposal.status)}>
                                            {proposal.status?.charAt(0).toUpperCase() + proposal.status?.slice(1)}
                                        </span>
                                    </div>
                                </div>
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Customer')}</span>
                                        <span className="font-medium">{proposal.customer?.name}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Email')}</span>
                                        <span>{proposal.customer?.email}</span>
                                    </div>
                                </div>
                                {(proposal.warehouse?.name || proposal.payment_terms) && (
                                    <div className="rounded p-2 space-y-1.5">
                                        {proposal.warehouse?.name && (
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">{t('Warehouse')}</span>
                                                <span>{proposal.warehouse.name}</span>
                                            </div>
                                        )}
                                        {proposal.payment_terms && (
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">{t('Terms')}</span>
                                                <span>{proposal.payment_terms}</span>
                                            </div>
                                        )}
                                    </div>
                                )}
                                {proposal.notes && (
                                    <div className="bg-gray-50 rounded p-2 text-sm">
                                        <span className="font-medium">{t('Notes')}: </span>
                                        <span className="text-muted-foreground">{proposal.notes}</span>
                                    </div>
                                )}
                            </div>

                            {/* Right: Dates, Amounts & Actions */}
                            <div className="border rounded-lg p-2 space-y-2 text-sm">
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Proposal Date')}</span>
                                        <span className="font-medium text-gray-700">{formatDate(proposal.proposal_date)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Due Date')}</span>
                                        <span className={isOverdue ? 'text-red-600 font-medium' : 'font-medium text-gray-700'}>{formatDate(proposal.due_date)}</span>
                                    </div>
                                </div>
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Subtotal')}</span>
                                        <span className="font-medium text-gray-700">{formatCurrency(proposal.subtotal)}</span>
                                    </div>
                                    {proposal.discount_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Discount')}</span>
                                            <span className="font-medium text-green-600">-{formatCurrency(proposal.discount_amount)}</span>
                                        </div>
                                    )}
                                    {proposal.tax_amount > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Tax')}</span>
                                            <span className="font-medium text-gray-700">{formatCurrency(proposal.tax_amount)}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between border-t pt-1.5">
                                        <span className="font-semibold text-gray-900">{t('Total')}</span>
                                        <span className="font-bold text-lg text-gray-900">{formatCurrency(proposal.total_amount)}</span>
                                    </div>
                                </div>
                                <div className="rounded p-2 flex flex-wrap gap-2 justify-end">
                                    {auth.user?.permissions?.includes('print-sales-proposals') && (
                                        <Button variant="outline" size="sm" onClick={() => window.open(route('sales-proposals.print', proposal.id) + '?download=pdf', '_blank')}>
                                            <Download className="h-4 w-4" />
                                            {t('Download PDF')}
                                        </Button>
                                    )}
                                    {auth.user?.permissions?.includes('convert-sales-proposals') && proposal.status === 'accepted' && !proposal.converted_to_invoice && (
                                        <TooltipProvider>
                                            <Tooltip delayDuration={0}>
                                                <TooltipTrigger asChild>
                                                    <Button size="sm" onClick={() => router.post(route('sales-proposals.convert-to-invoice', proposal.id), {}, { onSuccess: () => router.reload() })}>
                                                        <RefreshCw className="h-4 w-4" />
                                                        {t('Convert to Invoice')}
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent><p>{t('Convert this proposal to an invoice')}</p></TooltipContent>
                                            </Tooltip>
                                        </TooltipProvider>
                                    )}
                                </div>
                            </div>
                        </div>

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
                    </CardContent>
                </Card>

                {/* Items card */}
                <Card>
                    <CardContent className="p-0">
                        <div className="px-5 py-3 border-b">
                            <h3 className="text-sm font-semibold">{t('Proposal Items')}</h3>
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
                                    {proposal.items?.map((item, index) => (
                                        <tr key={index} className="hover:bg-gray-50/50">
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
                                    <span className="font-medium text-gray-700">{formatCurrency(proposal.subtotal)}</span>
                                </div>
                                {proposal.discount_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Discount')}</span>
                                        <span className="font-medium text-red-600">-{formatCurrency(proposal.discount_amount)}</span>
                                    </div>
                                )}
                                {proposal.tax_amount > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Tax')}</span>
                                        <span className="font-medium text-gray-700">{formatCurrency(proposal.tax_amount)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between border-t pt-2">
                                    <span className="font-semibold text-gray-900">{t('Total Amount')}</span>
                                    <span className="font-bold text-base text-gray-900">{formatCurrency(proposal.total_amount)}</span>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
