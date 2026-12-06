import React, { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatCurrency, formatDate, getCompanySetting } from '@/utils/helpers';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Download, ArrowLeft, User, Building2, Calendar, Package, Ban } from 'lucide-react';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

interface PosItem {
    id: number;
    product_id: number;
    quantity: number;
    price: number;
    subtotal: number;
    discount_amount: number;
    item_discount_amount?: number;
    tax_amount: number;
    total_amount: number;
    product: {
        id: number;
        name: string;
        sku?: string;
        description?: string;
    };
    taxes?: Array<{
        id: number;
        tax_name: string;
        rate: number;
    }>;
}

interface PosSale {
    id: number;
    sale_number: string;
    customer_id?: number;
    customer?: {
        name: string;
        email?: string;
        phone?: string;
    };
    customer_details?: { company_name?: string; contact_person_email?: string | null; contact_person_mobile?: string | null };
    warehouse?: {
        name: string;
    };
    tax_amount?: number;
    pos_date: string;
    status?: string;
    created_at: string;
    items: PosItem[];
    notes?: string;
}

interface ShowProps {
    sale: PosSale & { void_reason?: string | null; voided_at?: string | null };
    auth: { user: { permissions: string[] } };
    [key: string]: unknown;
}

export default function Show() {
    const { t } = useTranslation();
    const { sale, auth } = usePage<ShowProps>().props;
    const [voidOpen, setVoidOpen] = useState(false);
    const [voidReason, setVoidReason] = useState('');
    const [voiding, setVoiding] = useState(false);
    const canVoid = auth.user?.permissions?.includes('void-pos-orders') && (sale.status || 'completed') === 'completed';

    const submitVoid = () => {
        setVoiding(true);
        router.post(route('pos.void', sale.id), { reason: voidReason }, {
            preserveScroll: true,
            onFinish: () => { setVoiding(false); setVoidOpen(false); setVoidReason(''); },
        });
    };

    useFlashMessages();

    const downloadPDF = () => {
        const printUrl = route('pos-orders.print', sale.id) + '?download=pdf';
        window.open(printUrl, '_blank');
    };

    const getStatusBadgeClasses = (status: string) => {
        switch (status?.toLowerCase()) {
            case 'completed':
                return 'px-2 py-1 rounded-full text-sm bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300';
            case 'pending':
                return 'px-2 py-1 rounded-full text-sm bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300';
            case 'cancelled':
                return 'px-2 py-1 rounded-full text-sm bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300';
            default:
                return 'px-2 py-1 rounded-full text-sm bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300';
        }
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('POS Orders'), url: route('pos.orders')},
                {label: t('POS Sale Details')}
            ]}
            pageTitle={`${t('POS Sale')} `}
        >
            <Head title={`${t('POS Sale')} ${sale.sale_number}`} />

            <div className="space-y-6">
                {/* Sale Header */}
                <Card>
                    <CardContent className="p-6">
                        <div className="flex justify-between items-center mb-6">
                            <div>
                                <p className="text-lg font-bold">{sale.sale_number}</p>
                                {sale.void_reason && (
                                    <p className="text-sm text-red-600 dark:text-red-300">{t('Voided')}: {sale.void_reason}</p>
                                )}
                            </div>
                            <div className="flex items-center gap-4">
                                
                                <span className={getStatusBadgeClasses(sale.status || 'completed')}>
                                    {t((sale.status || 'completed').toUpperCase())}
                                </span>
                                <div className="text-right">
                                    <div className="text-2xl font-bold">{formatCurrency(sale.total_amount || 0)}</div>
                                    <div className="text-sm text-muted-foreground">{t('Total Amount')}</div>
                                </div>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div>
                                <h3 className="font-semibold mb-2">{t('COMPANY')}</h3>
                                <div className="text-sm space-y-1">
                                    <div className="font-bold">{getCompanySetting('company_name') || 'YOUR COMPANY'}</div>
                                    <div className="text-muted-foreground">{getCompanySetting('company_address')}</div>
                                    <div className="text-muted-foreground">{getCompanySetting('company_city') || 'City'}, {getCompanySetting('company_state') || 'State'}</div>
                                    <div className="text-muted-foreground">{getCompanySetting('company_country') || 'Country'} - {getCompanySetting('company_zipcode') || 'Zipcode'}</div>
                                    <div className="text-muted-foreground">{t('Phone')}: {getCompanySetting('company_telephone')}</div>
                                    <div className="text-muted-foreground">{t('Email')}: {getCompanySetting('company_email')}</div>
                                </div>
                            </div>

                            <div>
                                <h3 className="font-semibold mb-2">{t('CUSTOMER')}</h3>
                                <div className="text-sm space-y-1">
                                    <div className="font-medium">{sale.customer_details?.company_name || sale.customer?.name || t('Walk-in Customer')}</div>
                                    {sale.customer_details?.contact_person_email && (
                                        <div className="text-muted-foreground">{sale.customer_details.contact_person_email}</div>
                                    )}
                                    {sale.customer_details?.contact_person_mobile && (
                                        <div className="text-muted-foreground">{sale.customer_details.contact_person_mobile}</div>
                                    )}
                                </div>
                                <div className="mt-3">
                                    <div className="font-medium text-sm mb-1">{t('Warehouse')}</div>
                                    <div className="text-sm text-muted-foreground">
                                        <div>{sale.warehouse?.name || '-'}</div>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <h3 className="font-semibold mb-2">{t('DETAILS')}</h3>
                                <div className="space-y-1 text-sm">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Sale Date')}</span>
                                        <span>{formatDate(sale.created_at)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Items')}</span>
                                        <span>{sale.items.length}</span>
                                    </div>
                                </div>
                                <div className="mt-4 p-3 bg-blue-50 dark:bg-blue-950/40 rounded">
                                    <div className="flex justify-between items-center">
                                        <div className="flex gap-2">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={downloadPDF}
                                            >
                                                <Download className="h-4 w-4 mr-2" />
                                                {t('Download PDF')}
                                            </Button>
                                            {canVoid && (
                                                <Button variant="outline" size="sm" className="text-red-600 dark:text-red-300 border-red-200 dark:border-red-800/60 hover:bg-red-50 dark:hover:bg-red-950/40" onClick={() => setVoidOpen(true)}>
                                                    <Ban className="h-4 w-4 mr-2" />
                                                    {t('Void sale')}
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {sale.notes && (
                            <div className="mt-4 pt-4 border-t">
                                <span className="font-medium text-sm">{t('Notes')}:</span>
                                <span className="text-sm text-muted-foreground ml-2">{sale.notes}</span>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Sale Items */}
                <Card>
                    <CardHeader>
                        <h3 className="text-lg font-semibold">
                            {t('Sale Items')}
                        </h3>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="min-w-full">
                                <thead>
                                    <tr className="border-b">
                                        <th className="px-4 py-3 text-left text-sm font-semibold">{t('Product')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Qty')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Unit Price')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Discount')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Tax')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Tax Amount')}</th>
                                        <th className="px-4 py-3 text-right text-sm font-semibold">{t('Total')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {sale.items?.map((item, index) => (
                                        <tr key={index}>
                                            <td className="px-4 py-4">
                                                <div className="font-medium">{item.product?.name}</div>
                                                {item.product?.sku && (
                                                    <div className="text-sm text-muted-foreground">{t('SKU:')} {item.product.sku}</div>
                                                )}
                                                {item.product?.description && (
                                                    <div className="text-sm text-muted-foreground mt-1">{item.product.description}</div>
                                                )}
                                            </td>
                                            <td className="px-4 py-4 text-right">{item.quantity}</td>
                                            <td className="px-4 py-4 text-right">{formatCurrency(item.price)}</td>
                                            <td className="px-4 py-4 text-right">
                                                {Number(item.item_discount_amount || 0) > 0 ? (
                                                    <span className="text-red-600 dark:text-red-300">-{formatCurrency(item.item_discount_amount)}</span>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-4 text-right">
                                                {item.taxes && item.taxes.length > 0 ? (
                                                    <div className="flex flex-wrap gap-1 justify-end">
                                                        {item.taxes.map((tax) => (
                                                            <Badge key={tax.id} variant="outline" className="text-xs">
                                                                {tax.tax_name} ({tax.rate}%)
                                                            </Badge>
                                                        ))}
                                                    </div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-4 text-right">
                                                {item.tax_amount > 0 ? (
                                                    <div className="text-sm">
                                                        {formatCurrency(item.tax_amount)}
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

                        {/* Sale Summary */}
                        <div className="mt-6 flex justify-end">
                            <div className="w-80 space-y-3">
                                <div className="flex justify-between text-sm">
                                    <span className="text-muted-foreground">{t('Subtotal')}</span>
                                    <span className="font-medium">{formatCurrency(sale.subtotal || 0)}</span>
                                </div>
                                <div className="flex justify-between text-sm">
                                    <span className="text-muted-foreground">{t('Discount')}</span>
                                    <span className="font-medium text-red-600 dark:text-red-300">-{formatCurrency(sale.discount_amount || 0)}</span>
                                </div>
                                <div className="flex justify-between text-sm">
                                    <span className="text-muted-foreground">{t('Tax')}</span>
                                    <span className="font-medium">{formatCurrency(sale.tax_amount || 0)}</span>
                                </div>
                                <div className="border-t pt-3">
                                    <div className="flex justify-between">
                                        <span className="font-semibold">{t('Total Amount')}</span>
                                        <span className="font-bold text-lg">{formatCurrency(sale.total_amount || 0)}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
            <Dialog open={voidOpen} onOpenChange={setVoidOpen}>
                <DialogContent>
                    <DialogHeader><DialogTitle>{t('Void sale')} {sale.sale_number}</DialogTitle></DialogHeader>
                    <p className="text-sm text-muted-foreground">
                        {t('The stock goes back, the money is taken back out of the bank or cash account and the accounting entries are reversed. The sale stays on record as cancelled.')}
                    </p>
                    <div>
                        <Label>{t('Reason')}</Label>
                        <Input value={voidReason} onChange={(e) => setVoidReason(e.target.value)} placeholder={t('For example: wrong order, customer cancelled')} />
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setVoidOpen(false)}>{t('Cancel')}</Button>
                        <Button variant="destructive" disabled={voiding || voidReason.trim().length < 3} onClick={submitVoid}>{t('Void sale')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            </AuthenticatedLayout>
    );
}
