import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { LineChart } from '@/components/charts';
import { formatCurrency, formatDate, getImagePath } from '@/utils/helpers';
import { Boxes, CircleDollarSign, Package, ReceiptText, RotateCcw, ShoppingCart, TrendingUp } from 'lucide-react';

interface ClientDashboardProps {
    stats: { total_purchases: number; total_spent: number; avg_order_value: number; total_units: number; unique_products: number; total_returns: number; returned_amount: number };
    recentPurchases: Array<{ id: number; sale_number: string; total: number; created_at: string; status: string; product_name: string; product_image?: string | null; items_count: number; warehouse?: { name: string } }>;
    purchasedProducts: Array<{ name: string; sku: string; image?: string | null; total_quantity: number; total_spent: number; orders_count: number }>;
    monthlySpending: Array<{ month: string; spending: number }>;
}

const statusStyle: Record<string, string> = {
    completed: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300',
    pending: 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300',
    cancelled: 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300',
};

export default function ClientDashboard({ stats, recentPurchases, purchasedProducts, monthlySpending }: ClientDashboardProps) {
    const { t } = useTranslation();
    const cards = [
        { label: t('Purchases'), value: stats.total_purchases, icon: ShoppingCart, footLabel: t('Total Spent'), footValue: formatCurrency(stats.total_spent), card: 'border-sky-200 bg-sky-50 hover:border-sky-300 dark:border-sky-900/60 dark:bg-sky-950/30', iconBox: 'bg-sky-500 shadow-sky-500/30', line: 'border-sky-200/80 dark:border-sky-900/60' },
        { label: t('Total Spent'), value: formatCurrency(stats.total_spent), icon: CircleDollarSign, footLabel: t('Avg Order'), footValue: formatCurrency(stats.avg_order_value), card: 'border-emerald-200 bg-emerald-50 hover:border-emerald-300 dark:border-emerald-900/60 dark:bg-emerald-950/30', iconBox: 'bg-emerald-500 shadow-emerald-500/30', line: 'border-emerald-200/80 dark:border-emerald-900/60' },
        { label: t('Units Purchased'), value: Number(stats.total_units || 0).toLocaleString(), icon: Boxes, footLabel: t('Unique Products'), footValue: stats.unique_products, card: 'border-violet-200 bg-violet-50 hover:border-violet-300 dark:border-violet-900/60 dark:bg-violet-950/30', iconBox: 'bg-violet-500 shadow-violet-500/30', line: 'border-violet-200/80 dark:border-violet-900/60' },
        { label: t('Avg Order Value'), value: formatCurrency(stats.avg_order_value), icon: TrendingUp, footLabel: t('Across Orders'), footValue: stats.total_purchases, card: 'border-amber-200 bg-amber-50 hover:border-amber-300 dark:border-amber-900/60 dark:bg-amber-950/30', iconBox: 'bg-amber-500 shadow-amber-500/30', line: 'border-amber-200/80 dark:border-amber-900/60' },
        { label: t('Returns'), value: stats.total_returns, icon: RotateCcw, footLabel: t('Returned Amount'), footValue: formatCurrency(stats.returned_amount), card: 'border-rose-200 bg-rose-50 hover:border-rose-300 dark:border-rose-900/60 dark:bg-rose-950/30', iconBox: 'bg-rose-500 shadow-rose-500/30', line: 'border-rose-200/80 dark:border-rose-900/60' },
    ];

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('POS') }]} pageTitle={t('My POS Dashboard')}>
            <Head title={t('My POS Dashboard')} />
            <div className="neumorphic-dashboard space-y-5 [&_.lucide:not(.stat-icon)]:!text-black dark:[&_.lucide:not(.stat-icon)]:!text-white [&_[data-slot=card]]:rounded-2xl [&_[data-slot=card]]:border-border/60 [&_[data-slot=card]]:shadow-[0_6px_24px_rgba(15,23,42,0.05)] dark:[&_[data-slot=card]]:shadow-none">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
                    {cards.map((card) => { const Icon = card.icon; return <Card key={card.label} className={`transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md ${card.card}`}><CardContent className="p-4"><span className={`flex h-9 w-9 items-center justify-center rounded-xl text-white shadow-md ${card.iconBox}`}><Icon className="stat-icon h-4 w-4 !text-white" /></span><p className="mb-3 mt-3 truncate text-lg font-bold leading-tight"><span className="tabular-nums">{card.value}</span> {card.label}</p><div className={`flex items-center justify-between gap-2 border-t pt-2.5 text-xs text-muted-foreground ${card.line}`}><span className="truncate">{card.footLabel}</span><span className="shrink-0 font-semibold tabular-nums text-foreground">{card.footValue}</span></div></CardContent></Card>; })}
                </div>

                <div className="grid grid-cols-1 gap-5 xl:grid-cols-12">
                    <Card className="xl:col-span-8"><CardHeader><CardTitle className="text-lg font-bold">{t('My Spending Trend')}</CardTitle><p className="text-sm text-muted-foreground">{t('Daily spending for the last 10 days')}</p></CardHeader><CardContent><LineChart data={monthlySpending} height={300} showTooltip showGrid lines={[{ dataKey: 'spending', color: '#0f9f7f', name: t('Daily Spending') }]} xAxisKey="month" showLegend /></CardContent></Card>
                    <Card className="xl:col-span-4"><CardHeader><CardTitle className="text-lg font-bold">{t('Purchase Summary')}</CardTitle></CardHeader><CardContent className="space-y-3">
                        <SummaryRow label={t('Total Orders')} value={stats.total_purchases} />
                        <SummaryRow label={t('Unique Products')} value={stats.unique_products} />
                        <SummaryRow label={t('Total Units')} value={Number(stats.total_units || 0).toLocaleString()} />
                        <SummaryRow label={t('Average Order')} value={formatCurrency(stats.avg_order_value)} />
                        <SummaryRow label={t('Total Returns')} value={stats.total_returns} danger={stats.total_returns > 0} />
                    </CardContent></Card>

                    <Card className="xl:col-span-5"><CardHeader><CardTitle className="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-2 text-start text-lg font-bold"><Package className="h-5 w-5 shrink-0" /><span>{t('My Purchased Products')}</span></CardTitle></CardHeader><CardContent className="space-y-2">
                        {purchasedProducts.length ? purchasedProducts.slice(0, 8).map((product, index) => <div key={`${product.sku}-${index}`} className="flex items-center gap-3 rounded-xl p-2.5 transition hover:bg-muted/50"><ProductThumb image={product.image} name={product.name} /><div className="min-w-0 flex-1"><p className="truncate text-sm font-semibold">{product.name}</p><p className="text-xs text-muted-foreground">{product.total_quantity} {t('units')} · {product.orders_count} {t('orders')}</p></div><span className="text-xs font-bold text-emerald-600">{formatCurrency(product.total_spent)}</span></div>) : <Empty icon={Package} title={t('No purchases yet')} text={t('Purchased products will appear here')} />}
                    </CardContent></Card>

                    <Card className="overflow-hidden xl:col-span-7"><CardHeader><CardTitle className="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-2 text-start text-lg font-bold"><ReceiptText className="h-5 w-5 shrink-0" /><span>{t('Recent Transactions')}</span></CardTitle></CardHeader><CardContent className="overflow-x-auto p-0"><table className="w-full min-w-[620px] text-left text-sm"><thead className="border-y bg-muted/35 text-xs text-muted-foreground"><tr><th className="px-6 py-3 font-medium">{t('Product')}</th><th className="px-4 py-3 font-medium">{t('Order')}</th><th className="px-4 py-3 font-medium">{t('Warehouse')}</th><th className="px-4 py-3 font-medium">{t('Date')}</th><th className="px-4 py-3 font-medium">{t('Amount')}</th><th className="px-4 py-3 font-medium">{t('Status')}</th></tr></thead><tbody className="divide-y">{recentPurchases.length ? recentPurchases.map((purchase) => <tr key={purchase.id} className="transition hover:bg-muted/30"><td className="px-6 py-3"><div className="flex items-center gap-2"><ProductThumb image={purchase.product_image} name={purchase.product_name} size="sm" /><span className="max-w-[140px] truncate font-medium">{purchase.product_name}{purchase.items_count > 1 ? ` +${purchase.items_count - 1}` : ''}</span></div></td><td className="px-4 py-3 text-primary">{purchase.sale_number}</td><td className="px-4 py-3 text-muted-foreground">{purchase.warehouse?.name || '-'}</td><td className="px-4 py-3 text-muted-foreground">{formatDate(purchase.created_at)}</td><td className="px-4 py-3 font-semibold">{formatCurrency(purchase.total)}</td><td className="px-4 py-3"><span className={`rounded-full px-2 py-1 text-[11px] font-semibold ${statusStyle[purchase.status] || statusStyle.completed}`}>{t(purchase.status || 'Completed')}</span></td></tr>) : <tr><td colSpan={6}><Empty icon={ShoppingCart} title={t('No recent purchases')} text={t('Transactions will appear here')} /></td></tr>}</tbody></table></CardContent></Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}

