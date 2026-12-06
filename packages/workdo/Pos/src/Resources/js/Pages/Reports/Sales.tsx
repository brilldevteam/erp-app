import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { formatDate, formatCurrency } from '@/utils/helpers';
import { BarChart3, TrendingUp, DollarSign, Tag, RotateCcw, TrendingDown } from 'lucide-react';
import { BarChart as RechartsBarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer, PieChart, Pie, Cell, LineChart, Line } from 'recharts';
import { DataTable } from "@/components/ui/data-table";
import NoRecordsFound from '@/components/no-records-found';
import { LineChart as CustomLineChart } from '@/components/charts/LineChart';
import { BarChart as CustomBarChart } from '@/components/charts/BarChart';

interface SalesReportProps {
    salesData: {
        data: Array<{
            id: number;
            sale_number: string;
            total: number;
            pos_date: string;
            sale_date?: string;
            customer?: { name: string };
            warehouse?: { name: string };
            payment?: { amount: number; discount: number; discount_amount: number };
        }>;
        links?: Array<{ url: string | null; label: string; active: boolean }>;
        total?: number;
    };
    dailySales?: Array<{ date: string; sales: number; count: number }>;
    monthlySales?: Array<{ month: string; sales: number; count: number }>;
    warehouseSales?: Array<{ name: string; sales: number; count: number }>;
    summary?: { sales_count: number; gross: number; discount: number; net: number; average: number };
    warehouses?: Array<{ id: number; name: string }>;
    filters?: { date_from: string; date_to: string; warehouse_id: string };
    discountData?: Array<{
        product_name: string;
        sku: string;
        total_discount_given: number;
        total_revenue: number;
    }>;
    monthlyDiscounts?: Array<{ month: string; discount_amount: number }>;
    returnData?: Array<{
        product_name: string;
        sku: string;
        total_returns: number;
        total_return_amount: number;
    }>;
    monthlyReturns?: Array<{ month: string; return_amount: number; return_count: number }>;
    returnStats?: {
        total_returns: number;
        total_return_amount: number;
    };
}

