import React, { useState } from 'react';
import { Head, usePage, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DollarSign, Users, Briefcase, CalendarCheck, TrendingUp, TrendingDown, Activity, Target, AlertTriangle, CheckCircle, XCircle, Clock, ShoppingCart, Package, UserCheck, ChevronLeft, ChevronRight } from 'lucide-react';
import ExportButton from '../../Components/ExportButton';

interface KpiCard {
    revenue: { current: number; previous: number; growth: number; trend: Record<string, number> };
    profit: { revenue: number; expenses: number; net: number; margin: number };
    employees: { active: number; new_hires: number; attrition_rate: number };
    projects: { active: number; completed: number; on_hold: number };
    attendance: { today: number; monthly_average: number };
    sales_pipeline: { active_leads: number; pipeline_value: number; conversion_rate: number };
}

interface PosTopProduct {
    product_name: string;
    units_sold: number;
    revenue: number;
}

interface ModuleSummary {
    hrm: { total_employees: number; today_attendance: number; pending_leaves: number };
    crm: { active_leads: number; conversion_rate: number; pipeline_value: number };
    account: { cash_balance: number; pending_invoices: number; pending_bills: number };
    pos: { today_sales: number; today_transactions: number; top_products: PosTopProduct[] };
    projects: {
        active_projects: number;
        completion_rate: number;
        total_budget: number;
        total_milestone_cost: number;
        budget_status_pct: number;
        budget_remaining?: number;
    };
    sales: {
        monthly_revenue: number;
        quotations_count: number;
        quotations_value: number;
        orders_count: number;
        orders_value: number;
    };
    inventory: {
        total_stock_value: number;
        total_stock_units?: number;
        low_stock_items: number;
        out_of_stock: number;
    };
}

interface EmployeeItem {
    id: string | number;
    employee_id: string;
    employee_name: string;
    department_name: string | null;
    designation_name: string | null;
    tasks_completed: number;
    attendance_percentage: number;
    productivity_score: number;
}

interface CustomerItem {
    customer_id: number;
    customer_name: string;
    total_orders: number;
    gross_revenue: number;
    returns_total: number;
    credits_applied: number;
    net_revenue: number;
    invoice_paid_amount: number;
    total_payments: number;
    total_paid: number;
    outstanding: number;
    last_purchase_date: string;
    average_order_value: number;
    status: 'Active' | 'Inactive';
}

interface TransactionItem {
    date: string;
    type: string;
    module: string;
    amount: number;
    status: string;
}

interface QuickInsight {
    type: 'critical' | 'warning' | 'info' | 'positive';
    title: string;
    message: string;
    module?: string;
}

interface ExecutiveDashboardProps extends Record<string, any> {
    kpi_cards: KpiCard;
    quick_insights: QuickInsight[];
    module_summaries: ModuleSummary;
    top_employees: EmployeeItem[];
    top_customers: CustomerItem[];
    recent_transactions: TransactionItem[];
}

