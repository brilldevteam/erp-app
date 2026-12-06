import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { LineChart } from '@/components/charts';
import { formatCurrency, formatDate, getImagePath } from '@/utils/helpers';
import { AlertTriangle, Boxes, CircleDollarSign, Monitor, Package, ReceiptText, RotateCcw, ShoppingCart, UserRound, Users } from 'lucide-react';

interface PosProps {
    stats: { total_sales: number; total_revenue: number; avg_transaction: number; total_products: number; total_customers: number; walk_in_sales: number; registered_customer_sales: number; completed_sales: number; pending_sales: number; cancelled_sales: number; total_returns: number; returns_amount: number; sold_items: number };
    topProducts: Array<{ name: string; image?: string | null; total_quantity: number; total_revenue: number }>;
    recentSales: Array<{ id: number; sale_number: string; total: number; created_at: string; status: string; product_name: string; product_image?: string | null; items_count: number; customer?: { name: string }; warehouse?: { name: string } }>;
    recentReturns: Array<{ id: number; return_number: string; total_amount: number; status: string; customer?: { name: string } }>;
    last10DaysSales: Array<{ date: string; sales: number; orders: number }>;
    outOfStockProductsList: Array<{ product_name: string; sku: string; warehouse_name: string; stock: number; image?: string | null }>;
    counterWiseSales: Array<{ counter_name: string; counter_code: string; today_sales: number; today_revenue: number }>;
    weeklyTopCustomers: Array<{ id: number; name: string; email: string; avatar?: string | null; orders_count: number; total_spent: number }>;
}

const orderStatus: Record<string, string> = {
    completed: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300',
    pending: 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300',
    cancelled: 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300',
};

