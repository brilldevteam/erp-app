import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { formatCurrency, formatDate } from '@/utils/helpers';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Download, ArrowLeft } from 'lucide-react';

interface Address {
    name?: string;
    address_line_1?: string;
    address_line_2?: string;
    city?: string;
    state?: string;
    country?: string;
    zip_code?: string;
}

interface PosItem {
    id: number;
    product_id: number;
    quantity: number;
    price: number;
    subtotal: number;
    item_discount_amount: number;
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
    customer_details?: {
        billing_address?: Address;
        shipping_address?: Address;
    };
    warehouse?: {
        name: string;
    };
    subtotal: number;
    tax_amount?: number;
    discount_amount?: number;
    total_amount: number;
    pos_date: string;
    status?: string;
    created_at: string;
    items: PosItem[];
    notes?: string;
}

interface ShowProps {
    sale: PosSale;
    auth: any;
    [key: string]: any;
}

const getStatusBadgeClasses = (status: string) => {
    const base = 'px-2 py-0.5 rounded-full text-xs font-medium';
    if (status === 'completed') return `${base} bg-green-100 text-green-800`;
    if (status === 'pending') return `${base} bg-yellow-100 text-yellow-800`;
    if (status === 'cancelled') return `${base} bg-red-100 text-red-800`;
    return `${base} bg-blue-100 text-blue-800`;
};

