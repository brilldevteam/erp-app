declare const route: (name: string, params?: any) => string;
import { Head, usePage, Link } from '@inertiajs/react';
import React, { useState, useEffect, useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { BarChart } from '@/components/charts/BarChart';
import { PieChart } from '@/components/charts/PieChart';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import {
    Package, ShoppingCart, Briefcase,
    ClipboardList, CreditCard,
    ChevronDown, ChevronUp, ChevronLeft, ChevronRight,
    DollarSign, TrendingUp, AlertCircle, Zap, Users, Clock
} from 'lucide-react';
import ExportButton from '../../Components/ExportButton';

interface OperationalAnalyticsProps extends Record<string, any> {
    inventory_management: {
        kpi: { total_products: number; total_stock_value: number; out_of_stock: number; active_warehouses: number };
        stock_by_category: Array<{ category_name: string; color: string; product_count: number; total_quantity: number; stock_value: number }>;
        stock_by_warehouse: Array<{ warehouse_name: string; city: string; product_count: number; total_units: number; stock_value: number }>;
        product_list: { data: Array<Record<string, any>>; current_page?: number; from?: number; to?: number; total?: number; last_page?: number; prev_page_url?: string | null; next_page_url?: string | null };
    };
    pos_analytics: {
        kpi: { today_revenue: number; today_transactions: number; avg_transaction_value: number; top_product_today: string | null };
        hourly_revenue: Array<{ sale_hour: number; transaction_count: number; revenue: number }>;
        week_comparison: Array<{ metric: string; this_week: number; last_week: number }>;
        top_products: Array<{ product_name: string; category_name: string; units_sold: number; revenue: number }>;
        top_selling_products: Array<{ id: number; product_name: string; sku: string; category_name: string; list_price: number; purchase_price: number; units_sold: number; revenue: number; cost: number; profit: number; margin_percentage: number }>;
        transactions: { data: Array<Record<string, any>>; current_page?: number; from?: number; to?: number; total?: number; last_page?: number; prev_page_url?: string | null; next_page_url?: string | null };
    };
    project_management: {
        kpi: { active_projects: number; completed_this_month: number; delayed_projects: number; budget_utilization: number };
        status_distribution: Array<{ status: string; project_count: number; total_budget: number }>;
        budget_vs_milestone: Array<Record<string, any>>;
        project_list: { data: Array<Record<string, any>>; current_page?: number; from?: number; to?: number; total?: number; last_page?: number; prev_page_url?: string | null; next_page_url?: string | null };
    };
    purchase_vendor_analytics: {
        kpi: { purchases_this_month: number; pending_bills: number; pending_bill_amount: number; overdue_bills: number; unique_vendors: number };
        monthly_trend: Array<{ month: string; invoice_count: number; subtotal_amount: number; total_tax: number; total_amount: number; paid_amount: number; outstanding_amount: number }>;
        status_distribution: Array<{ status: string; invoice_count: number; total_amount: number; outstanding: number }>;
        vendor_summary: Array<{ user_id: number; vendor_name: string; vendor_code: string; vendor_email: string; contact_person_name: string; contact_person_mobile: string; total_invoices: number; total_purchased: number; total_paid: number; total_outstanding: number; overdue_count: number; pending_count: number; last_purchase_date: string; avg_invoice_value: number }>;
        purchase_invoices: { data: Array<Record<string, any>>; current_page?: number; from?: number; to?: number; total?: number; last_page?: number; prev_page_url?: string | null; next_page_url?: string | null };
        expense_category_totals: Array<{ category_name: string; category_code: string; total_amount: number; expense_count: number }>;
        operational_expenses: { data: Array<Record<string, any>>; current_page?: number; from?: number; to?: number; total?: number; last_page?: number; prev_page_url?: string | null; next_page_url?: string | null };
    };
}

// Compact KPI card — smaller footprint than four stacked CardHeader/CardContent
// lines, so the stat row takes noticeably less vertical space on every tab.
function Kpi({ label, value, tone = 'default', icon: Icon }: { label: string; value: React.ReactNode; tone?: 'default' | 'green' | 'blue' | 'yellow' | 'red' | 'orange'; icon?: any }) {
    const toneClass: Record<string, string> = {
        default: 'text-foreground',
        green: 'text-green-600 dark:text-green-400',
        blue: 'text-blue-600 dark:text-blue-400',
        yellow: 'text-yellow-600 dark:text-yellow-400',
        red: 'text-red-600 dark:text-red-400',
        orange: 'text-orange-600 dark:text-orange-400',
    };
    return (
        <Card className="border border-border bg-card shadow-none">
            <CardContent className="p-3 sm:p-4 flex items-center justify-between gap-2">
                <div className="min-w-0 flex-1">
                    <div className="text-[11px] font-medium text-muted-foreground leading-tight mb-1 truncate">{label}</div>
                    <div className={`text-base sm:text-lg md:text-xl font-bold leading-tight truncate ${toneClass[tone]}`}>{value}</div>
                </div>
                {Icon && <Icon className={`h-4 w-4 shrink-0 ${toneClass[tone]}`} />}
            </CardContent>
        </Card>
    );
}

export default function OperationalAnalytics() {
    const { t } = useTranslation();
    const props = usePage<OperationalAnalyticsProps>().props;
    const { inventory_management, pos_analytics, project_management, purchase_vendor_analytics } = props;
    const pageProps = props as any;


    const [activeCategoryIndex, setActiveCategoryIndex] = useState<number | undefined>(undefined);

    const categoryPieData = useMemo(() => {
        const items = inventory_management?.stock_by_category || [];
        const fallbackColors = [
            '#ef4444', '#3b82f6', '#10b981', '#f59e0b', '#06b6d4',
            '#ec4899', '#8b5cf6', '#f97316', '#84cc16', '#14b8a6',
            '#6366f1', '#d946ef', '#0ea5e9', '#eab308', '#22c55e'
        ];
        return items
            .filter((c: any) => parseFloat(c.stock_value || 0) > 0 && c.category_name)
            .sort((a: any, b: any) => (parseFloat(b.stock_value) || 0) - (parseFloat(a.stock_value) || 0))
            .map((c: any, index: number) => ({
                name: c.category_name,
                category_name: c.category_name,
                value: parseFloat(c.stock_value) || 0,
                stock_value: parseFloat(c.stock_value) || 0,
                product_count: c.product_count,
                total_quantity: c.total_quantity,
                color: c.color && c.color.trim() !== '' ? c.color : fallbackColors[index % fallbackColors.length]
            }));
    }, [inventory_management]);

    const [expandedPos, setExpandedPos] = useState<number | null>(null);
    const [posDetails, setPosDetails] = useState<Record<number, any>>({});
    const [loadingPosDetail, setLoadingPosDetail] = useState<number | null>(null);
    const [productPagePerPage, setProductPagePerPage] = useState('10');
    const [productPage, setProductPage] = useState(1);
    const [posPagePerPage, setPosPagePerPage] = useState('10');
    const [posPage, setPosPage] = useState(1);
    const [projectPagePerPage, setProjectPagePerPage] = useState('10');
    const [projectPage, setProjectPage] = useState(1);
    const [showProductFilters, setShowProductFilters] = useState(false);
    const [productSortField, setProductSortField] = useState('product_name');
    const [productSortDir, setProductSortDir] = useState<'asc' | 'desc'>('asc');
    const [productFilters, setProductFilters] = useState({ stock_status: 'all' });
    const [showPosFilters, setShowPosFilters] = useState(false);
    const [posSortField, setPosSortField] = useState('sale_number');
    const [posSortDir, setPosSortDir] = useState<'asc' | 'desc'>('desc');
    const [posFilters, setPositFilters] = useState({ status: 'all' });
    const [showProjectFilters, setShowProjectFilters] = useState(false);
    const [projectSortField, setProjectSortField] = useState('project_name');
    const [projectSortDir, setProjectSortDir] = useState<'asc' | 'desc'>('asc');
    const [projectFilters, setProjectFilters] = useState({ status: 'all' });
    const [purchasePagePerPage, setPurchasePagePerPage] = useState('10');
    const [purchasePage, setPurchasePage] = useState(1);
    const [showPurchaseFilters, setShowPurchaseFilters] = useState(false);
    const [purchaseSortField, setPurchaseSortField] = useState('invoice_date');
    const [purchaseSortDir, setPurchaseSortDir] = useState<'asc' | 'desc'>('desc');
    const [purchaseFilters, setPurchaseFilters] = useState({ status: 'all' });
    const [vendorSortField, setVendorSortField] = useState('total_purchased');
    const [vendorSortDir, setVendorSortDir] = useState<'asc' | 'desc'>('desc');
    const [expensePagePerPage, setExpensePagePerPage] = useState('10');
    const [expensePage, setExpensePage] = useState(1);
    const [showExpenseFilters, setShowExpenseFilters] = useState(false);
    const [expenseSortField, setExpenseSortField] = useState('expense_date');
    const [expenseSortDir, setExpenseSortDir] = useState<'asc' | 'desc'>('desc');
    const [expenseFilters, setExpenseFilters] = useState({ status: 'all' });

    const displayDate = (date?: string | null) => date ? formatDate(date, pageProps) : '-';

    const handleProductPerPageChange = (value: string) => {
        setProductPagePerPage(value);
        setProductPage(1);
    };
    const handlePosPerPageChange = (value: string) => {
        setPosPagePerPage(value);
        setPosPage(1);
    };
    const handleProjectPerPageChange = (value: string) => {
        setProjectPagePerPage(value);
        setProjectPage(1);
    };

    const sortRecords = (records: Array<Record<string, any>>, field: string, direction: 'asc' | 'desc') => {
        return [...records].sort((a: any, b: any) => {
            const aVal = a[field];
            const bVal = b[field];
            const aNum = Number(aVal);
            const bNum = Number(bVal);

            if (aVal !== null && bVal !== null && aVal !== '' && bVal !== '' && !Number.isNaN(aNum) && !Number.isNaN(bNum)) {
                return direction === 'asc' ? aNum - bNum : bNum - aNum;
            }

            return direction === 'asc'
                ? String(aVal ?? '').localeCompare(String(bVal ?? ''))
                : String(bVal ?? '').localeCompare(String(aVal ?? ''));
        });
    };

    const getSortIcon = (activeField: string, field: string, direction: 'asc' | 'desc') => {
        if (activeField !== field) return <ChevronDown className="h-4 w-4 ms-1 inline-block" />;
        return direction === 'asc' ? <ChevronUp className="h-4 w-4 ms-1 inline-block" /> : <ChevronDown className="h-4 w-4 ms-1 inline-block" />;
    };



    const fetchPosDetail = async (posId: number) => {
        if (posDetails[posId]) return;
        setLoadingPosDetail(posId);
        try {
            const res = await fetch(route('smart-analytics.operations.pos-detail', posId), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const data = await res.json();
            setPosDetails(prev => ({ ...prev, [posId]: data }));
        } catch (err) {
            console.error('Failed to fetch POS detail', err);
        } finally {
            setLoadingPosDetail(null);
        }
    };

    const handlePosExpand = (posId: number) => {
        if (expandedPos === posId) {
            setExpandedPos(null);
        } else {
            setExpandedPos(posId);
            fetchPosDetail(posId);
        }
    };





    const projectStatusColors: Record<string, string> = {
        Ongoing: '#3b82f6', Onhold: '#f59e0b', Finished: '#10b981',
    };

    const getPurchaseStatusColor = (status: string): string => {
        const colors: Record<string, string> = {
            paid: '#10b981', posted: '#3b82f6', partial: '#f59e0b',
            overdue: '#ef4444', draft: '#6b7280',
        };
        return colors[status] || '#6b7280';
    };

    const stockBadge = (status: string) => {
        switch (status) {
            case 'In Stock': return 'text-green-600 dark:text-green-400 bg-green-100 dark:bg-green-950/40 border-green-200 dark:border-green-800/40';
            case 'Low Stock': return 'text-yellow-600 dark:text-yellow-400 bg-yellow-100 dark:bg-yellow-950/40 border-yellow-200 dark:border-yellow-800/40';
            default: return 'text-red-600 dark:text-red-400 bg-red-100 dark:bg-red-950/40 border-red-200 dark:border-red-800/40';
        }
    };

    const getHealthStatusColor = (status: string): string => {
        const colors: Record<string, string> = {
            'On Track': '#10b981', 'At Risk': '#f59e0b', 'Delayed': '#ef4444',
        };
        return colors[status] || '#6b7280';
    };

    // Product table sorting & filtering
    const handleProductSort = (field: string) => {
        const newDir: 'asc' | 'desc' = productSortField === field && productSortDir === 'desc' ? 'asc' : 'desc';
        setProductSortField(field);
        setProductSortDir(newDir);
    };

    const getProductSortIcon = (field: string) => {
        return getSortIcon(productSortField, field, productSortDir);
    };

    const getSortedProductList = () => {
        const products = sortRecords(inventory_management.product_list.data || [], productSortField, productSortDir);
        if (productFilters.stock_status !== 'all') {
            return products.filter((p: any) => p.stock_status === productFilters.stock_status);
        }
        return products.slice((productPage - 1) * productPerPageNum, productPage * productPerPageNum);
    };

    const productPerPageNum = parseInt(productPagePerPage, 10);
    const productTotalPages = Math.ceil((inventory_management.product_list.total || 0) / productPerPageNum);
    const productFrom = inventory_management.product_list.total > 0 ? (productPage - 1) * productPerPageNum + 1 : 0;
    const productTo = Math.min(productPage * productPerPageNum, inventory_management.product_list.total);

    const getProductPageNumbers = () => {
        const totalPages = productTotalPages || 1;
        const p: (number | string)[] = [];
        if (totalPages <= 7) {
            for (let i = 1; i <= totalPages; i++) p.push(i);
        } else {
            p.push(1);
            if (productPage > 3) p.push('...');
            const s = Math.max(2, productPage - 1);
            const e = Math.min(totalPages - 1, productPage + 1);
            for (let i = s; i <= e; i++) p.push(i);
            if (productPage < totalPages - 2) p.push('...');
            p.push(totalPages);
        }
        return p;
    };

    // POS table sorting & filtering
    const handlePosSort = (field: string) => {
        const newDir: 'asc' | 'desc' = posSortField === field && posSortDir === 'desc' ? 'asc' : 'desc';
        setPosSortField(field);
        setPosSortDir(newDir);
    };

    const getPosSortIcon = (field: string) => {
        return getSortIcon(posSortField, field, posSortDir);
    };

    const posPerPageNum = parseInt(posPagePerPage, 10);
    const posTotalPages = Math.ceil((pos_analytics.transactions.total || 0) / posPerPageNum);
    const posFrom = pos_analytics.transactions.total > 0 ? (posPage - 1) * posPerPageNum + 1 : 0;
    const posTo = Math.min(posPage * posPerPageNum, pos_analytics.transactions.total);

    const getSortedPosList = () => {
        const items = sortRecords(pos_analytics.transactions.data || [], posSortField, posSortDir);
        if (posFilters.status !== 'all') {
            return items.filter((item: any) => item.status === posFilters.status);
        }
        return items.slice((posPage - 1) * posPerPageNum, posPage * posPerPageNum);
    };

    const getPosPageNumbers = () => {
        const totalPages = posTotalPages || 1;
        const p: (number | string)[] = [];
        if (totalPages <= 7) {
            for (let i = 1; i <= totalPages; i++) p.push(i);
        } else {
            p.push(1);
            if (posPage > 3) p.push('...');
            const s = Math.max(2, posPage - 1);
            const e = Math.min(totalPages - 1, posPage + 1);
            for (let i = s; i <= e; i++) p.push(i);
            if (posPage < totalPages - 2) p.push('...');
            p.push(totalPages);
        }
        return p;
    };

    // Project table sorting & filtering
    const handleProjectSort = (field: string) => {
        const newDir: 'asc' | 'desc' = projectSortField === field && projectSortDir === 'desc' ? 'asc' : 'desc';
        setProjectSortField(field);
        setProjectSortDir(newDir);
    };

    const getProjectSortIcon = (field: string) => {
        return getSortIcon(projectSortField, field, projectSortDir);
    };

    const projectPerPageNum = parseInt(projectPagePerPage, 10);
    const projectTotalPages = Math.ceil((project_management.project_list.total || 0) / projectPerPageNum);
    const projectFrom = project_management.project_list.total > 0 ? (projectPage - 1) * projectPerPageNum + 1 : 0;
    const projectTo = Math.min(projectPage * projectPerPageNum, project_management.project_list.total);

    const getSortedProjectList = () => {
        const projects = sortRecords(project_management.project_list.data || [], projectSortField, projectSortDir);
        if (projectFilters.status !== 'all') {
            return projects.filter((p: any) => p.status === projectFilters.status);
        }
        return projects.slice((projectPage - 1) * projectPerPageNum, projectPage * projectPerPageNum);
    };

    const getProjectPageNumbers = () => {
        const totalPages = projectTotalPages || 1;
        const p: (number | string)[] = [];
        if (totalPages <= 7) {
            for (let i = 1; i <= totalPages; i++) p.push(i);
        } else {
            p.push(1);
            if (projectPage > 3) p.push('...');
            const s = Math.max(2, projectPage - 1);
            const e = Math.min(totalPages - 1, projectPage + 1);
            for (let i = s; i <= e; i++) p.push(i);
            if (projectPage < totalPages - 2) p.push('...');
            p.push(totalPages);
        }
        return p;
    };

    const handlePurchaseSort = (field: string) => {
        const newDir: 'asc' | 'desc' = purchaseSortField === field && purchaseSortDir === 'desc' ? 'asc' : 'desc';
        setPurchaseSortField(field);
        setPurchaseSortDir(newDir);
    };

    const getPurchaseSortIcon = (field: string) => getSortIcon(purchaseSortField, field, purchaseSortDir);

    const handlePurchasePerPageChange = (value: string) => {
        setPurchasePagePerPage(value);
        setPurchasePage(1);
    };

    const purchasePerPageNum = parseInt(purchasePagePerPage, 10);
    const purchaseTotalPages = Math.ceil((purchase_vendor_analytics.purchase_invoices.total || 0) / purchasePerPageNum);
    const purchaseFrom = purchase_vendor_analytics.purchase_invoices.total > 0 ? (purchasePage - 1) * purchasePerPageNum + 1 : 0;
    const purchaseTo = Math.min(purchasePage * purchasePerPageNum, purchase_vendor_analytics.purchase_invoices.total);

    const getSortedPurchaseInvoices = () => {
        const invoices = sortRecords(purchase_vendor_analytics.purchase_invoices.data || [], purchaseSortField, purchaseSortDir);
        let filtered = invoices;
        if (purchaseFilters.status !== 'all') {
            filtered = invoices.filter((inv: any) => inv.status === purchaseFilters.status);
        }
        return filtered.slice((purchasePage - 1) * purchasePerPageNum, purchasePage * purchasePerPageNum);
    };

    const getPurchasePageNumbers = () => {
        const totalPages = purchaseTotalPages || 1;
        const p: (number | string)[] = [];
        if (totalPages <= 7) {
            for (let i = 1; i <= totalPages; i++) p.push(i);
        } else {
            p.push(1);
            if (purchasePage > 3) p.push('...');
            const s = Math.max(2, purchasePage - 1);
            const e = Math.min(totalPages - 1, purchasePage + 1);
            for (let i = s; i <= e; i++) p.push(i);
            if (purchasePage < totalPages - 2) p.push('...');
            p.push(totalPages);
        }
        return p;
    };

    const handleVendorSort = (field: string) => {
        const newDir: 'asc' | 'desc' = vendorSortField === field && vendorSortDir === 'desc' ? 'asc' : 'desc';
        setVendorSortField(field);
        setVendorSortDir(newDir);
    };

    const getVendorSortIcon = (field: string) => getSortIcon(vendorSortField, field, vendorSortDir);

    const getSortedVendorSummary = () => sortRecords(purchase_vendor_analytics.vendor_summary || [], vendorSortField, vendorSortDir);

    const handleExpenseSort = (field: string) => {
        const newDir: 'asc' | 'desc' = expenseSortField === field && expenseSortDir === 'desc' ? 'asc' : 'desc';
        setExpenseSortField(field);
        setExpenseSortDir(newDir);
    };

    const getExpenseSortIcon = (field: string) => getSortIcon(expenseSortField, field, expenseSortDir);

    const handleExpensePerPageChange = (value: string) => {
        setExpensePagePerPage(value);
        setExpensePage(1);
    };

    const expensePerPageNum = parseInt(expensePagePerPage, 10);
    const expenseTotalPages = Math.ceil((purchase_vendor_analytics.operational_expenses.total || 0) / expensePerPageNum);
    const expenseFrom = purchase_vendor_analytics.operational_expenses.total > 0 ? (expensePage - 1) * expensePerPageNum + 1 : 0;
    const expenseTo = Math.min(expensePage * expensePerPageNum, purchase_vendor_analytics.operational_expenses.total);

    const getSortedExpenses = () => {
        const expenses = sortRecords(purchase_vendor_analytics.operational_expenses.data || [], expenseSortField, expenseSortDir);
        let filtered = expenses;
        if (expenseFilters.status !== 'all') {
            filtered = expenses.filter((exp: any) => exp.status === expenseFilters.status);
        }
        return filtered.slice((expensePage - 1) * expensePerPageNum, expensePage * expensePerPageNum);
    };

    const getExpensePageNumbers = () => {
        const totalPages = expenseTotalPages || 1;
        const p: (number | string)[] = [];
        if (totalPages <= 7) {
            for (let i = 1; i <= totalPages; i++) p.push(i);
        } else {
            p.push(1);
            if (expensePage > 3) p.push('...');
            const s = Math.max(2, expensePage - 1);
            const e = Math.min(totalPages - 1, expensePage + 1);
            for (let i = s; i <= e; i++) p.push(i);
            if (expensePage < totalPages - 2) p.push('...');
            p.push(totalPages);
        }
        return p;
    };


    // Tab definitions used to render the nav strip — keeping this as data
    // means adding/removing a section never requires touching markup twice.
    const tabs = [
        { value: 'inventory', label: t('Inventory & Stock'), icon: Package },
        { value: 'pos', label: t('POS Analytics'), icon: ShoppingCart },
        { value: 'projects', label: t('Projects'), icon: Briefcase },
        { value: 'purchase', label: t('Purchase & Vendor'), icon: CreditCard },
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Smart Dashboard'), url: route('smart-analytics.dashboard') },
                { label: t('Operational Analytics') }
            ]}
            pageTitle={t('Operational Analytics')}
        >
            <Head title={t('Operational Analytics')} />

            <Tabs defaultValue="inventory" className="w-full">
                {/* Sticky tab strip: one section is visible at a time, so the
                   page that used to be 4 screens tall is now a single
                   screen's worth of content per tab. */}
                <TabsList className="sticky top-0 z-10 mb-4 sm:mb-6 h-auto w-full flex-wrap justify-start gap-1 sm:gap-1.5 overflow-x-auto bg-muted/60 p-1.5 backdrop-blur supports-[backdrop-filter]:bg-muted/50 border border-border rounded-lg">
                    {tabs.map(({ value, label, icon: Icon }) => (
                        <TabsTrigger key={value} value={value} className="gap-1 sm:gap-1.5 whitespace-nowrap text-xs sm:text-sm px-2.5 sm:px-3 py-1.5">
                            <Icon className="h-3.5 w-3.5" />
                            <span>{label}</span>
                        </TabsTrigger>
                    ))}
                </TabsList>

                {/* ==================== TAB 1: INVENTORY & STOCK MANAGEMENT ==================== */}
                <TabsContent value="inventory" className="mt-0 space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-2 xl:grid-cols-4 gap-2 sm:gap-3">
                        <Kpi label={t('Total Products')} value={inventory_management.kpi.total_products} icon={Package} tone="blue" />
                        <Kpi label={t('Stock Value')} value={formatCurrency(inventory_management.kpi.total_stock_value || 0, pageProps)} icon={DollarSign} tone="green" />
                        <Kpi label={t('Out of Stock')} value={inventory_management.kpi.out_of_stock} icon={AlertCircle} tone="red" />
                        <Kpi label={t('Active Warehouses')} value={inventory_management.kpi.active_warehouses} icon={ClipboardList} tone="orange" />
                    </div>

                    <div className="grid grid-cols-1 lg:grid-cols-1 xl:grid-cols-2 gap-4">
                        <Card className="border border-border bg-card shadow-none">
                            <CardHeader className="p-4 pb-2 border-b border-border/60"><CardTitle className="text-sm sm:text-base font-semibold">{t('Stock by Category')}</CardTitle></CardHeader>
                            <CardContent className="h-auto min-h-[380px] md:h-96 p-3 sm:p-4 pt-2">
                                {categoryPieData && categoryPieData.length > 0 ? (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 items-center h-full">
                                        <div className="flex items-center justify-center w-full h-full min-h-[220px]">
                                    <PieChart
                                                data={categoryPieData}
                                                dataKey="value"
                                                nameKey="name"
                                                height={240}
                                                donut
                                                showLegend={false}
                                                showTooltip
                                                activeIndex={activeCategoryIndex}
                                            />
                                        </div>
                                        <div className="w-full min-h-[240px] max-h-72 sm:max-h-80 md:h-full md:max-h-[320px] overflow-y-auto space-y-2 pe-2 ps-0.5">
                                            {categoryPieData.map((item: any, index: number) => (
                                                <div
                                                    key={index}
                                                    onClick={() => setActiveCategoryIndex(activeCategoryIndex === index ? undefined : index)}
                                                    onMouseEnter={() => setActiveCategoryIndex(index)}
                                                    onMouseLeave={() => setActiveCategoryIndex(undefined)}
                                                    className={`flex items-center justify-between p-2 sm:p-2.5 rounded-lg border transition-all cursor-pointer ${
                                                        activeCategoryIndex === index
                                                            ? 'border-primary/50 bg-primary/5 shadow-xs'
                                                            : 'border-border/60 bg-muted/20 hover:bg-muted/40'
                                                    }`}
                                                >
                                                    <div className="flex items-center gap-2.5 min-w-0">
                                                        <span className="h-2.5 w-2.5 rounded-full shrink-0" style={{ backgroundColor: item.color }} />
                                                        <span className="text-xs sm:text-sm font-medium text-foreground truncate" title={item.name}>
                                                            {item.name}
                                                        </span>
                                                    </div>
                                                    <span className="text-xs sm:text-sm font-semibold text-muted-foreground shrink-0 ms-2">
                                                        {formatCurrency(item.stock_value, pageProps)}
                                                    </span>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                ) : (
                                    <div className="flex items-center justify-center h-full min-h-[240px]">
                                        <PieChart
                                            data={[
                                                { name: t("No Data"), value: 100, color: "#e5e7eb" }
                                            ]}
                                            dataKey="value"
                                            nameKey="name"
                                            donut
                                            showLegend={false}
                                            showTooltip={false}
                                            height={240}
                                        />
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                        <Card className="border border-border bg-card shadow-none">
                            <CardHeader className="p-4 pb-2 border-b border-border/60"><CardTitle className="text-sm sm:text-base font-semibold">{t('Stock by Warehouse')}</CardTitle></CardHeader>
                            <CardContent className="h-80 sm:h-96 p-3 sm:p-4 pt-2">
                                {inventory_management.stock_by_warehouse && inventory_management.stock_by_warehouse.length > 0 ? (
                                    <div className="w-full h-full">
                                    <BarChart
                                        data={inventory_management.stock_by_warehouse.map((w: any) => ({
                                            warehouse_name: w.warehouse_name,
                                            'Stock Value': parseFloat(w.stock_value) || 0,
                                            product_count: w.product_count,
                                            total_units: w.total_units,
                                            city: w.city
                                        }))}
                                        dataKey="Stock Value"
                                        xAxisKey="warehouse_name"
                                        color="#3b82f6"
                                        height={290}
                                    />
                                    </div>
                                ) : (
                                    <div className="flex items-center justify-center h-full text-muted-foreground text-xs sm:text-sm">{t('No warehouse data')}</div>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="border border-border bg-card shadow-none">
                        <CardHeader className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 p-3 sm:p-4 border-b border-border">
                            <CardTitle className="text-sm sm:text-base font-semibold">{t('Complete Product Stock List')}</CardTitle>
                            <div className="flex items-center gap-1.5 sm:gap-2 w-full sm:w-auto justify-between sm:justify-end flex-nowrap overflow-x-auto no-scrollbar py-0.5">
                                <Select value={productPagePerPage} onValueChange={handleProductPerPageChange}>
                                    <SelectTrigger className="h-8 sm:h-9 text-xs sm:text-sm px-2 sm:px-3 w-auto min-w-[95px] sm:w-32 shrink-0 [&>svg]:ms-1">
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
                                    data={getSortedProductList()}
                                    columns={[
                                        { key: 'product_name', header: t('Product') },
                                        { key: 'sku', header: t('SKU') },
                                        { key: 'category_name', header: t('Category') },
                                        { key: 'type', header: t('Type') },
                                        { key: 'unit', header: t('Unit') },
                                        { key: 'purchase_price', header: t('Purchase Price'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'sale_price', header: t('Sale Price'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'margin', header: t('Margin'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'total_stock', header: t('Stock') },
                                        { key: 'stock_value', header: t('Value'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'stock_status', header: t('Status') },
                                    ]}
                                    filename="product-stock-list"
                                    title={t('Complete Product Stock List')}
                                    className="h-8 sm:h-9 px-2 sm:px-3 gap-1 sm:gap-1.5 text-xs sm:text-sm shrink-0"
                                />
                            </div>
                        </CardHeader>
                        <CardContent className="p-0">
                            {inventory_management.product_list.data && inventory_management.product_list.data.length > 0 ? (
                                <div className="overflow-x-auto w-full">
                                    <Table>
                                        <TableHeader className="bg-muted/40 dark:bg-muted/20">
                                            <TableRow>
                                                <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProductSort('product_name')}>{t('Product')} {getProductSortIcon('product_name')}</TableHead>
                                                <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Category')}</TableHead>
                                                <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProductSort('type')}>{t('Type')} {getProductSortIcon('type')}</TableHead>
                                                <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Unit')}</TableHead>
                                                <TableHead className="text-end cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProductSort('purchase_price')}>{t('Purchase Price')} {getProductSortIcon('purchase_price')}</TableHead>
                                                <TableHead className="text-end cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProductSort('sale_price')}>{t('Sale Price')} {getProductSortIcon('sale_price')}</TableHead>
                                                <TableHead className="text-end cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProductSort('margin')}>{t('Margin')} {getProductSortIcon('margin')}</TableHead>
                                                <TableHead className="text-end cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProductSort('total_stock')}>{t('Stock')} {getProductSortIcon('total_stock')}</TableHead>
                                                <TableHead className="text-end cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProductSort('stock_value')}>{t('Value')} {getProductSortIcon('stock_value')}</TableHead>
                                                <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Status')}</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {getSortedProductList().map((product: any) => (
                                                <TableRow key={product.id} className="hover:bg-muted/50">
                                                    <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                        <div className="flex flex-col">
                                                            <span className="font-medium text-foreground">{product.product_name}</span>
                                                            <span className="text-xs text-muted-foreground">
                                                                {product.sku}
                                                            </span>
                                                        </div>
                                                    </TableCell>
                                                    <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                        {product.category_name ? (
                                                            <span className="text-xs px-1.5 py-0.5 rounded-full font-medium"
                                                                style={{ backgroundColor: product.category_color + '20', color: product.category_color, border: `1px solid ${product.category_color}` }}>
                                                                {product.category_name}
                                                            </span>
                                                        ) : '-'}
                                                    </TableCell>
                                                    <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm capitalize text-foreground">{product.type}</TableCell>
                                                    <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{product.unit || '-'}</TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{formatCurrency(product.purchase_price, pageProps)}</TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{formatCurrency(product.sale_price, pageProps)}</TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                        <span className={product.margin >= 0 ? 'text-green-600 dark:text-green-400 font-medium' : 'text-red-600 dark:text-red-400 font-medium'}>
                                                            {formatCurrency(product.margin, pageProps)}
                                                            <span className="text-xs ms-1">({product.margin_percentage}%)</span>
                                                        </span>
                                                    </TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{product.total_stock}</TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm font-medium text-foreground">{formatCurrency(product.stock_value || 0, pageProps)}</TableCell>
                                                    <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                        <span className={`text-xs px-2 py-0.5 rounded-full border ${stockBadge(product.stock_status)}`}>
                                                            {product.stock_status}
                                                        </span>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                    <div className="flex flex-col sm:flex-row items-center justify-between gap-3 px-4 py-3 border-t border-border">
                                        <span className="text-xs sm:text-sm text-muted-foreground text-center sm:text-start">
                                            {t('Showing')} {productFrom} {t('to')} {productTo} {t('of')} {inventory_management.product_list.total} {t('results')}
                                        </span>
                                        {productTotalPages > 1 && (
                                            <div className="flex items-center gap-2 flex-wrap justify-center">
                                                <Button variant="outline" size="sm" onClick={() => setProductPage(productPage - 1)} disabled={productPage === 1} className="h-8 text-xs gap-1">
                                                    <ChevronLeft className="h-4 w-4 rtl:rotate-180" />
                                                    <span>{t('Previous')}</span>
                                                </Button>
                                                <div className="flex items-center gap-1">
                                                    {getProductPageNumbers().map((p, i) =>
                                                        typeof p === 'number' ? (
                                                            <Button key={i} variant={productPage === p ? 'default' : 'outline'} size="sm" onClick={() => setProductPage(p)} className="h-8 w-8 p-0 text-xs">
                                                                {p}
                                                            </Button>
                                                        ) : (
                                                            <span key={i} className="px-1 text-xs text-muted-foreground">...</span>
                                                        )
                                                    )}
                                                </div>
                                                <Button variant="outline" size="sm" onClick={() => setProductPage(productPage + 1)} disabled={productPage === productTotalPages} className="h-8 text-xs gap-1">
                                                    <span>{t('Next')}</span>
                                                    <ChevronRight className="h-4 w-4 rtl:rotate-180" />
                                                </Button>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            ) : (
                                <div className="text-center py-8 text-muted-foreground text-sm">{t('No product data')}</div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>

                {/* ==================== TAB 2: POS ANALYTICS ==================== */}
                <TabsContent value="pos" className="mt-0 space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-2 xl:grid-cols-4 gap-2 sm:gap-3">
                        <Kpi label={t("Today's Revenue")} value={formatCurrency(pos_analytics.kpi.today_revenue || 0, pageProps)} icon={DollarSign} tone="green" />
                        <Kpi label={t('Today Transactions')} value={pos_analytics.kpi.today_transactions} icon={ShoppingCart} tone="blue" />
                        <Kpi label={t('Avg Transaction')} value={formatCurrency(pos_analytics.kpi.avg_transaction_value || 0, pageProps)} icon={TrendingUp} tone="orange" />
                        <Kpi label={t('Top Product Today')} value={pos_analytics.kpi.top_product_today || '-'} icon={Zap} tone="yellow" />
                    </div>

                    <div className="grid grid-cols-1 lg:grid-cols-1 xl:grid-cols-2 gap-4">
                        <Card className="border border-border bg-card shadow-none">
                            <CardHeader className="p-4 pb-2 border-b border-border/60">
                                <CardTitle className="text-sm sm:text-base font-semibold">{t('Week Comparison (Revenue vs Returns)')}</CardTitle>
                            </CardHeader>
                            <CardContent className="p-4 h-72 sm:h-80">
                                {pos_analytics.week_comparison && pos_analytics.week_comparison.length > 0 ? (
                                    <div className="w-full h-full">
                                    <BarChart
                                        data={pos_analytics.week_comparison.map((w: any) => ({
                                            metric: w.metric,
                                            'This Week': parseFloat(w.this_week) || 0,
                                            'Last Week': parseFloat(w.last_week) || 0
                                        }))}
                                        dataKey="This Week"
                                        xAxisKey="metric"
                                        color="#3b82f6"
                                        height={250}
                                        bars={[
                                            { dataKey: 'This Week', color: '#3b82f6', name: t('This Week') },
                                            { dataKey: 'Last Week', color: '#10b981', name: t('Last Week') },
                                        ]}
                                        showLegend
                                    />
                                    </div>
                                ) : (
                                    <div className="flex items-center justify-center h-full text-muted-foreground text-sm">{t('No comparison data')}</div>
                                )}
                            </CardContent>
                        </Card>
                        <Card className="border border-border bg-card shadow-none">
                            <CardHeader className="p-4 pb-2 border-b border-border/60">
                                <CardTitle className="text-sm sm:text-base font-semibold">{t('Top Products This Week')}</CardTitle>
                            </CardHeader>
                            <CardContent className="p-4 h-72 sm:h-80">
                                {pos_analytics.top_products && pos_analytics.top_products.length > 0 ? (
                                    <div className="w-full h-full">
                                    <BarChart
                                        data={pos_analytics.top_products.map((p: any) => ({
                                            product_name: p.product_name,
                                            'Revenue': parseFloat(p.revenue) || 0,
                                            'Units Sold': parseInt(p.units_sold) || 0,
                                            category_name: p.category_name
                                        }))}
                                        dataKey="Revenue"
                                        xAxisKey="product_name"
                                        color="#8b5cf6"
                                        height={250}
                                    />
                                    </div>
                                ) : (
                                    <div className="flex items-center justify-center h-full text-muted-foreground text-sm">{t('No product data')}</div>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="border border-border bg-card shadow-none">
                        <CardHeader className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 p-3 sm:p-4 border-b border-border">
                            <CardTitle className="text-sm sm:text-base font-semibold">{t('POS Transactions')}</CardTitle>
                            <div className="flex items-center gap-1.5 sm:gap-2 w-full sm:w-auto justify-between sm:justify-end flex-nowrap overflow-x-auto no-scrollbar py-0.5">
                                <Select value={posPagePerPage} onValueChange={handlePosPerPageChange}>
                                    <SelectTrigger className="h-8 sm:h-9 text-xs sm:text-sm px-2 sm:px-3 w-auto min-w-[95px] sm:w-32 shrink-0 [&>svg]:ms-1">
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
                                    data={getSortedPosList()}
                                    columns={[
                                        { key: 'sale_number', header: t('Sale #') },
                                        { key: 'pos_date', header: t('Date'), render: (v: string) => displayDate(v) },
                                        { key: 'customer_name', header: t('Customer') },
                                        { key: 'warehouse_name', header: t('Warehouse') },
                                        { key: 'items_count', header: t('Items') },
                                        { key: 'total_paid', header: t('Total'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'status', header: t('Status') },
                                    ]}
                                    filename="pos-transactions"
                                    title={t('POS Transactions')}
                                    className="h-8 sm:h-9 px-2 sm:px-3 gap-1 sm:gap-1.5 text-xs sm:text-sm shrink-0"
                                />
                            </div>
                        </CardHeader>
                        <CardContent className="p-0">
                            {pos_analytics.transactions.data && pos_analytics.transactions.data.length > 0 ? (
                                <div className="overflow-x-auto w-full">
                                    <Table>
                                        <TableHeader className="bg-muted/40 dark:bg-muted/20">
                                            <TableRow>
                                                <TableHead className="w-8 px-2 sm:px-3 text-center whitespace-nowrap py-2 sm:py-3"></TableHead>
                                                <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handlePosSort('sale_number')}>{t('Sale #')} {getPosSortIcon('sale_number')}</TableHead>
                                                <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handlePosSort('pos_date')}>{t('Date')} {getPosSortIcon('pos_date')}</TableHead>
                                                <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Customer')}</TableHead>
                                                <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Warehouse')}</TableHead>
                                                <TableHead className="text-end cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handlePosSort('items_count')}>{t('Items')} {getPosSortIcon('items_count')}</TableHead>
                                                <TableHead className="text-end cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handlePosSort('total_paid')}>{t('Total')} {getPosSortIcon('total_paid')}</TableHead>
                                                <TableHead className="text-start cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handlePosSort('status')}>{t('Status')} {getPosSortIcon('status')}</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {getSortedPosList().map((txn: any, idx: number) => (
                                                <React.Fragment key={idx}>
                                                    <TableRow className="hover:bg-muted/50 cursor-pointer"
                                                        onClick={() => handlePosExpand(txn.id)}>
                                                        <TableCell className="w-8 px-2 sm:px-3 text-center whitespace-nowrap py-2 sm:py-2.5 text-xs sm:text-sm text-muted-foreground">{expandedPos === txn.id ? <ChevronUp className="h-4 w-4" /> : <ChevronDown className="h-4 w-4" />}</TableCell>
                                                        <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm font-medium">
                                                            {pageProps?.auth?.user?.permissions?.includes("view-pos-orders") && txn.id ? (
                                                                <Link href={route("pos.show", txn.id)} className="text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium">
                                                                    {txn.sale_number}
                                                                </Link>
                                                            ) : (
                                                                <span className="text-foreground">{txn.sale_number || "-"}</span>
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-muted-foreground text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">{displayDate(txn.pos_date)}</TableCell>
                                                        <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm font-medium text-foreground">{txn.customer_name || '-'}</TableCell>
                                                        <TableCell className="text-muted-foreground text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">{txn.warehouse_name || '-'}</TableCell>
                                                        <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{txn.items_count}</TableCell>
                                                        <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm font-medium text-foreground">{formatCurrency(txn.total_paid || 0, pageProps)}</TableCell>
                                                        <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                            <span className={`text-xs px-2 py-0.5 rounded-full border capitalize font-medium ${txn.status === 'completed' ? 'text-green-600 dark:text-green-400 bg-green-100 dark:bg-green-950/40 border-green-200 dark:border-green-800/40' :
                                                                txn.status === 'pending' ? 'text-yellow-600 dark:text-yellow-400 bg-yellow-100 dark:bg-yellow-950/40 border-yellow-200 dark:border-yellow-800/40' :
                                                                    'text-red-600 dark:text-red-400 bg-red-100 dark:bg-red-950/40 border-red-200 dark:border-red-800/40'
                                                                }`}>{txn.status}</span>
                                                        </TableCell>
                                                    </TableRow>
                                                    {expandedPos === txn.id && (
                                                        <TableRow>
                                                            <TableCell colSpan={8} className="p-3 sm:p-4 bg-muted/30 dark:bg-muted/10 border-t border-border">
                                                                {loadingPosDetail === txn.id ? (
                                                                    <div className="text-center py-4 text-sm text-muted-foreground">{t('Loading...')}</div>
                                                                ) : posDetails[txn.id]?.items ? (
                                                                    <div className="space-y-1">
                                                                        <div>
                                                                            <h4 className="text-xs sm:text-sm font-semibold mb-2 text-foreground">{t('Line Items')}</h4>
                                                                            <div className="overflow-x-auto w-full rounded-md border border-border">
                                                                            <Table>
                                                                                <TableHeader className="bg-muted/50 dark:bg-muted/30">
                                                                                    <TableRow>
                                                                                        <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 text-xs font-semibold">{t('Product')}</TableHead>
                                                                                        <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 text-xs font-semibold">{t('SKU')}</TableHead>
                                                                                        <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 text-xs font-semibold">{t('Qty')}</TableHead>
                                                                                        <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 text-xs font-semibold">{t('Unit Price')}</TableHead>
                                                                                        <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 text-xs font-semibold">{t('Subtotal')}</TableHead>
                                                                                        <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 text-xs font-semibold">{t('Tax')}</TableHead>
                                                                                        <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 text-xs font-semibold">{t('Total')}</TableHead>
                                                                                    </TableRow>
                                                                                </TableHeader>
                                                                                <TableBody>
                                                                                    {posDetails[txn.id].items.map((item: any, i: number) => (
                                                                                        <TableRow key={i} className="hover:bg-muted/40">
                                                                                            <TableCell className="text-xs text-start whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 font-medium text-foreground">{item.product_name}</TableCell>
                                                                                            <TableCell className="text-xs text-start whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 text-muted-foreground">{item.sku || '-'}</TableCell>
                                                                                            <TableCell className="text-end text-xs whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 text-foreground">{item.quantity}</TableCell>
                                                                                            <TableCell className="text-end text-xs whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 text-foreground">{formatCurrency(item.unit_price, pageProps)}</TableCell>
                                                                                            <TableCell className="text-end text-xs whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 text-foreground">{formatCurrency(item.subtotal, pageProps)}</TableCell>
                                                                                            <TableCell className="text-end text-xs whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 text-foreground">{formatCurrency(item.tax_amount, pageProps)}</TableCell>
                                                                                            <TableCell className="text-end text-xs whitespace-nowrap px-2.5 sm:px-3 py-1.5 sm:py-2 font-medium text-foreground">{formatCurrency(item.total_amount, pageProps)}</TableCell>
                                                                                        </TableRow>
                                                                                    ))}
                                                                                </TableBody>
                                                                            </Table>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                ) : (
                                                                    <div className="text-center py-4 text-sm text-muted-foreground">{t('No items found')}</div>
                                                                )}
                                                            </TableCell>
                                                        </TableRow>
                                                    )}
                                                </React.Fragment>
                                            ))}
                                        </TableBody>
                                    </Table>
                                    <div className="flex flex-col sm:flex-row items-center justify-between gap-3 px-4 py-3 border-t border-border">
                                        <span className="text-xs sm:text-sm text-muted-foreground text-center sm:text-start">
                                            {t('Showing')} {posFrom} {t('to')} {posTo} {t('of')} {pos_analytics.transactions.total} {t('results')}
                                        </span>
                                        {posTotalPages > 1 && (
                                            <div className="flex items-center gap-1 sm:gap-2">
                                                <Button variant="outline" size="sm" onClick={() => setPosPage(posPage - 1)} disabled={posPage === 1} className="h-8 text-xs sm:text-sm px-2 sm:px-3">
                                                    <ChevronLeft className="h-4 w-4 rtl:rotate-180" />
                                                    <span className="hidden sm:inline ms-1">{t('Previous')}</span>
                                                </Button>
                                                <div className="flex items-center gap-1">
                                                    {getPosPageNumbers().map((p, i) =>
                                                        typeof p === 'number' ? (
                                                            <Button key={i} variant={posPage === p ? 'default' : 'outline'} size="sm" onClick={() => setPosPage(p)} className="h-8 w-8 p-0 text-xs">
                                                                {p}
                                                            </Button>
                                                        ) : (
                                                            <span key={i} className="px-1 text-xs text-muted-foreground">...</span>
                                                        )
                                                    )}
                                                </div>
                                                <Button variant="outline" size="sm" onClick={() => setPosPage(posPage + 1)} disabled={posPage === posTotalPages} className="h-8 text-xs sm:text-sm px-2 sm:px-3">
                                                    <span className="hidden sm:inline me-1">{t('Next')}</span>
                                                    <ChevronRight className="h-4 w-4 rtl:rotate-180" />
                                                </Button>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            ) : (
                                <div className="text-center py-8 text-muted-foreground text-sm">{t('No transactions')}</div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="border border-border bg-card shadow-none">
                        <CardHeader className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 p-3 sm:p-4 border-b border-border">
                            <CardTitle className="text-sm sm:text-base font-semibold">{t('Top Selling Products')}</CardTitle>
                            {pos_analytics.top_selling_products && pos_analytics.top_selling_products.length > 0 && (
                                <div className="flex items-center gap-1.5 sm:gap-2 w-full sm:w-auto justify-end flex-nowrap overflow-x-auto no-scrollbar py-0.5">
                                <ExportButton
                                    data={pos_analytics.top_selling_products}
                                    columns={[
                                        { key: 'product_name', header: t('Product') },
                                        { key: 'sku', header: t('SKU') },
                                        { key: 'category_name', header: t('Category') },
                                        { key: 'units_sold', header: t('Units Sold') },
                                        { key: 'revenue', header: t('Revenue'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'cost', header: t('Cost'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'profit', header: t('Profit'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'margin_percentage', header: t('Margin %'), render: (v: number) => `${v}%` },
                                    ]}
                                    filename="top-selling-products"
                                    title={t('Top Selling Products')}
                                    className="h-8 sm:h-9 px-2 sm:px-3 gap-1 sm:gap-1.5 text-xs sm:text-sm shrink-0"
                                />
                                </div>
                            )}
                        </CardHeader>
                        <CardContent className="p-0">
                            {pos_analytics.top_selling_products && pos_analytics.top_selling_products.length > 0 ? (
                                <div className="overflow-x-auto w-full">
                                    <Table>
                                        <TableHeader className="bg-muted/40 dark:bg-muted/20">
                                            <TableRow>
                                                <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Product')}</TableHead>
                                                <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('SKU')}</TableHead>
                                                <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Category')}</TableHead>
                                                <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Units Sold')}</TableHead>
                                                <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Revenue')}</TableHead>
                                                <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Cost')}</TableHead>
                                                <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Profit')}</TableHead>
                                                <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Margin')}</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {pos_analytics.top_selling_products.map((prod: any, idx: number) => (
                                                <TableRow key={idx} className="hover:bg-muted/50">
                                                    <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm font-medium text-foreground">{prod.product_name}</TableCell>
                                                    <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs text-muted-foreground">{prod.sku || '-'}</TableCell>
                                                    <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs text-foreground">
                                                        {prod.category_name ? (
                                                            <span className="text-xs px-2 py-0.5 rounded-full border bg-muted dark:bg-muted/40 font-medium">
                                                                {prod.category_name}
                                                            </span>
                                                        ) : '-'}
                                                    </TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{prod.units_sold}</TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{formatCurrency(prod.revenue, pageProps)}</TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{formatCurrency(prod.cost, pageProps)}</TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-green-600 dark:text-green-400 font-medium">{formatCurrency(prod.profit, pageProps)}</TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                        <span className={prod.margin_percentage >= 0 ? "text-green-600 dark:text-green-400 font-medium" : "text-red-600 dark:text-red-400 font-medium"}>
                                                            {prod.margin_percentage}%
                                                        </span>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            ) : (
                                <div className="text-center py-8 text-muted-foreground text-sm">{t('No product data')}</div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>

                {/* ==================== TAB 3: PROJECT MANAGEMENT ==================== */}
                <TabsContent value="projects" className="mt-0 space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-2 xl:grid-cols-4 gap-2 sm:gap-3">
                        <Kpi label={t('Active Projects')} value={project_management.kpi.active_projects} icon={Briefcase} tone="blue" />
                        <Kpi label={t('Project Completed (Month)')} value={project_management.kpi.completed_this_month} icon={TrendingUp} tone="green" />
                        <Kpi label={t('Project Delayed')} value={project_management.kpi.delayed_projects} icon={AlertCircle} tone="red" />
                        <Kpi label={t('Budget Utilization')} value={`${project_management.kpi.budget_utilization}%`} icon={DollarSign} tone="orange" />
                    </div>

                    <div className="grid grid-cols-1 lg:grid-cols-1 xl:grid-cols-2 gap-4">
                        <Card className="border border-border bg-card shadow-none">
                            <CardHeader className="p-4 pb-2 border-b border-border/60">
                                <CardTitle className="text-sm sm:text-base font-semibold">{t('Project Status Distribution')}</CardTitle>
                            </CardHeader>
                            <CardContent className="p-4 h-72 sm:h-80">
                                {project_management.status_distribution && project_management.status_distribution.length > 0 ? (
                                    <div className="w-full h-full">
                                    <PieChart
                                        data={project_management.status_distribution.map(s => ({
                                            ...s, name: s.status, color: projectStatusColors[s.status] || '#6b7280'
                                        }))}
                                        dataKey="project_count" nameKey="name" donut showLegend showTooltip height={250}
                                    />
                                    </div>
                                ) : (
                                    <div className="flex items-center justify-center h-full">
                                        <PieChart
                                            data={[
                                                { name: t("No Data"), value: 100, color: "#e5e7eb" }
                                            ]}
                                            dataKey="value"
                                            nameKey="name"
                                            donut
                                            showLegend={false}
                                            showTooltip={false}
                                            height={250}
                                        />
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                        <Card className="border border-border bg-card shadow-none">
                            <CardHeader className="p-4 pb-2 border-b border-border/60">
                                <CardTitle className="text-sm sm:text-base font-semibold">{t('Budget vs Milestone Cost')}</CardTitle>
                            </CardHeader>
                            <CardContent className="p-4 h-72 sm:h-80">
                                {project_management.budget_vs_milestone && project_management.budget_vs_milestone.length > 0 ? (
                                    <div className="w-full h-full">
                                    <BarChart
                                        data={project_management.budget_vs_milestone.slice(0, 10).map((p: any) => ({
                                            project_name: p.project_name,
                                            'Budget': parseFloat(p.budget) || 0,
                                            'Milestone Cost': parseFloat(p.milestone_cost) || 0
                                        }))}
                                        dataKey="Budget"
                                        xAxisKey="project_name"
                                        color="#3b82f6"
                                        height={250}
                                        bars={[
                                            { dataKey: 'Budget', color: '#3b82f6', name: t('Budget') },
                                            { dataKey: 'Milestone Cost', color: '#f59e0b', name: t('Milestone Cost') },
                                        ]}
                                        showLegend
                                    />
                                    </div>
                                ) : (
                                    <div className="flex items-center justify-center h-full text-muted-foreground text-sm">{t('No budget data')}</div>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="border border-border bg-card shadow-none">
                        <CardHeader className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 p-3 sm:p-4 border-b border-border">
                            <CardTitle className="text-sm sm:text-base font-semibold">{t('All Project List')}</CardTitle>
                            <div className="flex items-center gap-1.5 sm:gap-2 w-full sm:w-auto justify-between sm:justify-end flex-nowrap overflow-x-auto no-scrollbar py-0.5">
                                <Select value={projectPagePerPage} onValueChange={handleProjectPerPageChange}>
                                    <SelectTrigger className="h-8 sm:h-9 text-xs sm:text-sm px-2 sm:px-3 w-auto min-w-[95px] sm:w-32 shrink-0 [&>svg]:ms-1">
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
                                    data={getSortedProjectList()}
                                    columns={[
                                        { key: 'project_name', header: t('Project') },
                                        { key: 'status', header: t('Status') },
                                        { key: 'start_date', header: t('Start Date'), render: (v: string) => displayDate(v) },
                                        { key: 'end_date', header: t('End Date'), render: (v: string) => displayDate(v) },
                                        { key: 'budget', header: t('Budget'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'milestone_cost', header: t('Milestone Cost'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'health_status', header: t('Health Status') },
                                    ]}
                                    filename="project-list"
                                    title={t('Complete Project List')}
                                    className="h-8 sm:h-9 px-2 sm:px-3 gap-1 sm:gap-1.5 text-xs sm:text-sm shrink-0"
                                />
                            </div>
                        </CardHeader>
                        <CardContent className="p-0">
                            {project_management.project_list.data && project_management.project_list.data.length > 0 ? (
                                <div className="overflow-x-auto w-full">
                                    <Table>
                                        <TableHeader className="bg-muted/40 dark:bg-muted/20">
                                            <TableRow>
                                                <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProjectSort('project_name')}>{t('Project')} {getProjectSortIcon('project_name')}</TableHead>
                                                <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProjectSort('status')}>{t('Status')} {getProjectSortIcon('status')}</TableHead>
                                                <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProjectSort('start_date')}>{t('Start Date')} {getProjectSortIcon('start_date')}</TableHead>
                                                <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProjectSort('end_date')}>{t('End Date')} {getProjectSortIcon('end_date')}</TableHead>
                                                <TableHead className="text-center whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Progress')}</TableHead>
                                                <TableHead className="text-end cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProjectSort('budget')}>{t('Budget')} {getProjectSortIcon('budget')}</TableHead>
                                                <TableHead className="text-end cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProjectSort('milestone_cost')}>{t('Milestone Cost')} {getProjectSortIcon('milestone_cost')}</TableHead>
                                                <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Variance')}</TableHead>
                                                <TableHead className="text-start cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleProjectSort('health_status')}>{t('Health')} {getProjectSortIcon('health_status')}</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {getSortedProjectList().map((proj: any) => {
                                                const totalTasks = proj.total_tasks || 0;
                                                const completedTasks = proj.completed_tasks || 0;
                                                const progressPct = totalTasks > 0 ? Math.round((completedTasks / totalTasks) * 100) : 0;
                                                const variance = (proj.budget || 0) - (proj.milestone_cost || 0);
                                                return (
                                                    <TableRow key={proj.id} className="hover:bg-muted/50">
                                                        <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm font-medium text-foreground">{proj.project_name}</TableCell>
                                                        <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                            <span className={`text-xs px-2 py-0.5 rounded-full border capitalize font-medium ${proj.status === 'Finished' ? 'text-green-600 dark:text-green-400 bg-green-100 dark:bg-green-950/40 border-green-200 dark:border-green-800/40' :
                                                                proj.status === 'Ongoing' ? 'text-blue-600 dark:text-blue-400 bg-blue-100 dark:bg-blue-950/40 border-blue-200 dark:border-blue-800/40' :
                                                                    'text-yellow-600 dark:text-yellow-400 bg-yellow-100 dark:bg-yellow-950/40 border-yellow-200 dark:border-yellow-800/40'
                                                                }`}>{proj.status}</span>
                                                        </TableCell>
                                                        <TableCell className="text-muted-foreground text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">{displayDate(proj.start_date)}</TableCell>
                                                        <TableCell className="text-muted-foreground text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">{displayDate(proj.end_date)}</TableCell>
                                                        <TableCell className="text-center whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                            <div className="flex flex-col items-center gap-1 min-w-[70px]">
                                                                <span className="text-xs font-semibold" style={{
                                                                    color: progressPct >= 75 ? '#10b981' : progressPct >= 50 ? '#f59e0b' : '#ef4444'
                                                                }}>{progressPct}%</span>
                                                                <div className="w-16 h-2 bg-muted dark:bg-muted/40 rounded-full overflow-hidden">
                                                                    <div className="h-full rounded-full transition-all duration-300" style={{
                                                                        width: `${progressPct}%`,
                                                                        backgroundColor: progressPct >= 75 ? '#10b981' : progressPct >= 50 ? '#f59e0b' : '#ef4444'
                                                                    }}></div>
                                                                </div>
                                                            </div>
                                                        </TableCell>
                                                        <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{formatCurrency(proj.budget || 0, pageProps)}</TableCell>
                                                        <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{formatCurrency(proj.milestone_cost || 0, pageProps)}</TableCell>
                                                        <TableCell className={`text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm font-medium ${variance >= 0 ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400'}`}>
                                                            {formatCurrency(variance, pageProps)}
                                                        </TableCell>
                                                        <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                            <span className="text-xs px-2 py-0.5 rounded-full border font-medium"
                                                                style={{ backgroundColor: getHealthStatusColor(proj.health_status) + '20', color: getHealthStatusColor(proj.health_status), borderColor: getHealthStatusColor(proj.health_status) + '40' }}>
                                                                {proj.health_status}
                                                            </span>
                                                        </TableCell>
                                                    </TableRow>
                                                );
                                            })}
                                        </TableBody>
                                    </Table>
                                    <div className="flex flex-col sm:flex-row items-center justify-between gap-3 px-4 py-3 border-t border-border">
                                        <span className="text-xs sm:text-sm text-muted-foreground text-center sm:text-start">
                                            {t('Showing')} {projectFrom} {t('to')} {projectTo} {t('of')} {project_management.project_list.total} {t('results')}
                                        </span>
                                        {projectTotalPages > 1 && (
                                            <div className="flex items-center gap-1 sm:gap-2">
                                                <Button variant="outline" size="sm" onClick={() => setProjectPage(projectPage - 1)} disabled={projectPage === 1} className="h-8 text-xs sm:text-sm px-2 sm:px-3">
                                                    <ChevronLeft className="h-4 w-4 rtl:rotate-180" />
                                                    <span className="hidden sm:inline ms-1">{t('Previous')}</span>
                                                </Button>
                                                <div className="flex items-center gap-1">
                                                    {getProjectPageNumbers().map((p, i) =>
                                                        typeof p === 'number' ? (
                                                            <Button key={i} variant={projectPage === p ? 'default' : 'outline'} size="sm" onClick={() => setProjectPage(p)} className="h-8 w-8 p-0 text-xs">
                                                                {p}
                                                            </Button>
                                                        ) : (
                                                            <span key={i} className="px-1 text-xs text-muted-foreground">...</span>
                                                        )
                                                    )}
                                                </div>
                                                <Button variant="outline" size="sm" onClick={() => setProjectPage(projectPage + 1)} disabled={projectPage === projectTotalPages} className="h-8 text-xs sm:text-sm px-2 sm:px-3">
                                                    <span className="hidden sm:inline me-1">{t('Next')}</span>
                                                    <ChevronRight className="h-4 w-4 rtl:rotate-180" />
                                                </Button>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            ) : (
                                <div className="text-center py-8 text-muted-foreground text-sm">{t('No project data')}</div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>

                {/* ==================== TAB 4: PURCHASE & VENDOR ANALYTICS ==================== */}
                <TabsContent value="purchase" className="mt-0 space-y-4">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-2 xl:grid-cols-5 gap-2 sm:gap-3">
                        <Kpi label={t('Purchases (Month)')} value={formatCurrency(purchase_vendor_analytics.kpi.purchases_this_month || 0, pageProps)} icon={ShoppingCart} tone="blue" />
                        <Kpi label={t('Pending Bills')} value={purchase_vendor_analytics.kpi.pending_bills} icon={Clock} tone="yellow" />
                        <Kpi label={t('Pending Amount')} value={formatCurrency(purchase_vendor_analytics.kpi.pending_bill_amount || 0, pageProps)} icon={DollarSign} tone="orange" />
                        <Kpi label={t('Overdue Bills')} value={purchase_vendor_analytics.kpi.overdue_bills} icon={AlertCircle} tone="red" />
                        <Kpi label={t('Total Vendors')} value={purchase_vendor_analytics.kpi.unique_vendors} icon={Users} tone="green" />
                    </div>

                    <div className="grid grid-cols-1 lg:grid-cols-1 xl:grid-cols-2 gap-4">
                        <Card className="border border-border bg-card shadow-none">
                            <CardHeader className="p-4 pb-2 border-b border-border/60">
                                <CardTitle className="text-sm sm:text-base font-semibold">{t('Monthly Purchase Trend')}</CardTitle>
                            </CardHeader>
                            <CardContent className="p-4 h-72 sm:h-80">
                                {purchase_vendor_analytics.monthly_trend && purchase_vendor_analytics.monthly_trend.length > 0 ? (
                                    <div className="w-full h-full">
                                    <BarChart
                                        data={purchase_vendor_analytics.monthly_trend.map((m: any) => ({
                                            month: m.month,
                                            'Paid Amount': parseFloat(m.paid_amount) || 0,
                                            'Outstanding Amount': parseFloat(m.outstanding_amount) || 0
                                        }))}
                                        dataKey="Paid Amount"
                                        xAxisKey="month"
                                        color="#ef4444"
                                        height={250}
                                        bars={[
                                            { dataKey: 'Paid Amount', color: '#10b981', name: t('Paid') },
                                            { dataKey: 'Outstanding Amount', color: '#f59e0b', name: t('Outstanding') },
                                        ]}
                                        showLegend
                                    />
                                    </div>
                                ) : (
                                    <div className="flex items-center justify-center h-full text-muted-foreground text-sm">{t('No purchase data')}</div>
                                )}
                            </CardContent>
                        </Card>
                        <Card className="border border-border bg-card shadow-none">
                            <CardHeader className="p-4 pb-2 border-b border-border/60">
                                <CardTitle className="text-sm sm:text-base font-semibold">{t('Purchase Status')}</CardTitle>
                            </CardHeader>
                            <CardContent className="p-4 h-72 sm:h-80">
                                {purchase_vendor_analytics.status_distribution && purchase_vendor_analytics.status_distribution.length > 0 ? (
                                    <div className="w-full h-full">
                                    <PieChart
                                        data={purchase_vendor_analytics.status_distribution.map(s => ({
                                            ...s, name: s.status, color: getPurchaseStatusColor(s.status)
                                        }))}
                                        dataKey="invoice_count" nameKey="name" donut showLegend showTooltip height={250}
                                    />
                                    </div>
                                ) : (
                                    <div className="flex items-center justify-center h-full">
                                        <PieChart
                                            data={[
                                                { name: t("No Data"), value: 100, color: "#e5e7eb" }
                                            ]}
                                            dataKey="value"
                                            nameKey="name"
                                            donut
                                            showLegend={false}
                                            showTooltip={false}
                                            height={250}
                                        />
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    <Card className="border border-border bg-card shadow-none">
                        <CardHeader className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 p-3 sm:p-4 border-b border-border">
                            <CardTitle className="text-sm sm:text-base font-semibold">{t('Purchase Invoices')}</CardTitle>
                            <div className="flex items-center gap-1.5 sm:gap-2 w-full sm:w-auto justify-between sm:justify-end flex-nowrap overflow-x-auto no-scrollbar py-0.5">
                                <Select value={purchasePagePerPage} onValueChange={handlePurchasePerPageChange}>
                                    <SelectTrigger className="h-8 sm:h-9 text-xs sm:text-sm px-2 sm:px-3 w-auto min-w-[95px] sm:w-32 shrink-0 [&>svg]:ms-1">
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
                                    data={getSortedPurchaseInvoices()}
                                    columns={[
                                        { key: 'invoice_number', header: t('Invoice #') },
                                        { key: 'invoice_date', header: t('Date'), render: (v: string) => displayDate(v) },
                                        { key: 'due_date', header: t('Due Date'), render: (v: string) => displayDate(v) },
                                        { key: 'vendor_name', header: t('Vendor') },
                                        { key: 'vendor_code', header: t('Vendor Code') },
                                        { key: 'warehouse_name', header: t('Warehouse') },
                                        { key: 'subtotal', header: t('Subtotal'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'tax_amount', header: t('Tax'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'discount_amount', header: t('Discount'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'total_amount', header: t('Total'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'paid_amount', header: t('Paid'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'balance_amount', header: t('Balance'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'status', header: t('Status') },
                                    ]}
                                    filename="purchase-invoices"
                                    title={t('Purchase Invoices')}
                                    className="h-8 sm:h-9 px-2 sm:px-3 gap-1 sm:gap-1.5 text-xs sm:text-sm shrink-0"
                                />
                            </div>
                        </CardHeader>
                        <CardContent className="p-0">
                            {purchase_vendor_analytics.purchase_invoices.data && purchase_vendor_analytics.purchase_invoices.data.length > 0 ? (
                                <>
                                    <div className="overflow-x-auto w-full">
                                        <Table>
                                            <TableHeader className="bg-muted/40 dark:bg-muted/20">
                                                <TableRow>
                                                    <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handlePurchaseSort('invoice_number')}>{t('Invoice #')} {getPurchaseSortIcon('invoice_number')}</TableHead>
                                                    <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Vendor')}</TableHead>
                                                    <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handlePurchaseSort('invoice_date')}>{t('Date')} {getPurchaseSortIcon('invoice_date')}</TableHead>
                                                    <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handlePurchaseSort('due_date')}>{t('Due')} {getPurchaseSortIcon('due_date')}</TableHead>
                                                    <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Warehouse')}</TableHead>
                                                    <TableHead className="text-end cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handlePurchaseSort('subtotal')}>{t('Subtotal')} {getPurchaseSortIcon('subtotal')}</TableHead>
                                                    <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Tax')}</TableHead>
                                                    <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Discount')}</TableHead>
                                                    <TableHead className="text-end cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handlePurchaseSort('total_amount')}>{t('Total')} {getPurchaseSortIcon('total_amount')}</TableHead>
                                                    <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Paid')}</TableHead>
                                                    <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Balance')}</TableHead>
                                                    <TableHead className="text-start cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handlePurchaseSort('status')}>{t('Status')} {getPurchaseSortIcon('status')}</TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {getSortedPurchaseInvoices().map((inv: any) => (
                                                    <TableRow key={inv.id} className="hover:bg-muted/50">
                                                        <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm font-medium">
                                                            {pageProps?.auth?.user?.permissions?.includes("view-purchase-invoices") && inv.id ? (
                                                                <Link href={route("purchase-invoices.show", inv.id)} className="text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium">
                                                                    {inv.invoice_number}
                                                                </Link>
                                                            ) : (
                                                                <span className="text-foreground">{inv.invoice_number || "-"}</span>
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                            <div className="flex flex-col">
                                                                <span className="font-medium text-foreground">{inv.vendor_name}</span>
                                                                <span className="text-xs text-muted-foreground">
                                                                    {inv.vendor_code}
                                                                </span>
                                                            </div>
                                                        </TableCell>
                                                        <TableCell className="text-muted-foreground text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">{displayDate(inv.invoice_date)}</TableCell>
                                                        <TableCell className="text-muted-foreground text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">{displayDate(inv.due_date)}</TableCell>
                                                        <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{inv.warehouse_name || '-'}</TableCell>
                                                        <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{formatCurrency(inv.subtotal || 0, pageProps)}</TableCell>
                                                        <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{formatCurrency(inv.tax_amount || 0, pageProps)}</TableCell>
                                                        <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{formatCurrency(inv.discount_amount || 0, pageProps)}</TableCell>
                                                        <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm font-medium text-foreground">{formatCurrency(inv.total_amount || 0, pageProps)}</TableCell>
                                                        <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-green-600 dark:text-green-400 font-medium">{formatCurrency(inv.paid_amount || 0, pageProps)}</TableCell>
                                                        <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{formatCurrency(inv.balance_amount || 0, pageProps)}</TableCell>
                                                        <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                            <span className="text-xs px-2 py-0.5 rounded-full border capitalize font-medium"
                                                                style={{ backgroundColor: getPurchaseStatusColor(inv.status) + '20', color: getPurchaseStatusColor(inv.status), borderColor: getPurchaseStatusColor(inv.status) + '40' }}>
                                                                {inv.status}
                                                            </span>
                                                        </TableCell>
                                                    </TableRow>
                                                ))}
                                            </TableBody>
                                        </Table>
                                    </div>
                                    <div className="flex flex-col sm:flex-row items-center justify-between gap-3 px-4 py-3 border-t border-border">
                                        <span className="text-xs sm:text-sm text-muted-foreground text-center sm:text-start">
                                            {t('Showing')} {purchaseFrom} {t('to')} {purchaseTo} {t('of')} {purchase_vendor_analytics.purchase_invoices.total} {t('results')}
                                        </span>
                                        {purchaseTotalPages > 1 && (
                                            <div className="flex items-center gap-1 sm:gap-2">
                                                <Button variant="outline" size="sm" onClick={() => setPurchasePage(purchasePage - 1)} disabled={purchasePage === 1} className="h-8 text-xs sm:text-sm px-2 sm:px-3">
                                                    <ChevronLeft className="h-4 w-4 rtl:rotate-180" />
                                                    <span className="hidden sm:inline ms-1">{t('Previous')}</span>
                                                </Button>
                                                <div className="flex items-center gap-1">
                                                    {getPurchasePageNumbers().map((p, i) =>
                                                        typeof p === 'number' ? (
                                                            <Button key={i} variant={purchasePage === p ? 'default' : 'outline'} size="sm" onClick={() => setPurchasePage(p)} className="h-8 w-8 p-0 text-xs">
                                                                {p}
                                                            </Button>
                                                        ) : (
                                                            <span key={i} className="px-1 text-xs text-muted-foreground">...</span>
                                                        )
                                                    )}
                                                </div>
                                                <Button variant="outline" size="sm" onClick={() => setPurchasePage(purchasePage + 1)} disabled={purchasePage === purchaseTotalPages} className="h-8 text-xs sm:text-sm px-2 sm:px-3">
                                                    <span className="hidden sm:inline me-1">{t('Next')}</span>
                                                    <ChevronRight className="h-4 w-4 rtl:rotate-180" />
                                                </Button>
                                            </div>
                                        )}
                                    </div>
                                </>
                            ) : (
                                <div className="text-center py-8 text-muted-foreground text-sm">{t('No invoice data')}</div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="border border-border bg-card shadow-none">
                        <CardHeader className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 p-3 sm:p-4 border-b border-border">
                            <CardTitle className="text-sm sm:text-base font-semibold">{t('Vendor Purchase Summary')}</CardTitle>
                            <div className="flex items-center gap-1.5 sm:gap-2 w-full sm:w-auto justify-end flex-nowrap overflow-x-auto no-scrollbar py-0.5">
                            <ExportButton
                                data={getSortedVendorSummary()}
                                columns={[
                                    { key: 'vendor_name', header: t('Vendor') },
                                    { key: 'vendor_code', header: t('Vendor Code') },
                                    { key: 'contact_person_name', header: t('Contact Person') },
                                    { key: 'contact_person_mobile', header: t('Mobile') },
                                    { key: 'vendor_email', header: t('Email') },
                                    { key: 'total_invoices', header: t('Total Invoices') },
                                    { key: 'total_purchased', header: t('Purchased'), render: (v: number) => formatCurrency(v, pageProps) },
                                    { key: 'total_paid', header: t('Paid'), render: (v: number) => formatCurrency(v, pageProps) },
                                    { key: 'total_outstanding', header: t('Outstanding'), render: (v: number) => formatCurrency(v, pageProps) },
                                    { key: 'pending_count', header: t('Pending Bills') },
                                    { key: 'last_purchase_date', header: t('Last Purchase'), render: (v: string) => displayDate(v) },
                                    { key: 'avg_invoice_value', header: t('Avg Invoice'), render: (v: number) => formatCurrency(v, pageProps) },
                                ]}
                                filename="vendor-purchase-summary"
                                title={t('Vendor Purchase Summary')}
                                className="h-8 sm:h-9 px-2 sm:px-3 gap-1 sm:gap-1.5 text-xs sm:text-sm shrink-0"
                            />
                            </div>
                        </CardHeader>
                        <CardContent className="p-0">
                            {purchase_vendor_analytics.vendor_summary && purchase_vendor_analytics.vendor_summary.length > 0 ? (
                                <div className="overflow-x-auto w-full">
                                    <Table>
                                        <TableHeader className="bg-muted/40 dark:bg-muted/20">
                                            <TableRow>
                                                <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Vendor')}</TableHead>
                                                <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Vendor Code')}</TableHead>
                                                <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Invoices')}</TableHead>
                                                <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Purchased')}</TableHead>
                                                <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Paid')}</TableHead>
                                                <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Outstanding')}</TableHead>
                                                <TableHead className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Pending')}</TableHead>
                                                <TableHead className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold">{t('Last Purchase')}</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {purchase_vendor_analytics.vendor_summary.map((ven: any, idx: number) => (
                                                <TableRow key={`vendor-${ven.vendor_code || idx}`} className="hover:bg-muted/50">
                                                    <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm font-medium text-foreground">{ven.vendor_name}</TableCell>
                                                    <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs text-muted-foreground">{ven.vendor_code || '-'}</TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{ven.total_invoices}</TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-foreground">{formatCurrency(ven.total_purchased || 0, pageProps)}</TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-green-600 dark:text-green-400 font-medium">{formatCurrency(ven.total_paid || 0, pageProps)}</TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-yellow-600 dark:text-yellow-400 font-medium">{formatCurrency(ven.total_outstanding || 0, pageProps)}</TableCell>
                                                    <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                        <span className="text-xs px-2 py-0.5 rounded-full border bg-muted dark:bg-muted/40 font-medium text-foreground">{ven.pending_count || 0}</span>
                                                    </TableCell>
                                                    <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs text-muted-foreground">{displayDate(ven.last_purchase_date)}</TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            ) : (
                                <div className="text-center py-8 text-muted-foreground text-sm">{t('No vendor data')}</div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="border border-border bg-card shadow-none">
                        <CardHeader className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 p-3 sm:p-4 border-b border-border">
                            <CardTitle className="text-sm sm:text-base font-semibold">{t('Operational Expenses')}</CardTitle>
                            <div className="flex items-center gap-1.5 sm:gap-2 w-full sm:w-auto justify-between sm:justify-end flex-nowrap overflow-x-auto no-scrollbar py-0.5">
                                <Select value={expensePagePerPage} onValueChange={handleExpensePerPageChange}>
                                    <SelectTrigger className="h-8 sm:h-9 text-xs sm:text-sm px-2 sm:px-3 w-auto min-w-[95px] sm:w-32 shrink-0 [&>svg]:ms-1">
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
                                    data={getSortedExpenses()}
                                    columns={[
                                        { key: 'expense_date', header: t('Date'), render: (v: string) => displayDate(v) },
                                        { key: 'description', header: t('Description') },
                                        { key: 'category_name', header: t('Category') },
                                        { key: 'amount', header: t('Amount'), render: (v: number) => formatCurrency(v, pageProps) },
                                        { key: 'status', header: t('Status') },
                                    ]}
                                    filename="operational-expenses"
                                    title={t('Operational Expenses')}
                                    className="h-8 sm:h-9 px-2 sm:px-3 gap-1 sm:gap-1.5 text-xs sm:text-sm shrink-0"
                                />
                            </div>
                        </CardHeader>
                        <CardContent className="p-0">
                            {purchase_vendor_analytics.operational_expenses.data && purchase_vendor_analytics.operational_expenses.data.length > 0 ? (
                                <>
                                    <div className="overflow-x-auto w-full">
                                        <Table>
                                            <TableHeader className="bg-muted/40 dark:bg-muted/20">
                                                <TableRow>
                                                    <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleExpenseSort('expense_date')}>{t('Date')} {getExpenseSortIcon('expense_date')}</TableHead>
                                                    <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleExpenseSort('description')}>{t('Description')} {getExpenseSortIcon('description')}</TableHead>
                                                    <TableHead className="cursor-pointer select-none hover:bg-muted/50 text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleExpenseSort('category_name')}>{t('Category')} {getExpenseSortIcon('category_name')}</TableHead>
                                                    <TableHead className="text-end cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleExpenseSort('amount')}>{t('Amount')} {getExpenseSortIcon('amount')}</TableHead>
                                                    <TableHead className="text-start cursor-pointer select-none hover:bg-muted/50 whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-3 text-xs sm:text-sm font-semibold" onClick={() => handleExpenseSort('status')}>{t('Status')} {getExpenseSortIcon('status')}</TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {getSortedExpenses().map((exp: any, idx: number) => (
                                                    <TableRow key={idx} className="hover:bg-muted/50">
                                                        <TableCell className="text-muted-foreground text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">{displayDate(exp.expense_date)}</TableCell>
                                                        <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm font-medium text-foreground">{exp.description || '-'}</TableCell>
                                                        <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                            <span className="text-xs px-2 py-0.5 rounded-full border bg-muted dark:bg-muted/40 font-medium text-foreground">{exp.category_name || '-'}</span>
                                                        </TableCell>
                                                        <TableCell className="text-end whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm font-medium text-foreground">{formatCurrency(exp.amount || 0, pageProps)}</TableCell>
                                                        <TableCell className="text-start whitespace-nowrap px-2.5 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm">
                                                            <span className={`text-xs px-2 py-0.5 rounded-full border capitalize font-medium ${exp.status === 'approved' ? 'text-green-600 dark:text-green-400 bg-green-100 dark:bg-green-950/40 border-green-200 dark:border-green-800/40' :
                                                                exp.status === 'posted' ? 'text-blue-600 dark:text-blue-400 bg-blue-100 dark:bg-blue-950/40 border-blue-200 dark:border-blue-800/40' :
                                                                    'text-muted-foreground bg-muted dark:bg-muted/40 border-border'
                                                                }`}>{exp.status || '-'}</span>
                                                        </TableCell>
                                                    </TableRow>
                                                ))}
                                            </TableBody>
                                        </Table>
                                    </div>
                                    <div className="flex flex-col sm:flex-row items-center justify-between gap-3 px-4 py-3 border-t border-border">
                                            <span className="text-xs sm:text-sm text-muted-foreground text-center sm:text-start">
                                                {t('Showing')} {expenseFrom} {t('to')} {expenseTo} {t('of')} {purchase_vendor_analytics.operational_expenses.total} {t('results')}
                                            </span>
                                            {expenseTotalPages > 1 && (
                                                <div className="flex items-center gap-1 sm:gap-2">
                                                    <Button variant="outline" size="sm" onClick={() => setExpensePage(expensePage - 1)} disabled={expensePage === 1} className="h-8 text-xs sm:text-sm px-2 sm:px-3">
                                                        <ChevronLeft className="h-4 w-4 rtl:rotate-180" />
                                                    <span className="hidden sm:inline ms-1">{t('Previous')}</span>
                                                    </Button>
                                                    <div className="flex items-center gap-1">
                                                        {getExpensePageNumbers().map((p, i) =>
                                                            typeof p === 'number' ? (
                                                                <Button key={i} variant={expensePage === p ? 'default' : 'outline'} size="sm" onClick={() => setExpensePage(p)} className="h-8 w-8 p-0 text-xs">
                                                                    {p}
                                                                </Button>
                                                            ) : (
                                                                <span key={i} className="px-1 text-xs text-muted-foreground">...</span>
                                                            )
                                                        )}
                                                    </div>
                                                    <Button variant="outline" size="sm" onClick={() => setExpensePage(expensePage + 1)} disabled={expensePage === expenseTotalPages} className="h-8 text-xs sm:text-sm px-2 sm:px-3">
                                                    <span className="hidden sm:inline me-1">{t('Next')}</span>
                                                    <ChevronRight className="h-4 w-4 rtl:rotate-180" />
                                                    </Button>
                                                </div>
                                            )}
                                    </div>
                                </>
                            ) : (
                                <div className="text-center py-8 text-muted-foreground text-sm">{t('No expense data')}</div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>
        </AuthenticatedLayout>
    );
}