export default function PosIndex(props: PosProps) {
    const { stats, topProducts, recentSales, recentReturns, last10DaysSales, outOfStockProductsList, counterWiseSales, weeklyTopCustomers } = props;
    const { t } = useTranslation();
    const returnRate = stats.total_sales ? (stats.total_returns / stats.total_sales) * 100 : 0;
    const salesTotal = Math.max(1, Number(stats.total_sales || 0));
    const cards = [
        { label: t('Revenue'), period: t('All time'), description: t('All recorded POS payments, before returns'), value: formatCurrency(stats.total_revenue), icon: CircleDollarSign, footLabel: t('Total Orders'), footValue: stats.total_sales, card: 'border-amber-200 bg-amber-50 hover:border-amber-300 dark:border-amber-900/60 dark:bg-amber-950/30', iconBox: 'bg-amber-500 shadow-amber-500/30', line: 'border-amber-200/80 dark:border-amber-900/60' },
        { label: t('Customers'), period: t('Current total'), description: t('Registered customers in your account'), value: stats.total_customers, icon: Users, footLabel: t('Walk-in Sales'), footValue: stats.walk_in_sales, card: 'border-emerald-200 bg-emerald-50 hover:border-emerald-300 dark:border-emerald-900/60 dark:bg-emerald-950/30', iconBox: 'bg-emerald-500 shadow-emerald-500/30', line: 'border-emerald-200/80 dark:border-emerald-900/60' },
        { label: t('Units Sold'), period: t('All time'), description: t('Total quantity recorded across POS sales'), value: Number(stats.sold_items || 0).toLocaleString(), icon: Boxes, footLabel: t('Total Products'), footValue: stats.total_products, card: 'border-sky-200 bg-sky-50 hover:border-sky-300 dark:border-sky-900/60 dark:bg-sky-950/30', iconBox: 'bg-sky-500 shadow-sky-500/30', line: 'border-sky-200/80 dark:border-sky-900/60' },
        { label: t('Avg Order Value'), period: t('All time'), description: t('Total revenue divided by total orders'), value: formatCurrency(stats.avg_transaction), icon: ReceiptText, footLabel: t('Registered Sales'), footValue: stats.registered_customer_sales, card: 'border-violet-200 bg-violet-50 hover:border-violet-300 dark:border-violet-900/60 dark:bg-violet-950/30', iconBox: 'bg-violet-500 shadow-violet-500/30', line: 'border-violet-200/80 dark:border-violet-900/60' },
        { label: t('Return Rate'), period: t('All time'), description: t('Return records divided by total orders'), value: `${returnRate.toFixed(2)}%`, icon: RotateCcw, footLabel: t('Returned Amount'), footValue: formatCurrency(stats.returns_amount), card: 'border-rose-200 bg-rose-50 hover:border-rose-300 dark:border-rose-900/60 dark:bg-rose-950/30', iconBox: 'bg-rose-500 shadow-rose-500/30', line: 'border-rose-200/80 dark:border-rose-900/60' },
    ];

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('POS') }]} pageTitle={t('POS Dashboard')}>
            <Head title={t('POS Dashboard')} />
            <div className="neumorphic-dashboard space-y-5 [&_.lucide:not(.stat-icon)]:!text-black dark:[&_.lucide:not(.stat-icon)]:!text-white [&_[data-slot=card]]:rounded-2xl [&_[data-slot=card]]:border-border/60 [&_[data-slot=card]]:shadow-[0_6px_24px_rgba(15,23,42,0.05)] dark:[&_[data-slot=card]]:shadow-none">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
                    {cards.map((card) => { const Icon = card.icon; return <Card key={card.label} className={`transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md ${card.card}`}><CardContent className="p-4"><div className="flex items-center justify-between gap-2"><span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-white shadow-md ${card.iconBox}`}><Icon className="stat-icon h-4 w-4 !text-white" /></span><span className="rounded-full bg-background/70 px-2 py-1 text-[10px] font-medium text-muted-foreground">{card.period}</span></div><p className="mt-3 truncate text-base font-bold"><span className="tabular-nums">{card.value}</span> {card.label}</p><p className="mb-3 mt-1 text-[11px] text-muted-foreground">{card.description}</p><div className={`flex items-center justify-between gap-2 border-t pt-2.5 text-[11px] text-muted-foreground ${card.line}`}><span className="truncate">{card.footLabel}</span><span className="shrink-0 font-semibold tabular-nums text-foreground">{card.footValue}</span></div></CardContent></Card>; })}
                </div>

                <div className="grid grid-cols-1 gap-5 xl:grid-cols-12">
                    <Card className="border-border/70 shadow-sm xl:col-span-8">
                        <CardHeader className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 space-y-0 pb-1"><div><CardTitle className="text-base">{t('Summary')}</CardTitle><p className="mt-1 text-xs text-muted-foreground">{t('Revenue and order trends')}</p></div><span className="rounded-lg border px-3 py-1.5 text-xs text-muted-foreground">{t('Last 10 days')}</span></CardHeader>
                        <CardContent className="pt-3"><LineChart data={last10DaysSales} height={300} showTooltip showGrid lines={[{ dataKey: 'sales', color: '#0f9f7f', name: t('Revenue') }, { dataKey: 'orders', color: '#84cc16', name: t('Orders') }]} xAxisKey="date" showLegend /></CardContent>
                    </Card>

                    <Card className="border-border/70 shadow-sm xl:col-span-4">
                        <CardHeader className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 space-y-0"><CardTitle className="text-base">{t('Most Selling Products')}</CardTitle><Link href={route('pos.reports.products')} className="text-xs font-semibold text-primary">{t('View all')}</Link></CardHeader>
                        <CardContent className="space-y-2">{topProducts.length ? topProducts.slice(0, 5).map((product, index) => <div key={`${product.name}-${index}`} className="flex items-center gap-3 rounded-xl p-2.5 transition hover:bg-muted/60"><ProductThumb image={product.image} name={product.name} /><div className="min-w-0 flex-1"><p className="truncate text-sm font-semibold">{product.name}</p><p className="text-xs text-muted-foreground">{formatCurrency(product.total_revenue)}</p></div><span className="rounded-lg bg-muted px-2 py-1 text-xs font-bold">{product.total_quantity} {t('sales')}</span></div>) : <Empty icon={Package} text={t('No product data')} />}</CardContent>
                    </Card>

                    <Card className="overflow-hidden border-border/70 shadow-sm xl:col-span-8">
                        <CardHeader className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 space-y-0"><CardTitle className="text-base">{t('Recent Orders')}</CardTitle><Link href={route('pos.orders')} className="text-xs font-semibold text-primary">{t('View all')}</Link></CardHeader>
                        <CardContent className="overflow-x-auto p-0"><table className="w-full min-w-[680px] text-left text-sm"><thead className="border-y bg-muted/35 text-xs text-muted-foreground"><tr><th className="px-6 py-3 font-medium">{t('Product')}</th><th className="px-4 py-3 font-medium">{t('Customer')}</th><th className="px-4 py-3 font-medium">{t('Order ID')}</th><th className="px-4 py-3 font-medium">{t('Date')}</th><th className="px-4 py-3 font-medium">{t('Amount')}</th><th className="px-4 py-3 font-medium">{t('Status')}</th></tr></thead><tbody className="divide-y">{recentSales.length ? recentSales.slice(0, 6).map((sale) => <tr key={sale.id} className="transition hover:bg-muted/30"><td className="px-6 py-3"><div className="flex items-center gap-2"><ProductThumb image={sale.product_image} name={sale.product_name} size="sm" /><span className="max-w-[150px] truncate font-medium">{sale.product_name}{sale.items_count > 1 ? ` +${sale.items_count - 1}` : ''}</span></div></td><td className="px-4 py-3 text-muted-foreground">{sale.customer?.name || t('Walk-in Customer')}</td><td className="px-4 py-3 text-muted-foreground">{sale.sale_number}</td><td className="px-4 py-3 text-muted-foreground">{formatDate(sale.created_at)}</td><td className="px-4 py-3 font-semibold">{formatCurrency(sale.total)}</td><td className="px-4 py-3"><span className={`rounded-full px-2 py-1 text-[11px] font-semibold ${orderStatus[sale.status] || orderStatus.completed}`}>{t(sale.status || 'Completed')}</span></td></tr>) : <tr><td colSpan={6}><Empty icon={ShoppingCart} text={t('No recent orders')} /></td></tr>}</tbody></table></CardContent>
                    </Card>

                    <Card className="border-border/70 shadow-sm xl:col-span-4">
                        <CardHeader className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 space-y-0"><div><CardTitle className="text-base">{t('Sales Overview')}</CardTitle><p className="mt-1 text-xs text-muted-foreground">{t('All time · orders by customer type')}</p></div><Users className="h-4 w-4" /></CardHeader>
                        <CardContent className="space-y-5">
                            <div className="grid grid-cols-2 gap-3">
                                <div className="rounded-xl border bg-muted/25 p-3"><p className="text-xs text-muted-foreground">{t('Total Orders')}</p><p className="mt-1 break-words text-xl font-bold tabular-nums">{stats.total_sales}</p></div>
                                <div className="rounded-xl border bg-muted/25 p-3"><p className="text-xs text-muted-foreground">{t('Avg Order Value')}</p><p className="mt-1 break-words text-xl font-bold tabular-nums">{formatCurrency(stats.avg_transaction)}</p></div>
                            </div>
                            <div className="space-y-4">{[
                                { label: t('Walk-in Sales'), value: stats.walk_in_sales, color: 'bg-primary' },
                                { label: t('Registered Customer Sales'), value: stats.registered_customer_sales, color: 'bg-emerald-500' },
                            ].map((item) => {
                                const percentage = Math.min(100, Math.max(0, item.value / salesTotal * 100));
                                return <div key={item.label}>
                                    <div className="mb-1.5 flex items-center justify-between gap-2 text-xs"><span className="text-muted-foreground">{item.label}</span><strong className="shrink-0 tabular-nums">{item.value} · {percentage.toFixed(1)}%</strong></div>
                                    <div role="progressbar" aria-label={item.label} aria-valuemin={0} aria-valuemax={100} aria-valuenow={percentage} className="h-2 overflow-hidden rounded-full bg-muted"><div className={`h-full rounded-full ${item.color}`} style={{ width: `${percentage}%` }} /></div>
                                </div>;
                            })}</div>
                        </CardContent>
                    </Card>
                </div>

                <div className="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-4">
                    <OperationalCard title={t('Billing Counters')} icon={Monitor} link={route('pos.billing-counters')}>
                        {counterWiseSales.length ? counterWiseSales.slice(0, 4).map((counter) => <Row key={counter.counter_code} title={counter.counter_name} note={`${counter.today_sales} ${t('sales')} · ${counter.counter_code}`} value={formatCurrency(counter.today_revenue)} />) : <Empty icon={Monitor} text={t('No active counters')} />}
                    </OperationalCard>
                    <OperationalCard title={t('Low Stock Alerts')} icon={AlertTriangle}>
                        {outOfStockProductsList.length ? outOfStockProductsList.slice(0, 4).map((item, index) => <Row key={`${item.sku}-${index}`} title={item.product_name} note={item.warehouse_name} value={`${Number(item.stock)} ${t('left')}`} danger={Number(item.stock) === 0} image={item.image || null} />) : <Empty icon={Package} text={t('Stock levels are healthy')} />}
                    </OperationalCard>
                    <OperationalCard title={t('Recent Returns')} icon={RotateCcw} link={route('pos.returns.index')}>
                        {recentReturns.length ? recentReturns.slice(0, 4).map((item) => <Row key={item.id} title={item.return_number} note={item.customer?.name || t('Walk-in Customer')} value={`-${formatCurrency(item.total_amount)}`} danger />) : <Empty icon={RotateCcw} text={t('No recent returns')} />}
                    </OperationalCard>
                    <OperationalCard title={t('Weekly Top Customers')} icon={UserRound}>
                        {weeklyTopCustomers.length ? weeklyTopCustomers.slice(0, 4).map((customer) => <div key={customer.id} className="flex items-center gap-3 px-6 py-3"><Avatar className="h-9 w-9 shrink-0 border"><AvatarImage src={getImagePath(customer.avatar || 'avatar.png')} alt={customer.name} className="object-cover" /><AvatarFallback className="bg-primary/10 text-xs font-semibold text-primary">{customer.name?.charAt(0)?.toUpperCase() || 'C'}</AvatarFallback></Avatar><div className="min-w-0 flex-1"><p className="truncate text-sm font-medium">{customer.name}</p><p className="text-xs text-muted-foreground">{customer.orders_count} {t('orders')}</p></div><span className="text-xs font-bold text-emerald-600">{formatCurrency(customer.total_spent)}</span></div>) : <Empty icon={Users} text={t('No registered customer activity this week')} />}
                    </OperationalCard>
                </div>

            </div>
        </AuthenticatedLayout>
    );
}

function OperationalCard({ title, icon: Icon, link, children }: { title: string; icon: typeof Monitor; link?: string; children: React.ReactNode }) {
    return <Card className="border-border/70 shadow-sm"><CardHeader className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 space-y-0"><CardTitle className="grid min-w-0 grid-cols-[auto_minmax(0,1fr)] items-center gap-2 text-start text-base"><Icon className="h-4 w-4 shrink-0 text-lime-600" /><span className="min-w-0 break-words">{title}</span></CardTitle>{link && <Link href={link} className="whitespace-nowrap text-xs font-semibold text-primary">View all</Link>}</CardHeader><CardContent className="divide-y p-0">{children}</CardContent></Card>;
}

function Row({ title, note, value, danger = false, image }: { title: string; note: string; value: string; danger?: boolean; image?: string | null }) {
    return <div className="flex items-center gap-3 px-6 py-3">{image !== undefined && <ProductThumb image={image} name={title} size="sm" />}<div className="min-w-0 flex-1"><p className="truncate text-sm font-medium">{title}</p><p className="truncate text-xs text-muted-foreground">{note}</p></div><span className={`text-xs font-bold ${danger ? 'text-rose-500' : 'text-emerald-600'}`}>{value}</span></div>;
}

function ProductThumb({ image, name, size = 'md' }: { image?: string | null; name: string; size?: 'sm' | 'md' }) {
    const dimensions = size === 'sm' ? 'h-8 w-8 rounded-lg' : 'h-10 w-10 rounded-xl';
    return <div className={`relative grid shrink-0 place-items-center overflow-hidden border bg-lime-50 text-lime-600 dark:bg-lime-950/40 ${dimensions}`}><Package className="h-4 w-4" />{image && <img src={getImagePath(image)} alt={name} className="absolute inset-0 h-full w-full object-cover" onError={(event) => { event.currentTarget.style.display = 'none'; }} />}</div>;
}

function Empty({ icon: Icon, text }: { icon: typeof Package; text: string }) {
    return <div className="grid min-h-28 place-items-center p-6 text-center text-muted-foreground"><div><Icon className="mx-auto mb-2 h-7 w-7 opacity-40" /><p className="text-xs">{text}</p></div></div>;
}