export default function Show() {
    const { t } = useTranslation();
    const { sale, auth } = usePage<ShowProps>().props;

    useFlashMessages();

    const billing = sale.customer_details?.billing_address;
    const shipping = sale.customer_details?.shipping_address;
    const hasAddress = !!(billing || shipping);

    const renderAddress = (addr: Address | undefined) => {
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
                { label: t('POS'), url: route('pos.index') },
                { label: t('POS Orders'), url: route('pos.orders') },
                { label: t('POS Sale Details') }
            ]}
            pageTitle={`${t('POS Sale')} #${sale.sale_number}`}
            pageActions={
                <Button variant="outline" size="sm" onClick={() => router.visit(route('pos.orders'))}>
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={`${t('POS Sale')} #${sale.sale_number}`} />

            <div className="space-y-4">
                {/* Main info card */}
                <Card>
                    <CardContent className="p-5">
                        <div className={`grid grid-cols-1 gap-5 ${hasAddress ? 'lg:grid-cols-3' : 'lg:grid-cols-2'}`}>

                            {/* Left: Sale info + Customer */}
                            <div className="border rounded-lg p-2 space-y-2 text-sm">
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Sale #')}</span>
                                        <span className="font-medium">{sale.sale_number}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Status')}</span>
                                        <span className={getStatusBadgeClasses(sale.status || 'completed')}>
                                            {t((sale.status || 'completed').charAt(0).toUpperCase() + (sale.status || 'completed').slice(1))}
                                        </span>
                                    </div>
                                </div>
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Customer')}</span>
                                        <span className="font-medium">{sale.customer?.name || t('Walk-in Customer')}</span>
                                    </div>
                                    {sale.customer?.email && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Email')}</span>
                                            <span>{sale.customer.email}</span>
                                        </div>
                                    )}
                                    {sale.customer?.phone && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Phone')}</span>
                                            <span>{sale.customer.phone}</span>
                                        </div>
                                    )}
                                </div>
                                {sale.warehouse?.name && (
                                    <div className="rounded p-2 space-y-1.5">
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Warehouse')}</span>
                                            <span>{sale.warehouse.name}</span>
                                        </div>
                                    </div>
                                )}
                                {sale.notes && (
                                    <div className="bg-gray-50 rounded p-2 text-sm">
                                        <span className="font-medium">{t('Notes')}: </span>
                                        <span className="text-muted-foreground">{sale.notes}</span>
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

                            {/* Right: Dates + Totals + Actions */}
                            <div className="border rounded-lg p-2 space-y-2 text-sm">
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Sale Date')}</span>
                                        <span className="font-medium text-gray-700">{formatDate(sale.pos_date || sale.created_at)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Items')}</span>
                                        <span className="font-medium text-gray-700">{sale.items.length}</span>
                                    </div>
                                </div>
                                <div className="rounded p-2 space-y-1.5">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{t('Subtotal')}</span>
                                        <span className="font-medium text-gray-700">{formatCurrency(sale.subtotal || 0)}</span>
                                    </div>
                                    {(sale.discount_amount ?? 0) > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Discount')}</span>
                                            <span className="font-medium text-green-600">-{formatCurrency(sale.discount_amount || 0)}</span>
                                        </div>
                                    )}
                                    {(sale.tax_amount ?? 0) > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">{t('Tax')}</span>
                                            <span className="font-medium text-gray-700">{formatCurrency(sale.tax_amount || 0)}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between border-t pt-1.5">
                                        <span className="font-semibold text-gray-900">{t('Total')}</span>
                                        <span className="font-bold text-lg text-gray-900">{formatCurrency(sale.total_amount || 0)}</span>
                                    </div>
                                </div>
                                <div className="rounded p-2 flex flex-wrap gap-2 justify-end">
                                    {auth.user?.permissions?.includes('view-pos-orders') && (
                                        <Button variant="outline" size="sm" onClick={() => window.open(route('pos-orders.print', sale.id) + '?download=pdf', '_blank')}>
                                            <Download className="h-4 w-4" />
                                            {t('Download PDF')}
                                        </Button>
                                    )}
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Items card */}
                <Card>
                    <CardContent className="p-0">
                        <div className="px-5 py-3 border-b">
                            <h3 className="text-sm font-semibold">{t('Sale Items')}</h3>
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
                                    {sale.items?.map((item, index) => (
                                        <tr key={index} className="hover:bg-gray-50/50">
                                            <td className="px-4 py-2.5">
                                                <div className="font-medium">{item.product?.name}</div>
                                                {item.product?.sku && <div className="text-xs text-muted-foreground">SKU: {item.product.sku}</div>}
                                                {item.product?.description && <div className="text-xs text-muted-foreground mt-0.5">{item.product.description}</div>}
                                            </td>
                                            <td className="px-4 py-2.5 text-right">{item.quantity}</td>
                                            <td className="px-4 py-2.5 text-right">{formatCurrency(item.price)}</td>
                                            <td className="px-4 py-2.5 text-right">
                                                {item.item_discount_amount > 0 ? (
                                                    <div className="text-xs text-muted-foreground">-{formatCurrency(item.item_discount_amount)}</div>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-2.5 text-right">
                                                {item.taxes && item.taxes.length > 0 ? (
                                                    <div>
                                                        {item.taxes.map((tax, i) => (
                                                            <div key={i} className="text-xs">{tax.tax_name} ({tax.rate}%)</div>
                                                        ))}
                                                        <div className="text-xs text-muted-foreground">{formatCurrency(item.tax_amount)}</div>
                                                    </div>
                                                ) : item.tax_amount > 0 ? (
                                                    <div className="text-xs text-muted-foreground">{formatCurrency(item.tax_amount)}</div>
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
                                    <span className="font-medium text-gray-700">{formatCurrency(sale.subtotal || 0)}</span>
                                </div>
                                {(sale.discount_amount ?? 0) > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Discount')}</span>
                                        <span className="font-medium text-red-600">-{formatCurrency(sale.discount_amount || 0)}</span>
                                    </div>
                                )}
                                {(sale.tax_amount ?? 0) > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <span>{t('Tax')}</span>
                                        <span className="font-medium text-gray-700">{formatCurrency(sale.tax_amount || 0)}</span>
                                    </div>
                                )}
                                <div className="flex justify-between border-t pt-2">
                                    <span className="font-semibold text-gray-900">{t('Total Amount')}</span>
                                    <span className="font-bold text-base text-gray-900">{formatCurrency(sale.total_amount || 0)}</span>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