export default function ExecutiveDashboard() {
    const { t } = useTranslation();
    const pageProps = usePage<ExecutiveDashboardProps>().props;
    const {
 kpi_cards,
 quick_insights = [],
 module_summaries,
 top_employees = [],
 top_customers = [],
 recent_transactions = [],
    } = pageProps;

    const [activeDataTab, setActiveDataTab] = useState<'employees' | 'customers' | 'transactions'>('employees');
    const [transactionsPage, setTransactionsPage] = useState(1);
    const [transactionsPerPage, setTransactionsPerPage] = useState('10');

    const transactionsPerPageNum = parseInt(transactionsPerPage, 10);
    const totalTransactionsPages = Math.ceil((recent_transactions?.length || 0) / transactionsPerPageNum);

    const getInsightIcon = (type: QuickInsight['type']) => {
        switch (type) {
            case 'critical':
                return <XCircle className="h-5 w-5 shrink-0" />;
            case 'warning':
                return <AlertTriangle className="h-5 w-5 shrink-0" />;
            case 'info':
                return <Activity className="h-5 w-5 shrink-0" />;
            case 'positive':
                return <CheckCircle className="h-5 w-5 shrink-0" />;
        }
    };

    const getInsightStyles = (type: QuickInsight['type']) => {
        switch (type) {
            case 'critical':
                return {
                    border: 'border-red-200 dark:border-red-900/50 ltr:border-l-red-500 rtl:border-r-red-500 dark:ltr:border-l-red-500 dark:rtl:border-r-red-500',
                    bg: 'bg-red-50/70 dark:bg-red-950/20',
                    icon: 'text-red-600 dark:text-red-400',
                };
            case 'warning':
                return {
                    border: 'border-yellow-200 dark:border-yellow-900/50 ltr:border-l-yellow-500 rtl:border-r-yellow-500 dark:ltr:border-l-yellow-500 dark:rtl:border-r-yellow-500',
                    bg: 'bg-yellow-50/70 dark:bg-yellow-950/20',
                    icon: 'text-yellow-600 dark:text-yellow-400',
                };
            case 'info':
                return {
                    border: 'border-blue-200 dark:border-blue-900/50 ltr:border-l-blue-500 rtl:border-r-blue-500 dark:ltr:border-l-blue-500 dark:rtl:border-r-blue-500',
                    bg: 'bg-blue-50/70 dark:bg-blue-950/20',
                    icon: 'text-blue-600 dark:text-blue-400',
                };
            case 'positive':
                return {
                    border: 'border-emerald-200 dark:border-emerald-900/50 ltr:border-l-emerald-500 rtl:border-r-emerald-500 dark:ltr:border-l-emerald-500 dark:rtl:border-r-emerald-500',
                    bg: 'bg-emerald-50/70 dark:bg-emerald-950/20',
                    icon: 'text-emerald-600 dark:text-emerald-400',
                };
        }
    };

    const getInsightBadgeStyles = (type: QuickInsight['type']) => {
        switch (type) {
            case 'critical':
                return 'bg-red-100 text-red-800 border-red-200 dark:bg-red-900/30 dark:text-red-400 dark:border-red-800';
            case 'warning':
                return 'bg-yellow-100 text-yellow-800 border-yellow-200 dark:bg-yellow-900/30 dark:text-yellow-400 dark:border-yellow-800';
            case 'positive':
                return 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400 dark:border-emerald-800';
            case 'info':
                return 'bg-blue-100 text-blue-800 border-blue-200 dark:bg-blue-900/30 dark:text-blue-400 dark:border-blue-800';
            default:
                return 'bg-muted text-muted-foreground border-border';
        }
    };

    const getTypeBadgeStyles = (type: string) => {
        switch (type) {
            case 'Revenue':
                return 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400 dark:border-emerald-800';
            case 'POS Sale':
                return 'bg-blue-100 text-blue-800 border-blue-200 dark:bg-blue-900/30 dark:text-blue-400 dark:border-blue-800';
            case 'Expense':
                return 'bg-red-100 text-red-800 border-red-200 dark:bg-red-900/30 dark:text-red-400 dark:border-red-800';
            default:
                return 'bg-muted text-muted-foreground border-border';
        }
    };

    const getCustomerStatusStyles = (status: string) => {
        switch (status) {
            case 'Active':
                return 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400 dark:border-emerald-800';
            case 'Inactive':
                return 'bg-red-100 text-red-800 border-red-200 dark:bg-red-900/30 dark:text-red-400 dark:border-red-800';
            default:
                return 'bg-muted text-muted-foreground border-border';
        }
    };

    const getStatusColor = (status: string) => {
        switch (status?.toLowerCase()) {
            case 'posted':
            case 'paid':
            case 'completed':
                return 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-900/30 dark:text-emerald-400 dark:border-emerald-800';
            case 'pending':
                return 'bg-yellow-100 text-yellow-800 border-yellow-200 dark:bg-yellow-900/30 dark:text-yellow-400 dark:border-yellow-800';
            case 'cancelled':
                return 'bg-red-100 text-red-800 border-red-200 dark:bg-red-900/30 dark:text-red-400 dark:border-red-800';
            default:
                return 'bg-muted text-muted-foreground border-border';
        }
    };

    const formattedTransactions = (recent_transactions || []).map((txn) => ({
        ...txn,
        formatted_amount: formatCurrency(txn.amount || 0, pageProps),
        formatted_date: formatDate(txn.date, pageProps),
    }));

    const paginatedTransactions = formattedTransactions.slice(
        (transactionsPage - 1) * transactionsPerPageNum,
        transactionsPage * transactionsPerPageNum
    );

    const employeeExportColumns = [
        { key: 'employee_name', header: 'Name' },
        { key: 'employee_id', header: 'Employee ID' },
        { key: 'department_name', header: 'Department' },
        { key: 'designation_name', header: 'Designation' },
        { key: 'tasks_completed', header: 'Tasks Completed' },
        { key: 'attendance_percentage', header: 'Attendance %', render: (v: number) => `${v || 0}%` },
        { key: 'productivity_score', header: 'Productivity Score', render: (v: number) => `${Math.round(v || 0)}` },
    ];

    const customerExportColumns = [
        { key: 'customer_name', header: 'Customer Name' },
        { key: 'total_orders', header: 'Total Orders' },
        { key: 'gross_revenue', header: 'Gross Revenue', render: (v: number) => formatCurrency(v || 0, pageProps) },
        { key: 'returns_total', header: 'Returns Total', render: (v: number) => formatCurrency(v || 0, pageProps) },
        { key: 'credits_applied', header: 'Credits Applied', render: (v: number) => formatCurrency(v || 0, pageProps) },
        { key: 'net_revenue', header: 'Net Revenue', render: (v: number) => formatCurrency(v || 0, pageProps) },
        { key: 'total_paid', header: 'Total Paid', render: (v: number) => formatCurrency(v || 0, pageProps) },
        { key: 'outstanding', header: 'Outstanding', render: (v: number) => formatCurrency(v || 0, pageProps) },
        { key: 'last_purchase_date', header: 'Last Purchase', render: (v: string) => formatDate(v, pageProps) },
        { key: 'average_order_value', header: 'Avg Order Value', render: (v: number) => formatCurrency(v || 0, pageProps) },
        { key: 'status', header: 'Status' },
    ];

    const transactionExportColumns = [
        { key: 'date', header: 'Date', render: (v: string) => formatDate(v, pageProps) },
        { key: 'type', header: 'Type' },
        { key: 'module', header: 'Module' },
        { key: 'amount', header: 'Amount', render: (v: number) => formatCurrency(v || 0, pageProps) },
        { key: 'status', header: 'Status' },
    ];

    const getTabButtonClasses = (tab: string) =>
        activeDataTab === tab
            ? 'border-b-2 border-primary text-primary font-semibold'
            : 'border-b-2 border-transparent text-muted-foreground hover:text-foreground hover:border-muted-foreground/30';

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Smart Dashboard') },
                { label: t('Executive Overview') }
            ]}
            pageTitle={t('Executive Overview')}
        >
            <Head title={t('Executive Overview')} />

            {/* Row 1: KPI Cards (Revenue, Profit, Employees, Projects, Attendance, Sales Pipeline) */}
            <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-2 lg:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6 gap-3 mb-4">
                {/* Monthly Revenue */}
                <Card className="shadow-sm">
                    <CardHeader className="flex flex-row items-center justify-between px-4 pt-3 pb-2 space-y-0">
                        <CardTitle className="text-sm font-semibold">{t('Monthly Revenue')}</CardTitle>
                        <DollarSign className="h-4 w-4 shrink-0 text-purple-600 dark:text-purple-400" />
                    </CardHeader>
                    <CardContent className="px-4 pb-3">
                        <div className="text-xl font-bold">
                            {formatCurrency(kpi_cards?.revenue?.current ?? 0)}
                        </div>
                        <div className="flex items-center gap-1 text-xs mt-1.5">
                            {(kpi_cards?.revenue?.growth ?? 0) >= 0 ? (
                                <TrendingUp className="h-3.5 w-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" />
                            ) : (
                                <TrendingDown className="h-3.5 w-3.5 shrink-0 text-red-600 dark:text-red-400" />
                            )}
                            <span
                                className={
                                    (kpi_cards?.revenue?.growth ?? 0) >= 0
                                        ? 'text-emerald-600 dark:text-emerald-400 font-medium'
                                        : 'text-red-600 dark:text-red-400 font-medium'
                                }
                            >
                                {kpi_cards?.revenue?.growth ?? 0}% {t('vs last month')}
                            </span>
                        </div>
                    </CardContent>
                </Card>

                {/* Net Profit & Margin */}
                <Card className="shadow-sm">
                    <CardHeader className="flex flex-row items-center justify-between px-4 pt-3 pb-2 space-y-0">
                        <CardTitle className="text-sm font-semibold">{t('Monthly Net Profit')}</CardTitle>
                        <TrendingUp className="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                    </CardHeader>
                    <CardContent className="px-4 pb-3">
                        <div className="text-xl font-bold">
                            {formatCurrency(kpi_cards?.profit?.net ?? 0)}
                        </div>
                        <div className="flex items-center gap-1 text-xs mt-1.5">
                            <span
                                className={
                                    (kpi_cards?.profit?.margin ?? 0) >= 15
                                        ? 'text-emerald-600 dark:text-emerald-400 font-medium'
                                        : 'text-red-600 dark:text-red-400 font-medium'
                                }
                            >
                                {kpi_cards?.profit?.margin ?? 0}% {t('margin')}
                            </span>
                            {(kpi_cards?.profit?.margin ?? 0) < 15 && (
                                <AlertTriangle className="h-3.5 w-3.5 shrink-0 text-red-600 dark:text-red-400" />
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* Active Employees */}
                <Card className="shadow-sm">
                    <CardHeader className="flex flex-row items-center justify-between px-4 pt-3 pb-2 space-y-0">
                        <CardTitle className="text-sm font-semibold">{t('Total Employees')}</CardTitle>
                        <Users className="h-4 w-4 shrink-0 text-blue-600 dark:text-blue-400" />
                    </CardHeader>
                    <CardContent className="px-4 pb-3">
                        <div className="text-xl font-bold">
                            {kpi_cards?.employees?.active ?? 0}
                        </div>
                        <div className="flex flex-wrap gap-x-2 gap-y-1 text-xs mt-1.5">
                            <span className="text-emerald-600 dark:text-emerald-400 font-medium">
                                +{kpi_cards?.employees?.new_hires ?? 0} {t('new hires')}
                            </span>
                            <span
                                className={
                                    (kpi_cards?.employees?.attrition_rate ?? 0) > 5
                                        ? 'text-red-600 dark:text-red-400 font-medium'
                                        : 'text-muted-foreground'
                                }
                            >
                                {kpi_cards?.employees?.attrition_rate ?? 0}% {t('attrition')}
                            </span>
                        </div>
                    </CardContent>
                </Card>

                {/* Projects */}
                <Card className="shadow-sm">
                    <CardHeader className="flex flex-row items-center justify-between px-4 pt-3 pb-2 space-y-0">
                        <CardTitle className="text-sm font-semibold">{t('Total Projects')}</CardTitle>
                        <Briefcase className="h-4 w-4 shrink-0 text-cyan-600 dark:text-cyan-400" />
                    </CardHeader>
                    <CardContent className="px-4 pb-3">
                        <div className="text-xl font-bold">
                            {kpi_cards?.projects?.active ?? 0}
                        </div>
                        <div className="text-xs text-muted-foreground mt-1.5">
                            {kpi_cards?.projects?.completed ?? 0} {t('completed')} · {kpi_cards?.projects?.on_hold ?? 0} {t('on hold')}
                        </div>
                    </CardContent>
                </Card>

                {/* Attendance */}
                <Card className="shadow-sm">
                    <CardHeader className="flex flex-row items-center justify-between px-4 pt-3 pb-2 space-y-0">
                        <CardTitle className="text-sm font-semibold">{t('Today Attendance')}</CardTitle>
                        <CalendarCheck className="h-4 w-4 shrink-0 text-rose-600 dark:text-rose-400" />
                    </CardHeader>
                    <CardContent className="px-4 pb-3">
                        <div className="text-xl font-bold">
                            {kpi_cards?.attendance?.today ?? 0}%
                        </div>
                        <div className="flex flex-wrap gap-x-2 gap-y-1 text-xs mt-1.5">
                            <span
                                className={
                                    (kpi_cards?.attendance?.today ?? 0) >= 80
                                        ? 'text-emerald-600 dark:text-emerald-400 font-medium'
                                        : (kpi_cards?.attendance?.today ?? 0) >= 50
                                          ? 'text-yellow-600 dark:text-yellow-400 font-medium'
                                          : 'text-red-600 dark:text-red-400 font-medium'
                                }
                            >
                                {t("Today's")} {kpi_cards?.attendance?.today ?? 0}%
                            </span>
                            <span className="text-muted-foreground">
                                {t('Monthly avg')} {kpi_cards?.attendance?.monthly_average ?? 0}%
                            </span>
                        </div>
                    </CardContent>
                </Card>

                {/* Sales Pipeline */}
                <Card className="shadow-sm">
                    <CardHeader className="flex flex-row items-center justify-between px-4 pt-3 pb-2 space-y-0">
                        <CardTitle className="text-sm font-semibold">{t('Sales Pipeline')}</CardTitle>
                        <Target className="h-4 w-4 shrink-0 text-indigo-600 dark:text-indigo-400" />
                    </CardHeader>
                    <CardContent className="px-4 pb-3">
                        <div className="text-lg font-bold">
                            {formatCurrency(kpi_cards?.sales_pipeline?.pipeline_value ?? 0)}
                        </div>
                        <div className="flex flex-wrap gap-x-2 gap-y-1 text-xs mt-1.5">
                            <span className="text-blue-600 dark:text-blue-400 font-medium">
                                {kpi_cards?.sales_pipeline?.active_leads ?? 0} {t('leads')}
                            </span>
                            <span
                                className={
                                    (kpi_cards?.sales_pipeline?.conversion_rate ?? 0) >= 20
                                        ? 'text-emerald-600 dark:text-emerald-400 font-medium'
                                        : 'text-yellow-600 dark:text-yellow-400 font-medium'
                                }
                            >
                                {kpi_cards?.sales_pipeline?.conversion_rate ?? 0}% {t('conversion')}
                            </span>
                        </div>
                    </CardContent>
                </Card>
            </div>

            {/* Quick Insights Panel */}
            <div className="mb-4">
                <h2 className="text-base font-semibold mb-3">{t('Quick Insights')}</h2>
                {quick_insights && quick_insights.length > 0 ? (
                    <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-2 lg:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-3">
                        {quick_insights.map((insight, idx) => {
                            const styles = getInsightStyles(insight.type);
                            return (
                                <Card
                                    key={`insight-${idx}-${insight.title}`}
                                    className={`${styles.border} ${styles.bg} ltr:border-l-4 rtl:border-r-4 shadow-sm hover:shadow-md transition-all`}
                                >
                                    <CardContent className="p-3">
                                        <div className="flex items-start gap-2.5">
                                            <div className={`shrink-0 mt-0.5 ${styles.icon}`}>
                                                {getInsightIcon(insight.type)}
                                            </div>
                                            <div className="flex-1 min-w-0">
                                                <div className="flex items-start justify-between gap-2 mb-1">
                                                    <h4 className="text-sm font-semibold leading-5 truncate">
                                                        {insight.title}
                                                    </h4>
                                                    <span
                                                        className={`px-1.5 py-0.5 rounded-full text-[10px] font-medium border shrink-0 whitespace-nowrap ${getInsightBadgeStyles(
                                                            insight.type
                                                        )}`}
                                                    >
                                                        {t(
                                                            insight.type === 'critical'
                                                                ? 'Critical'
                                                                : insight.type === 'warning'
                                                                    ? 'Warning'
                                                                    : insight.type === 'positive'
                                                                        ? 'Positive'
                                                                        : 'Info'
                                                        )}
                                                    </span>
                                                </div>
                                                <p className="text-xs text-muted-foreground leading-relaxed line-clamp-3">
                                                    {insight.message}
                                                </p>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                ) : (
                    <Card className="shadow-sm">
                        <CardContent className="py-6 text-center">
                            <CheckCircle className="h-7 w-7 mx-auto mb-2 text-emerald-500" />
                            <p className="text-sm text-muted-foreground">
                                {t('All systems are running smoothly. No critical issues detected.')}
                            </p>
                        </CardContent>
                    </Card>
                )}
            </div>

            {/* Multi-Module Summary Grid */}
            <div className="mb-4">
                <h2 className="text-base font-semibold mb-3">{t('Module Summaries')}</h2>
                <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-7 gap-3">
                    {/* HRM */}
                    <Card className="shadow-sm">
                        <CardHeader className="px-4 pt-3 pb-2 space-y-0">
                            <CardTitle className="text-sm font-semibold flex items-center gap-2">
                                <Users className="h-4 w-4 shrink-0 text-blue-600 dark:text-blue-400" />
                                {t('HRM')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="px-4 pb-3 space-y-2">
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Total Employees')}</span>
                                <span className="text-sm font-semibold">
                                    {module_summaries?.hrm?.total_employees ?? 0}
                                </span>
                            </div>
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t("Today's Attendance")}</span>
                                <span className="text-sm font-semibold">
                                    {module_summaries?.hrm?.today_attendance ?? 0}
                                </span>
                            </div>
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Pending Leaves')}</span>
                                <span className="text-sm font-semibold text-yellow-600 dark:text-yellow-400">
                                    {module_summaries?.hrm?.pending_leaves ?? 0}
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    {/* CRM */}
                    <Card className="shadow-sm">
                        <CardHeader className="px-4 pt-3 pb-2 space-y-0">
                            <CardTitle className="text-sm font-semibold flex items-center gap-2">
                                <Target className="h-4 w-4 shrink-0 text-purple-600 dark:text-purple-400" />
                                {t('CRM')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="px-4 pb-3 space-y-2">
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Active Leads')}</span>
                                <span className="text-sm font-semibold">
                                    {module_summaries?.crm?.active_leads ?? 0}
                                </span>
                            </div>
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Conversion Rate')}</span>
                                <span className="text-sm font-semibold">
                                    {module_summaries?.crm?.conversion_rate ?? 0}%
                                </span>
                            </div>
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Pipeline Value')}</span>
                                <span className="text-sm font-semibold whitespace-nowrap">
                                    {formatCurrency(module_summaries?.crm?.pipeline_value ?? 0)}
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Account */}
                    <Card className="shadow-sm">
                        <CardHeader className="px-4 pt-3 pb-2 space-y-0">
                            <CardTitle className="text-sm font-semibold flex items-center gap-2">
                                <DollarSign className="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                                {t('Account')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="px-4 pb-3 space-y-2">
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Cash Balance')}</span>
                                <span className="text-sm font-semibold whitespace-nowrap">
                                    {formatCurrency(module_summaries?.account?.cash_balance ?? 0)}
                                </span>
                            </div>
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Pending Invoices')}</span>
                                <span className="text-sm font-semibold text-yellow-600 dark:text-yellow-400">
                                    {module_summaries?.account?.pending_invoices ?? 0}
                                </span>
                            </div>
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Pending Bills')}</span>
                                <span className="text-sm font-semibold text-orange-600 dark:text-orange-400">
                                    {module_summaries?.account?.pending_bills ?? 0}
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    {/* POS */}
                    <Card className="shadow-sm">
                        <CardHeader className="px-4 pt-3 pb-2 space-y-0">
                            <CardTitle className="text-sm font-semibold flex items-center gap-2">
                                <ShoppingCart className="h-4 w-4 shrink-0 text-indigo-600 dark:text-indigo-400" />
                                {t('POS')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="px-4 pb-3 space-y-2">
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t("Today's Sales")}</span>
                                <span className="text-sm font-semibold">
                                    {formatCurrency(module_summaries?.pos?.today_sales ?? 0)}
                                </span>
                            </div>
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Transactions')}</span>
                                <span className="text-sm font-semibold">
                                    {module_summaries?.pos?.today_transactions ?? 0}
                                </span>
                            </div>
                                {module_summaries?.pos?.top_products && module_summaries.pos.top_products.length > 0 && (
                                    <div className="border-t border-border pt-1.5 mt-1">
                                        <p className="text-[11px] font-medium text-muted-foreground mb-1">
                                        {t('Top Products')}
                                    </p>
                                        {module_summaries.pos.top_products.map((prod, idx) => (
                                            <div key={`pos-prod-${idx}-${prod.product_name}`} className="flex justify-between items-center text-xs py-0.5">
                                                <span className="truncate ltr:mr-1 rtl:ml-1 text-muted-foreground">{prod.product_name}</span>
                                                <span className="font-medium shrink-0">{prod.units_sold} {t('units')}</span>
                                            </div>
                                        ))}
                                    </div>
                                )}
                        </CardContent>
                    </Card>

                    {/* Projects */}
                    <Card className="shadow-sm">
                        <CardHeader className="px-4 pt-3 pb-2 space-y-0">
                            <CardTitle className="text-sm font-semibold flex items-center gap-2">
                                <Briefcase className="h-4 w-4 shrink-0 text-cyan-600 dark:text-cyan-400" />
                                {t('Projects')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="px-4 pb-3 space-y-2">
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Active Projects')}</span>
                                <span className="text-sm font-semibold">
                                    {module_summaries?.projects?.active_projects ?? 0}
                                </span>
                            </div>
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Completion Rate')}</span>
                                <span className="text-sm font-semibold">
                                    {module_summaries?.projects?.completion_rate ?? 0}%
                                </span>
                            </div>
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Total Budget')}</span>
                                <span className="text-sm font-semibold whitespace-nowrap">
                                    {formatCurrency(module_summaries?.projects?.total_budget ?? 0)}
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Sales */}
                    <Card className="shadow-sm">
                        <CardHeader className="px-4 pt-3 pb-2 space-y-0">
                            <CardTitle className="text-sm font-semibold flex items-center gap-2">
                                <TrendingUp className="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                                {t('Sales')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="px-4 pb-3 space-y-2">
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Monthly Revenue')}</span>
                                <span className="text-sm font-semibold whitespace-nowrap">
                                    {formatCurrency(module_summaries?.sales?.monthly_revenue ?? 0)}
                                </span>
                            </div>
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Quotations')}</span>
                                <span className="text-sm font-semibold text-blue-600 dark:text-blue-400">
                                    {module_summaries?.sales?.quotations_count ?? 0}
                                </span>
                            </div>
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Orders')}</span>
                                <span className="text-sm font-semibold text-emerald-600 dark:text-emerald-400">
                                    {module_summaries?.sales?.orders_count ?? 0}
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Inventory */}
                    <Card className="shadow-sm">
                        <CardHeader className="px-4 pt-3 pb-2 space-y-0">
                            <CardTitle className="text-sm font-semibold flex items-center gap-2">
                                <Package className="h-4 w-4 shrink-0 text-rose-600 dark:text-rose-400" />
                                {t('Inventory')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="px-4 pb-3 space-y-2">
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Low Stock Items')}</span>
                                <span className="text-sm font-semibold text-yellow-600 dark:text-yellow-400">
                                    {module_summaries?.inventory?.low_stock_items ?? 0}
                                </span>
                            </div>
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Out of Stock')}</span>
                                <span className="text-sm font-semibold text-red-600 dark:text-red-400">
                                    {module_summaries?.inventory?.out_of_stock ?? 0}
                                </span>
                            </div>
                            <div className="flex justify-between items-center text-xs">
                                <span className="text-muted-foreground">{t('Stock Value')}</span>
                                <span className="text-sm font-bold text-emerald-600 dark:text-emerald-400 whitespace-nowrap">
                                    {formatCurrency(module_summaries?.inventory?.total_stock_value ?? 0)}
                                </span>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>

            {/* Tabbed Data Section */}
            <div>
                <Card className="shadow-sm border border-border bg-card">
                    <CardHeader className="p-3.5 sm:p-6 pb-3 sm:pb-3">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-border pb-3">
                            {/* Tab Switcher */}
                            <div className="flex items-center gap-1 sm:gap-2 overflow-x-auto flex-nowrap scrollbar-none w-full sm:w-auto -mb-px pb-1 sm:pb-0">
                                <button
                                    type="button"
                                    onClick={() => setActiveDataTab('employees')}
                                    className={`flex items-center gap-1.5 sm:gap-2 px-2.5 sm:px-4 py-2 text-xs sm:text-sm font-medium transition-colors shrink-0 whitespace-nowrap ${getTabButtonClasses('employees')}`}
                                >
                                    <Users className="h-4 w-4 shrink-0" />
                                    <span>{t('Top Employees')}</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setActiveDataTab('customers')}
                                    className={`flex items-center gap-1.5 sm:gap-2 px-2.5 sm:px-4 py-2 text-xs sm:text-sm font-medium transition-colors shrink-0 whitespace-nowrap ${getTabButtonClasses('customers')}`}
                                >
                                    <UserCheck className="h-4 w-4 shrink-0" />
                                    <span>{t('Top Customers')}</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setActiveDataTab('transactions')}
                                    className={`flex items-center gap-1.5 sm:gap-2 px-2.5 sm:px-4 py-2 text-xs sm:text-sm font-medium transition-colors shrink-0 whitespace-nowrap ${getTabButtonClasses('transactions')}`}
                                >
                                    <Clock className="h-4 w-4 shrink-0" />
                                    <span>{t('Transactions')}</span>
                                </button>
                            </div>

                            {/* Controls / Exports */}
                            <div className="flex items-center gap-2 w-full sm:w-auto justify-between sm:justify-end shrink-0">
                                {activeDataTab === 'transactions' && (
                                    <>
                                        <Select
                                            value={transactionsPerPage}
                                            onValueChange={(value: string) => {
                                                setTransactionsPerPage(value);
                                                setTransactionsPage(1);
                                            }}
                                        >
                                            <SelectTrigger className="h-8 sm:h-9 gap-1.5 text-xs sm:text-sm w-32 sm:w-36 bg-background border-border">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="10">{t('10 per page')}</SelectItem>
                                                <SelectItem value="20">{t('20 per page')}</SelectItem>
                                                <SelectItem value="50">{t('50 per page')}</SelectItem>
                                                <SelectItem value="100">{t('100 per page')}</SelectItem>
                                            </SelectContent>
                                        </Select>
                                        <ExportButton
                                            data={formattedTransactions || []}
                                            columns={transactionExportColumns}
                                            filename="recent-transactions"
                                            title="All Recent Transactions - Executive Dashboard"
                                        />
                                    </>
                                )}
                                {activeDataTab === 'employees' && (
                                    <div className="ms-auto sm:ms-0">
                                    <ExportButton
                                        data={top_employees || []}
                                        columns={employeeExportColumns}
                                        filename="top-employees"
                                        title="Top 10 Employees - Executive Dashboard"
                                    />
                                    </div>
                                )}
                                {activeDataTab === 'customers' && (
                                    <div className="ms-auto sm:ms-0">
                                    <ExportButton
                                        data={top_customers || []}
                                        columns={customerExportColumns}
                                        filename="top-customers"
                                        title="Top 10 Customers - Executive Dashboard"
                                    />
                                    </div>
                                )}
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent className="p-3.5 sm:p-6 pt-0 sm:pt-0">
                        {/* Tab 1: Top 10 Employees */}
                        {activeDataTab === 'employees' && (
                            <>
                                {top_employees && top_employees.length > 0 ? (
                                    <div className="overflow-x-auto rounded-md border border-border">
                                        <Table className="min-w-[650px] w-full">
                                            <TableHeader className="bg-muted/40 dark:bg-muted/20">
                                                <TableRow className="border-b border-border hover:bg-transparent">
                                                    <TableHead className="w-12 text-center text-xs font-semibold uppercase tracking-wider text-muted-foreground px-2.5 sm:px-4 py-2.5 sm:py-3">#</TableHead>
                                                    <TableHead className="text-start text-xs font-semibold uppercase tracking-wider text-muted-foreground whitespace-nowrap px-2.5 sm:px-4 py-2.5 sm:py-3">{t('Employee ID')}</TableHead>
                                                    <TableHead className="text-start text-xs font-semibold uppercase tracking-wider text-muted-foreground whitespace-nowrap px-2.5 sm:px-4 py-2.5 sm:py-3">{t('Name')}</TableHead>
                                                    <TableHead className="text-start text-xs font-semibold uppercase tracking-wider text-muted-foreground whitespace-nowrap px-2.5 sm:px-4 py-2.5 sm:py-3">{t('Department')}</TableHead>
                                                    <TableHead className="text-start text-xs font-semibold uppercase tracking-wider text-muted-foreground whitespace-nowrap px-2.5 sm:px-4 py-2.5 sm:py-3">{t('Designation')}</TableHead>
                                                    <TableHead className="text-center text-xs font-semibold uppercase tracking-wider text-muted-foreground whitespace-nowrap px-2.5 sm:px-4 py-2.5 sm:py-3">{t('Tasks')}</TableHead>
                                                    <TableHead className="text-center text-xs font-semibold uppercase tracking-wider text-muted-foreground whitespace-nowrap px-2.5 sm:px-4 py-2.5 sm:py-3">{t('Attendance %')}</TableHead>
                                                    <TableHead className="text-center text-xs font-semibold uppercase tracking-wider text-muted-foreground whitespace-nowrap px-2.5 sm:px-4 py-2.5 sm:py-3">{t('Productivity')}</TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {top_employees.map((emp, idx) => (
                                                    <TableRow key={`emp-${emp.id ?? emp.employee_id ?? idx}`} className="hover:bg-muted/50 dark:hover:bg-muted/30 transition-colors border-b border-border last:border-0">
                                                        <TableCell className="text-xs text-muted-foreground font-semibold text-center px-2.5 sm:px-4 py-2.5 sm:py-3">
                                                            {idx + 1}
                                                        </TableCell>
                                                        <TableCell className="text-xs sm:text-sm font-medium whitespace-nowrap px-2.5 sm:px-4 py-2.5 sm:py-3">
                                                            {pageProps?.auth?.user?.permissions?.includes('view-employees') && emp.employee_id ? (
                                                                <Link
                                                                    href={route('hrm.employees.show', emp.id)}
                                                                    className="text-blue-500 hover:text-blue-600 font-medium"
                                                                >
                                                                    {emp.employee_id}
                                                                </Link>
                                                            ) : (
                                                                emp.employee_id || '-'
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-xs sm:text-sm font-medium whitespace-nowrap text-foreground px-2.5 sm:px-4 py-2.5 sm:py-3">
                                                            {emp.employee_name}
                                                        </TableCell>
                                                        <TableCell className="text-muted-foreground whitespace-nowrap text-xs sm:text-sm px-2.5 sm:px-4 py-2.5 sm:py-3">
                                                            {emp.department_name || '-'}
                                                        </TableCell>
                                                        <TableCell className="text-muted-foreground whitespace-nowrap text-xs sm:text-sm px-2.5 sm:px-4 py-2.5 sm:py-3">
                                                            {emp.designation_name || '-'}
                                                        </TableCell>
                                                        <TableCell className="text-center text-emerald-600 dark:text-emerald-400 font-medium whitespace-nowrap text-xs sm:text-sm px-2.5 sm:px-4 py-2.5 sm:py-3">
                                                            {emp.tasks_completed || 0}
                                                        </TableCell>
                                                        <TableCell className="text-center text-blue-600 dark:text-blue-400 font-medium whitespace-nowrap text-xs sm:text-sm px-2.5 sm:px-4 py-2.5 sm:py-3">
                                                            {emp.attendance_percentage || 0}%
                                                        </TableCell>
                                                        <TableCell className="text-center font-medium text-foreground whitespace-nowrap text-xs sm:text-sm px-2.5 sm:px-4 py-2.5 sm:py-3">
                                                            {Math.round(emp.productivity_score || 0)}
                                                        </TableCell>
                                                    </TableRow>
                                                ))}
                                            </TableBody>
                                        </Table>
                                    </div>
                                ) : (
                                    <div className="text-center py-8 text-muted-foreground text-sm border border-dashed border-border rounded-md">
                                        {t('No employee data available')}
                                    </div>
                                )}
                            </>
                        )}

                        {/* Tab 2: Top 10 Customers (Grid Card Layout) */}
                        {activeDataTab === 'customers' && (
                            <>
                                {top_customers && top_customers.length > 0 ? (
                                    <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-2 lg:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5 gap-3">
                                        {top_customers.map((cust, idx) => (
                                            <Card
                                                key={`cust-${cust.customer_id ?? idx}`}
                                                className="border border-border bg-card text-card-foreground shadow-sm hover:shadow-md transition-all"
                                            >
                                                <CardContent className="p-3 sm:p-3.5">
                                                    {/* Header: Rank + Status */}
                                                    <div className="flex items-center justify-between mb-2">
                                                        <span className="text-xs text-muted-foreground font-semibold">
                                                            #{idx + 1}
                                                        </span>
                                                        <span
                                                            className={`px-1.5 py-0.5 rounded-full text-[10px] font-medium border ${getCustomerStatusStyles(
                                                                cust.status
                                                            )}`}
                                                        >
                                                            {t(cust.status)}
                                                        </span>
                                                    </div>

                                                    <h4 className="text-xs sm:text-sm font-semibold mb-2 truncate text-foreground" title={cust.customer_name}>
                                                        {cust.customer_name}
                                                    </h4>

                                                    {/* Customer Metrics */}
                                                    <div className="space-y-1.5 text-xs">
                                                        <div className="flex justify-between items-center">
                                                            <span className="text-muted-foreground">{t('Orders')}</span>
                                                            <span className="font-medium text-foreground">{cust.total_orders || 0}</span>
                                                        </div>
                                                        <div className="flex justify-between items-center">
                                                            <span className="text-muted-foreground">{t('Gross Revenue')}</span>
                                                            <span className="font-medium text-foreground">{formatCurrency(cust.gross_revenue || 0, pageProps)}</span>
                                                        </div>
                                                        {cust.returns_total && cust.returns_total > 0 ? (
                                                            <div className="flex justify-between items-center">
                                                                <span className="text-muted-foreground">{t('Returns')}</span>
                                                                <span className="font-medium text-red-600 dark:text-red-400">
                                                                    -{formatCurrency(cust.returns_total, pageProps)}
                                                                </span>
                                                            </div>
                                                        ) : null}
                                                        {cust.credits_applied && cust.credits_applied > 0 ? (
                                                            <div className="flex justify-between items-center">
                                                                <span className="text-muted-foreground">{t('Credits Applied')}</span>
                                                                <span className="font-medium text-red-600 dark:text-red-400">
                                                                    -{formatCurrency(cust.credits_applied, pageProps)}
                                                                </span>
                                                            </div>
                                                        ) : null}
                                                        <div className="flex justify-between items-center border-t border-border pt-1.5">
                                                            <span className="text-muted-foreground font-semibold">{t('Net Revenue')}</span>
                                                            <span className="font-bold text-emerald-600 dark:text-emerald-400">
                                                                {formatCurrency(cust.net_revenue || 0, pageProps)}
                                                            </span>
                                                        </div>
                                                        <div className="flex justify-between items-center">
                                                            <span className="text-muted-foreground">{t('Total Paid')}</span>
                                                            <span className="font-medium text-foreground">{formatCurrency(cust.total_paid || 0, pageProps)}</span>
                                                        </div>
                                                        <div className="flex justify-between items-center">
                                                            <span className="text-muted-foreground">{t('Outstanding')}</span>
                                                            <span className="font-medium text-orange-600 dark:text-orange-400">
                                                                {formatCurrency(cust.outstanding || 0, pageProps)}
                                                            </span>
                                                        </div>
                                                        <div className="flex justify-between items-center">
                                                            <span className="text-muted-foreground">{t('Avg Order Value')}</span>
                                                            <span className="font-medium text-foreground">{formatCurrency(cust.average_order_value || 0, pageProps)}</span>
                                                        </div>
                                                        <div className="flex justify-between items-center">
                                                            <span className="text-muted-foreground">{t('Last Purchase')}</span>
                                                            <span className="font-medium whitespace-nowrap text-muted-foreground">
                                                                {cust.last_purchase_date ? formatDate(cust.last_purchase_date, pageProps) : '-'}
                                                            </span>
                                                        </div>
                                                    </div>
                                                </CardContent>
                                            </Card>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="text-center py-8 text-muted-foreground text-sm border border-dashed border-border rounded-md">
                                        {t('No customer data available')}
                                    </div>
                                )}
                            </>
                        )}

                        {/* Tab 3: Recent Transactions */}
                        {activeDataTab === 'transactions' && (
                            <>
                                {recent_transactions && recent_transactions.length > 0 ? (
                                    <div className="overflow-x-auto rounded-md border border-border">
                                        <Table className="min-w-[650px] w-full">
                                            <TableHeader className="bg-muted/40 dark:bg-muted/20">
                                                <TableRow className="border-b border-border hover:bg-transparent">
                                                    <TableHead className="w-12 text-center text-xs font-semibold uppercase tracking-wider text-muted-foreground px-2.5 sm:px-4 py-2.5 sm:py-3">#</TableHead>
                                                    <TableHead className="text-start text-xs font-semibold uppercase tracking-wider text-muted-foreground whitespace-nowrap px-2.5 sm:px-4 py-2.5 sm:py-3">{t('Date')}</TableHead>
                                                    <TableHead className="text-start text-xs font-semibold uppercase tracking-wider text-muted-foreground whitespace-nowrap px-2.5 sm:px-4 py-2.5 sm:py-3">{t('Type')}</TableHead>
                                                    <TableHead className="text-start text-xs font-semibold uppercase tracking-wider text-muted-foreground whitespace-nowrap px-2.5 sm:px-4 py-2.5 sm:py-3">{t('Module')}</TableHead>
                                                    <TableHead className="text-center text-xs font-semibold uppercase tracking-wider text-muted-foreground whitespace-nowrap px-2.5 sm:px-4 py-2.5 sm:py-3">{t('Amount')}</TableHead>
                                                    <TableHead className="text-center text-xs font-semibold uppercase tracking-wider text-muted-foreground whitespace-nowrap px-2.5 sm:px-4 py-2.5 sm:py-3">{t('Status')}</TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {paginatedTransactions.length > 0 ? (
                                                    paginatedTransactions.map((txn, idx) => (
                                                        <TableRow
                                                            key={`txn-${(transactionsPage - 1) * transactionsPerPageNum + idx}-${txn.date}-${txn.amount}`}
                                                            className="hover:bg-muted/50 dark:hover:bg-muted/30 transition-colors border-b border-border last:border-0"
                                                        >
                                                            <TableCell className="text-xs text-muted-foreground font-semibold text-center px-2.5 sm:px-4 py-2.5 sm:py-3">
                                                                {(transactionsPage - 1) * transactionsPerPageNum + idx + 1}
                                                            </TableCell>
                                                            <TableCell className="text-muted-foreground whitespace-nowrap text-start text-xs sm:text-sm px-2.5 sm:px-4 py-2.5 sm:py-3">
                                                                {txn.date ? formatDate(txn.date, pageProps) : '-'}
                                                            </TableCell>
                                                            <TableCell className="text-start px-2.5 sm:px-4 py-2.5 sm:py-3">
                                                                <span
                                                                    className={`px-2 py-0.5 rounded-full text-xs font-medium border ${getTypeBadgeStyles(
                                                                        txn.type
                                                                    )}`}
                                                                >
                                                                    {txn.type}
                                                                </span>
                                                            </TableCell>
                                                            <TableCell className="text-start whitespace-nowrap text-xs sm:text-sm font-medium text-foreground px-2.5 sm:px-4 py-2.5 sm:py-3">{txn.module}</TableCell>
                                                            <TableCell className="text-center font-medium whitespace-nowrap text-xs sm:text-sm text-foreground px-2.5 sm:px-4 py-2.5 sm:py-3">
                                                                {txn.formatted_amount}
                                                            </TableCell>
                                                            <TableCell className="text-center px-2.5 sm:px-4 py-2.5 sm:py-3">
                                                                <span
                                                                    className={`px-2 py-0.5 rounded-full text-xs font-medium border capitalize ${getStatusColor(
                                                                        txn.status
                                                                    )}`}
                                                                >
                                                                    {t(txn.status)}
                                                                </span>
                                                            </TableCell>
                                                        </TableRow>
                                                    ))
                                                ) : (
                                                    <TableRow>
                                                        <TableCell colSpan={6} className="text-center py-8 text-muted-foreground text-sm">
                                                            {t('No transaction data available')}
                                                        </TableCell>
                                                    </TableRow>
                                                )}
                                            </TableBody>
                                        </Table>

                                        {/* Pagination Controls */}
                                        <div className="flex flex-col sm:flex-row items-center justify-between gap-3 pt-3 pb-2 px-3 border-t border-border">
                                            <div className="text-xs sm:text-sm text-muted-foreground text-center sm:text-start">
                                                {t('Showing')} {(transactionsPage - 1) * transactionsPerPageNum + 1} {t('to')}{' '}
                                                {Math.min(
                                                    transactionsPage * transactionsPerPageNum,
                                                    recent_transactions.length
                                                )}{' '}
                                                {t('of')} {recent_transactions.length} {t('results')}
                                            </div>

                                            {totalTransactionsPages > 1 && (
                                                <div className="flex flex-wrap items-center justify-center gap-2">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => setTransactionsPage(transactionsPage - 1)}
                                                        disabled={transactionsPage === 1}
                                                        className="h-8 gap-1 text-xs px-2 sm:px-3"
                                                    >
                                                        <ChevronLeft className="h-3.5 w-3.5 rtl:rotate-180" />
                                                        <span className="hidden sm:inline">{t('Previous')}</span>
                                                    </Button>

                                                    <div className="flex items-center gap-2">
                                                        {Array.from({ length: totalTransactionsPages }, (_, i) => i + 1)
                                                            .filter(
                                                                (page) =>
                                                                page === 1 ||
                                                                page === totalTransactionsPages ||
                                                                (page >= transactionsPage - 1 && page <= transactionsPage + 1)
                                                            )
                                                            .map((page, index, array) => {
                                                                const showEllipsis = index > 0 && array[index - 1] !== page - 1;
                                                                return (
                                                                <React.Fragment key={`page-group-${page}`}>
                                                                        {showEllipsis && (
                                                                        <span key={`ellipsis-${page}`} className="px-1 text-xs text-muted-foreground">...</span>
                                                                    )}
                                                                    <Button
                                                                            key={`page-btn-${page}`}
                                                                        variant={transactionsPage === page ? 'default' : 'outline'}
                                                                        size="sm"
                                                                        onClick={() => setTransactionsPage(page)}
                                                                        className="h-8 w-8 p-0 text-xs"
                                                                    >
                                                                        {page}
                                                                    </Button>
                                                                </React.Fragment>
                                                             );
                                                             })}
                                                     </div>

                                                     <Button
                                                         variant="outline"
                                                         size="sm"
                                                         onClick={() => setTransactionsPage(transactionsPage + 1)}
                                                         disabled={transactionsPage === totalTransactionsPages}
                                                         className="h-8 gap-1 text-xs px-2 sm:px-3"
                                                     >
                                                         <span className="hidden sm:inline">{t('Next')}</span>
                                                         <ChevronRight className="h-3.5 w-3.5 rtl:rotate-180" />
                                                     </Button>
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                ) : (
                                    <div className="text-center py-8 text-muted-foreground text-sm border border-dashed border-border rounded-md">
                                        {t('No transaction data available')}
                                    </div>
                                )}
                            </>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}