export default function SalesReport({ salesData, dailySales, monthlySales, warehouseSales, summary, warehouses = [], filters, discountData, monthlyDiscounts, returnData, monthlyReturns, returnStats }: SalesReportProps) {
    const { t } = useTranslation();
    const [dateFrom, setDateFrom] = useState(filters?.date_from || '');
    const [dateTo, setDateTo] = useState(filters?.date_to || '');
    const [warehouseId, setWarehouseId] = useState(filters?.warehouse_id || 'all');

    const applyFilters = () => {
        router.get(route('pos.reports.sales'), {
            date_from: dateFrom || undefined,
            date_to: dateTo || undefined,
            warehouse_id: warehouseId !== 'all' ? warehouseId : undefined,
        }, { preserveState: true, preserveScroll: true });
    };

    const clearFilters = () => {
        setWarehouseId('all');
        router.get(route('pos.reports.sales'));
    };

    const cards = [
        { label: t('Net Sales'), value: formatCurrency(summary?.net ?? 0) },
        { label: t('Number of Sales'), value: String(summary?.sales_count ?? 0) },
        { label: t('Discounts'), value: formatCurrency(summary?.discount ?? 0) },
        { label: t('Average Sale'), value: formatCurrency(summary?.average ?? 0) },
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('POS'), url: route('pos.index') },
                { label: t('Sales Report') }
            ]}
            pageTitle={t('Sales Report')}
        >
            <Head title={t('Sales Report')} />

            <Card className="mb-6">
                <CardContent className="pt-6">
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-4 md:items-end">
                        <div className="space-y-2">
                            <Label htmlFor="date_from">{t('From')}</Label>
                            <Input id="date_from" type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="date_to">{t('To')}</Label>
                            <Input id="date_to" type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} />
                        </div>
                        <div className="space-y-2">
                            <Label>{t('Warehouse')}</Label>
                            <Select value={warehouseId} onValueChange={setWarehouseId}>
                                <SelectTrigger>
                                    <SelectValue placeholder={t('All Warehouses')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('All Warehouses')}</SelectItem>
                                    {warehouses.map((warehouse) => (
                                        <SelectItem key={warehouse.id} value={String(warehouse.id)}>{warehouse.name}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="flex gap-2">
                            <Button onClick={applyFilters}>{t('Apply')}</Button>
                            <Button variant="outline" onClick={clearFilters}>{t('Clear')}</Button>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <div className="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
                {cards.map((card) => (
                    <Card key={card.label}>
                        <CardContent className="pt-6">
                            <p className="text-sm text-muted-foreground">{card.label}</p>
                            <p className="mt-1 text-2xl font-semibold">{card.value}</p>
                        </CardContent>
                    </Card>
                ))}
            </div>

            <Tabs defaultValue="daily" className="w-full">
                    <TabsList className="grid w-full grid-cols-3 md:grid-cols-6">
                        <TabsTrigger value="daily">{t('Daily Sales')}</TabsTrigger>
                        <TabsTrigger value="monthly">{t('Monthly Sales')}</TabsTrigger>
                        <TabsTrigger value="warehouse">{t('Warehouse Sales')}</TabsTrigger>
                        <TabsTrigger value="discounts">{t('Discounts')}</TabsTrigger>
                        <TabsTrigger value="returns">{t('Returns')}</TabsTrigger>
                        <TabsTrigger value="list">{t('Sales List')}</TabsTrigger>
                    </TabsList>

                <TabsContent value="daily" className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('Daily Sales Performance')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CustomBarChart
                                data={dailySales || []}
                                dataKey="sales"
                                xAxisKey="date"
                                color="#8884d8"
                                height={400}
                                showTooltip={true}
                            />
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="monthly" className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('Monthly Sales Performance')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CustomBarChart
                                data={monthlySales || []}
                                dataKey="sales"
                                xAxisKey="month"
                                color="#00C49F"
                                height={400}
                                showTooltip={true}
                            />
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="warehouse" className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">{t('Warehouse Sales Comparison')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CustomBarChart
                                data={warehouseSales || []}
                                dataKey="sales"
                                xAxisKey="name"
                                color="#ff7300"
                                height={400}
                                showTooltip={true}
                            />
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="discounts" className="space-y-6">
                    {/* Discount Summary Cards */}
                    <div className="grid gap-4 md:grid-cols-3">
                        <Card className="relative overflow-hidden bg-gradient-to-r from-red-50 to-red-100 dark:from-red-950 dark:to-red-900 border-red-200 dark:border-red-800">
                            <div className="absolute top-2 right-2">
                                <Tag className="h-5 w-5 text-red-700 dark:text-red-400 opacity-80" />
                            </div>
                            <CardHeader className="text-center space-y-0 pb-1 pt-3">
                                <div className="text-2xl font-bold text-red-700 dark:text-red-400">
                                    {formatCurrency(discountData?.reduce((sum, d) => sum + (Number(d.total_discount_given) || 0), 0) || 0)}
                                </div>
                            </CardHeader>
                            <CardContent className="text-center pt-1 pb-3">
                                <CardTitle className="text-sm font-medium text-red-700 dark:text-red-400">{t('Total Discount Given')}</CardTitle>
                            </CardContent>
                        </Card>
                        <Card className="relative overflow-hidden bg-gradient-to-r from-green-50 to-green-100 dark:from-green-950 dark:to-green-900 border-green-200 dark:border-green-800">
                            <div className="absolute top-2 right-2">
                                <DollarSign className="h-5 w-5 text-green-700 dark:text-green-400 opacity-80" />
                            </div>
                            <CardHeader className="text-center space-y-0 pb-1 pt-3">
                                <div className="text-2xl font-bold text-green-700 dark:text-green-400">
                                    {formatCurrency(discountData?.reduce((sum, d) => sum + (Number(d.total_revenue) || 0), 0) || 0)}
                                </div>
                            </CardHeader>
                            <CardContent className="text-center pt-1 pb-3">
                                <CardTitle className="text-sm font-medium text-green-700 dark:text-green-400">{t('Revenue with Discounts')}</CardTitle>
                            </CardContent>
                        </Card>
                        <Card className="relative overflow-hidden bg-gradient-to-r from-blue-50 to-blue-100 dark:from-blue-950 dark:to-blue-900 border-blue-200 dark:border-blue-800">
                            <div className="absolute top-2 right-2">
                                <BarChart3 className="h-5 w-5 text-blue-700 dark:text-blue-400 opacity-80" />
                            </div>
                            <CardHeader className="text-center space-y-0 pb-1 pt-3">
                                <div className="text-2xl font-bold text-blue-700 dark:text-blue-400">{discountData?.length || 0}</div>
                            </CardHeader>
                            <CardContent className="text-center pt-1 pb-3">
                                <CardTitle className="text-sm font-medium text-blue-700 dark:text-blue-400">{t('Products with Discounts')}</CardTitle>
                            </CardContent>
                        </Card>
                    </div>

                    {/* Monthly Discount Trends */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base flex items-center gap-2">
                                <TrendingUp className="h-4 w-4" />
                                {t('Monthly Discount Trends')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CustomLineChart
                                data={monthlyDiscounts || []}
                                dataKey="discount_amount"
                                xAxisKey="month"
                                color="#f97316"
                                height={300}
                                showTooltip={true}
                            />
                        </CardContent>
                    </Card>

                    {/* Top Products with Discounts */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base flex items-center gap-2">
                                <Tag className="h-4 w-4" />
                                {t('Top Products by Discount Given')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-96">
                                <DataTable
                                    data={discountData || []}
                                    columns={[
                                        {
                                            key: 'product_name',
                                            header: t('Product Name'),
                                            render: (value: string) => (
                                                <Badge variant="secondary" className="text-xs">
                                                    {value}
                                                </Badge>
                                            )
                                        },
                                        {
                                            key: 'sku',
                                            header: t('SKU')
                                        },
                                        {
                                            key: 'total_discount_given',
                                            header: t('Discount Given'),
                                            render: (value: number) => (
                                                <span className="text-red-600 font-medium">
                                                    {formatCurrency(value)}
                                                </span>
                                            )
                                        },
                                        {
                                            key: 'total_revenue',
                                            header: t('Revenue Generated'),
                                            render: (value: number) => (
                                                <span className="text-green-600 font-medium">
                                                    {formatCurrency(value)}
                                                </span>
                                            )
                                        }
                                    ]}
                                    emptyState={
                                        <NoRecordsFound
                                            icon={Tag}
                                            title={t('No discount data')}
                                            description={t('No products with discounts found.')}
                                            hasFilters={false}
                                            onClearFilters={() => {}}
                                        />
                                    }
                                />
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="returns" className="space-y-6">
                    {/* Return Summary Cards */}
                    <div className="grid gap-4 md:grid-cols-3">
                        <Card className="relative overflow-hidden bg-gradient-to-r from-red-50 to-red-100 dark:from-red-950 dark:to-red-900 border-red-200 dark:border-red-800">
                            <div className="absolute top-2 right-2">
                                <RotateCcw className="h-5 w-5 text-red-700 dark:text-red-400 opacity-80" />
                            </div>
                            <CardHeader className="text-center space-y-0 pb-1 pt-3">
                                <div className="text-2xl font-bold text-red-700 dark:text-red-400">{returnStats?.total_returns || 0}</div>
                            </CardHeader>
                            <CardContent className="text-center pt-1 pb-3">
                                <CardTitle className="text-sm font-medium text-red-700 dark:text-red-400">{t('Total Returns')}</CardTitle>
                            </CardContent>
                        </Card>
                        <Card className="relative overflow-hidden bg-gradient-to-r from-orange-50 to-orange-100 dark:from-orange-950 dark:to-orange-900 border-orange-200 dark:border-orange-800">
                            <div className="absolute top-2 right-2">
                                <DollarSign className="h-5 w-5 text-orange-700 dark:text-orange-400 opacity-80" />
                            </div>
                            <CardHeader className="text-center space-y-0 pb-1 pt-3">
                                <div className="text-2xl font-bold text-orange-700 dark:text-orange-400">
                                    {formatCurrency(returnStats?.total_return_amount || 0)}
                                </div>
                            </CardHeader>
                            <CardContent className="text-center pt-1 pb-3">
                                <CardTitle className="text-sm font-medium text-orange-700 dark:text-orange-400">{t('Return Amount')}</CardTitle>
                            </CardContent>
                        </Card>
                        <Card className="relative overflow-hidden bg-gradient-to-r from-blue-50 to-blue-100 dark:from-blue-950 dark:to-blue-900 border-blue-200 dark:border-blue-800">
                            <div className="absolute top-2 right-2">
                                <BarChart3 className="h-5 w-5 text-blue-700 dark:text-blue-400 opacity-80" />
                            </div>
                            <CardHeader className="text-center space-y-0 pb-1 pt-3">
                                <div className="text-2xl font-bold text-blue-700 dark:text-blue-400">{returnData?.length || 0}</div>
                            </CardHeader>
                            <CardContent className="text-center pt-1 pb-3">
                                <CardTitle className="text-sm font-medium text-blue-700 dark:text-blue-400">{t('Products Returned')}</CardTitle>
                            </CardContent>
                        </Card>
                    </div>

                    {/* Monthly Return Trends */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base flex items-center gap-2">
                                <TrendingDown className="h-4 w-4" />
                                {t('Monthly Return Trends')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <CustomLineChart
                                data={monthlyReturns || []}
                                dataKey="return_amount"
                                xAxisKey="month"
                                color="#ef4444"
                                height={300}
                                showTooltip={true}
                            />
                        </CardContent>
                    </Card>

                    {/* Top Returned Products */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base flex items-center gap-2">
                                <RotateCcw className="h-4 w-4" />
                                {t('Top Returned Products')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-96">
                                <DataTable
                                    data={returnData || []}
                                    columns={[
                                        {
                                            key: 'product_name',
                                            header: t('Product Name'),
                                            render: (value: string) => (
                                                <Badge variant="secondary" className="text-xs">
                                                    {value}
                                                </Badge>
                                            )
                                        },
                                        {
                                            key: 'sku',
                                            header: t('SKU')
                                        },
                                        {
                                            key: 'total_returns',
                                            header: t('Return Count'),
                                            render: (value: number) => (
                                                <span className="text-red-600 font-medium">
                                                    {value}
                                                </span>
                                            )
                                        },
                                        {
                                            key: 'total_return_amount',
                                            header: t('Return Amount'),
                                            render: (value: number) => (
                                                <span className="text-red-600 font-medium">
                                                    {formatCurrency(value)}
                                                </span>
                                            )
                                        }
                                    ]}
                                    emptyState={
                                        <NoRecordsFound
                                            icon={RotateCcw}
                                            title={t('No return data')}
                                            description={t('No product returns found.')}
                                            hasFilters={false}
                                            onClearFilters={() => {}}
                                        />
                                    }
                                />
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="list" className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Sales List')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-left text-muted-foreground">
                                            <th className="py-2 pr-4">{t('Sale')}</th>
                                            <th className="py-2 pr-4">{t('Date')}</th>
                                            <th className="py-2 pr-4">{t('Warehouse')}</th>
                                            <th className="py-2 pr-4">{t('Customer')}</th>
                                            <th className="py-2 pr-4 text-right">{t('Discount')}</th>
                                            <th className="py-2 text-right">{t('Net Total')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {salesData.data.length === 0 && (
                                            <tr><td colSpan={6} className="py-6 text-center text-muted-foreground">{t('No sales in this period')}</td></tr>
                                        )}
                                        {salesData.data.map((sale) => (
                                            <tr key={sale.id} className="border-b last:border-0">
                                                <td className="py-2 pr-4">{sale.sale_number}</td>
                                                <td className="py-2 pr-4">{formatDate(sale.sale_date || sale.pos_date)}</td>
                                                <td className="py-2 pr-4">{sale.warehouse?.name || '-'}</td>
                                                <td className="py-2 pr-4">{sale.customer?.name || t('Walk-in Customer')}</td>
                                                <td className="py-2 pr-4 text-right">{formatCurrency(sale.payment?.discount ?? 0)}</td>
                                                <td className="py-2 text-right font-medium">{formatCurrency(sale.total)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            {salesData.links && salesData.links.length > 3 && (
                                <div className="mt-4 flex flex-wrap gap-1">
                                    {salesData.links.map((link, index) => (
                                        <Button
                                            key={index}
                                            size="sm"
                                            variant={link.active ? 'default' : 'outline'}
                                            disabled={!link.url}
                                            onClick={() => link.url && router.get(link.url, {}, { preserveState: true, preserveScroll: true })}
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>
        </AuthenticatedLayout>
    );
}