function SummaryRow({ label, value, danger = false }: { label: string; value: React.ReactNode; danger?: boolean }) {
    return <div className="flex items-center justify-between rounded-xl border bg-muted/20 px-4 py-3"><span className="text-sm text-muted-foreground">{label}</span><strong className={danger ? 'text-rose-500' : 'text-foreground'}>{value}</strong></div>;
}

function ProductThumb({ image, name, size = 'md' }: { image?: string | null; name: string; size?: 'sm' | 'md' }) {
    const dimensions = size === 'sm' ? 'h-8 w-8 rounded-lg' : 'h-10 w-10 rounded-xl';
    return <div className={`relative grid shrink-0 place-items-center overflow-hidden border bg-muted ${dimensions}`}><Package className="h-4 w-4" />{image && <img src={getImagePath(image)} alt={name} className="absolute inset-0 h-full w-full object-cover" onError={(event) => { event.currentTarget.style.display = 'none'; }} />}</div>;
}

function Empty({ icon: Icon, title, text }: { icon: typeof Package; title: string; text: string }) {
    return <div className="grid min-h-36 place-items-center p-6 text-center text-muted-foreground"><div><Icon className="mx-auto mb-2 h-8 w-8 opacity-40" /><p className="text-sm font-medium text-foreground">{title}</p><p className="mt-1 text-xs">{text}</p></div></div>;
}
