import React, { useState, useEffect, useMemo } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { Card, CardContent } from '@/components/ui/card';
import { Filter, FileText, DollarSign, TrendingUp, ShoppingCart, Search, ChevronRight, ChevronDown, Clock, Building2, Warehouse, EyeOff, FilterX, ArrowLeft, X } from 'lucide-react';
import ExportButton from '../Components/ExportButton';
import { toast } from 'sonner';
import axios from 'axios';
import { router } from '@inertiajs/react';
import { formatDate, formatCurrency } from '@/utils/helpers';
import { useTranslation } from 'react-i18next';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { PerPageSelector } from '@/components/ui/per-page-selector';

interface FilterOptions {
    vendors: { value: number; label: string }[];
    warehouses: { value: number; label: string }[];
}

interface PurchaseInvoiceRecord {
    id: number;
    invoice_number: string;
    invoice_date: string;
    due_date: string;
    vendor_name: string;
    vendor_email: string;
    warehouse_name: string;
    subtotal: number;
    tax_amount: number;
    discount_amount: number;
    total_amount: number;
    paid_amount: number;
    balance_amount: number;
    status: string;
}

interface Summary {
    total_invoices: number;
    total_amount: number;
    total_paid: number;
    total_balance: number;
    total_tax: number;
    average_invoice_value: number;
}

const PurchaseInvoiceReport: React.FC = () => {
    const { t } = useTranslation();
    const [filterOptions, setFilterOptions] = useState<FilterOptions | null>(null);
    const [dateRange, setDateRange] = useState<string>('');
    const [selectedVendors, setSelectedVendors] = useState<number[]>([]);
    const [selectedWarehouses, setSelectedWarehouses] = useState<number[]>([]);
    const [selectedStatus, setSelectedStatus] = useState<string[]>([]);
    const [reportData, setReportData] = useState<PurchaseInvoiceRecord[] | null>(null);
    const [summary, setSummary] = useState<Summary | null>(null);
    const [searchQuery, setSearchQuery] = useState('');
    const [groupBy, setGroupBy] = useState<'vendor' | 'warehouse' | 'monthly'>('vendor');
    const [expandedGroups, setExpandedGroups] = useState<Set<string>>(new Set());
    const [currentPage, setCurrentPage] = useState(1);
    const [perPage, setPerPage] = useState(10);
    const [isDark, setIsDark] = useState(() => {
        if (typeof document !== 'undefined') {
            return document.documentElement.classList.contains('dark') || document.body.classList.contains('dark');
        }
        return false;
    });
    const [isRTL, setIsRTL] = useState(() => {
        if (typeof document !== 'undefined') {
            return document.documentElement.dir === 'rtl' ||
                document.body.classList.contains('rtl') ||
                document.body.getAttribute('dir') === 'rtl';
        }
        return false;
    });

    useEffect(() => {
        const updateThemeAndDir = () => {
            setIsDark(typeof document !== 'undefined' && (document.documentElement.classList.contains('dark') || document.body.classList.contains('dark')));
            setIsRTL(typeof window !== 'undefined' && (document.documentElement.dir === 'rtl' || document.body.classList.contains('rtl') || document.body.getAttribute('dir') === 'rtl'));
        };
        updateThemeAndDir();
        const observer = new MutationObserver(updateThemeAndDir);
        if (typeof document !== 'undefined') {
            observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'dir'] });
            observer.observe(document.body, { attributes: true, attributeFilter: ['class', 'dir'] });
        }
        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        fetchFilterOptions();

        const now = new Date();
        const currentMonthStart = new Date(now.getFullYear(), now.getMonth(), 1);
        const currentMonthEnd = new Date(now.getFullYear(), now.getMonth() + 1, 0);

        const pad = (d: Date) => {
            const y = d.getFullYear();
            const m = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return `${y}-${m}-${day}`;
        };

        const autoDateRange = `${pad(currentMonthStart)} - ${pad(currentMonthEnd)}`;
        setDateRange(autoDateRange);

        setTimeout(() => {
            const [startDate, endDate] = autoDateRange.split(' - ');
            axios.post(route('smart-reports.purchase-invoice.generate'), {
                start_date: startDate,
                end_date: endDate,
                vendor_ids: null,
                warehouse_ids: null,
                status: null,
                export_type: 'view',
            }).then(response => {
                if (response.data.success) {
                    const result = response.data.data;
                    setReportData(result.data || []);
                    setSummary(result.summary || null);
                }
            }).catch(console.error);
        }, 500);
    }, []);

    const fetchFilterOptions = async () => {
        try {
            const response = await axios.get(route('smart-reports.purchase-invoice.filter-options'));
            if (response.data.success) {
                setFilterOptions(response.data.data);
            }
        } catch (error: any) {
            toast.error(error.response?.data?.message || t('Failed to load filter options'));
        }
    };

    const handleGenerateReport = async (exportType: 'view') => {
        if (!dateRange || !dateRange.includes(' - ')) {
            toast.error(t('Please select date range'));
            return;
        }

        const [startDate, endDate] = dateRange.split(' - ');
        if (!startDate || !endDate) {
            toast.error(t('Please select valid date range'));
            return;
        }

        try {
            const response = await axios.post(route('smart-reports.purchase-invoice.generate'), {
                start_date: startDate,
                end_date: endDate,
                vendor_ids: selectedVendors.length > 0 ? selectedVendors : null,
                warehouse_ids: selectedWarehouses.length > 0 ? selectedWarehouses : null,
                status: selectedStatus.length > 0 ? selectedStatus : null,
                export_type: 'view',
            });

            if (response.data.success) {
                const result = response.data.data;
                setReportData(result.data || []);
                setSummary(result.summary || null);
                toast.success(t('Report generated successfully'));
            }
        } catch (error: any) {
            toast.error(error.response?.data?.message || t('Failed to generate report'));
        }
    };

    const toggleGroup = (key: string) => {
        setExpandedGroups(prev => {
            const next = new Set(prev);
            next.has(key) ? next.delete(key) : next.add(key);
            return next;
        });
    };

    const getStatusBadgeClass = (status: string) => {
        const classes: Record<string, string> = {
            draft: 'bg-gray-100 text-gray-700 dark:bg-zinc-800 dark:text-zinc-300',
            posted: 'bg-blue-100 text-blue-700 dark:bg-blue-950/60 dark:text-blue-300',
            paid: 'bg-green-100 text-green-700 dark:bg-green-950/60 dark:text-green-300',
            partial: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-950/60 dark:text-yellow-300',
            overdue: 'bg-red-100 text-red-700 dark:bg-red-950/60 dark:text-red-300',
        };
        return `inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${classes[status] || 'bg-gray-100 text-gray-700 dark:bg-zinc-800 dark:text-zinc-300'}`;
    };

    const buildGroups = (data: PurchaseInvoiceRecord[], mode: 'vendor' | 'warehouse' | 'monthly') => {
        const groups: Record<string, {
            key: string;
            name: string;
            email?: string;
            total_invoices: number;
            total_amount: number;
            paid_amount: number;
            balance_amount: number;
            invoices: PurchaseInvoiceRecord[];
        }> = {};

        data.forEach(record => {
            let key: string;
            let name: string;
            let email: string | undefined;

            if (mode === 'vendor') {
                key = record.vendor_name;
                name = record.vendor_name;
                email = record.vendor_email;
            } else if (mode === 'warehouse') {
                key = record.warehouse_name || 'No Warehouse';
                name = key;
            } else {
                const date = new Date(record.invoice_date);
                key = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
                name = date.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
            }

            if (!groups[key]) {
                groups[key] = { key, name, email, total_invoices: 0, total_amount: 0, paid_amount: 0, balance_amount: 0, invoices: [] };
            }
            groups[key].total_invoices++;
            groups[key].total_amount += +record.total_amount;
            groups[key].paid_amount += +record.paid_amount;
            groups[key].balance_amount += +record.balance_amount;
            groups[key].invoices.push(record);
        });

        const entries = Object.values(groups);
        return mode === 'monthly'
            ? entries.sort((a, b) => a.key.localeCompare(b.key))
            : entries.sort((a, b) => b.total_amount - a.total_amount);
    };

    const groupedData = useMemo(() => {
        if (!reportData || reportData.length === 0) return [];
        return buildGroups(reportData, groupBy);
    }, [reportData, groupBy]);

    const filteredGroups = useMemo(() => {
        if (!groupedData.length) return [];
        if (!searchQuery.trim()) return groupedData;
        const query = searchQuery.toLowerCase();
        return groupedData.filter(group =>
            group.name.toLowerCase().includes(query) ||
            group.email?.toLowerCase().includes(query) ||
            group.invoices.some(inv => inv.invoice_number.toLowerCase().includes(query))
        );
    }, [groupedData, searchQuery]);

    const filterSection = (
        <Card>
            <CardContent className="px-4 py-3">
                {/* xl+: all in one flex row | lg: 2-col grid | <lg: 1-col grid */}
                <div className="hidden xl:flex items-center gap-2">
                    <div className="flex-1 min-w-0">
                        <DateRangePicker value={dateRange} onChange={setDateRange} placeholder={t('Select date range')} />
                    </div>
                    {filterOptions && (
                        <>
                            <div className="flex-1 min-w-0">
                                <Select value={selectedVendors.length > 0 ? selectedVendors[0].toString() : 'all'} onValueChange={(v) => setSelectedVendors(v === 'all' ? [] : [parseInt(v)])}>
                                    <SelectTrigger><SelectValue placeholder={t('Vendor')} /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Vendors')}</SelectItem>
                                        {filterOptions.vendors.map(v => <SelectItem key={v.value} value={v.value.toString()}>{v.label}</SelectItem>)}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="flex-1 min-w-0">
                                <Select value={selectedWarehouses.length > 0 ? selectedWarehouses[0].toString() : 'all'} onValueChange={(v) => setSelectedWarehouses(v === 'all' ? [] : [parseInt(v)])}>
                                    <SelectTrigger><SelectValue placeholder={t('Warehouse')} /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Warehouses')}</SelectItem>
                                        {filterOptions.warehouses.map(w => <SelectItem key={w.value} value={w.value.toString()}>{w.label}</SelectItem>)}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="flex-1 min-w-0">
                                <Select value={selectedStatus.length > 0 ? selectedStatus[0] : 'all'} onValueChange={(v) => setSelectedStatus(v === 'all' ? [] : [v])}>
                                    <SelectTrigger><SelectValue placeholder={t('Status')} /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Status')}</SelectItem>
                                        <SelectItem value="draft">{t('Draft')}</SelectItem>
                                        <SelectItem value="posted">{t('Posted')}</SelectItem>
                                        <SelectItem value="partial">{t('Partial')}</SelectItem>
                                        <SelectItem value="paid">{t('Paid')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </>
                    )}
                    <div className="flex items-center gap-2 shrink-0">
                        <TooltipProvider><Tooltip delayDuration={0}><TooltipTrigger asChild><Button size="sm" onClick={() => handleGenerateReport('view')}><Search className="h-4 w-4" /></Button></TooltipTrigger><TooltipContent><p>{t('View Report')}</p></TooltipContent></Tooltip></TooltipProvider>
                        <TooltipProvider><Tooltip delayDuration={0}><TooltipTrigger asChild><Button size="sm" variant="outline" className="text-muted-foreground" onClick={() => { const now = new Date(); const start = new Date(now.getFullYear(), now.getMonth(), 1); const end = new Date(now.getFullYear(), now.getMonth() + 1, 0); const fmt = (d: Date) => `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`; setDateRange(`${fmt(start)} - ${fmt(end)}`); setSelectedVendors([]); setSelectedWarehouses([]); setSelectedStatus([]); axios.post(route('smart-reports.purchase-invoice.generate'), { start_date: fmt(start), end_date: fmt(end), vendor_ids: null, warehouse_ids: null, status: null, export_type: 'view' }).then(r => { if (r.data.success) { setReportData(r.data.data.data || []); setSummary(r.data.data.summary || null); } }).catch(() => {}); }}><FilterX className="h-4 w-4" /></Button></TooltipTrigger><TooltipContent><p>{t('Clear Filter')}</p></TooltipContent></Tooltip></TooltipProvider>
                    </div>
                </div>
                {/* sm/tablet: 2-col grid, buttons on last row right | <sm: 1-col */}
                <div className="xl:hidden grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <div>
                        <DateRangePicker value={dateRange} onChange={setDateRange} placeholder={t('Select date range')} />
                    </div>
                    {filterOptions && (
                        <>
                            <div>
                                <Select value={selectedVendors.length > 0 ? selectedVendors[0].toString() : 'all'} onValueChange={(v) => setSelectedVendors(v === 'all' ? [] : [parseInt(v)])}>
                                    <SelectTrigger><SelectValue placeholder={t('Vendor')} /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Vendors')}</SelectItem>
                                        {filterOptions.vendors.map(v => <SelectItem key={v.value} value={v.value.toString()}>{v.label}</SelectItem>)}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Select value={selectedWarehouses.length > 0 ? selectedWarehouses[0].toString() : 'all'} onValueChange={(v) => setSelectedWarehouses(v === 'all' ? [] : [parseInt(v)])}>
                                    <SelectTrigger><SelectValue placeholder={t('Warehouse')} /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Warehouses')}</SelectItem>
                                        {filterOptions.warehouses.map(w => <SelectItem key={w.value} value={w.value.toString()}>{w.label}</SelectItem>)}
                                    </SelectContent>
                                </Select>
                            </div>
                            {/* Status + buttons share last row on sm+ */}
                            <div className="flex items-center gap-2 sm:col-span-1">
                                <div className="flex-1">
                                    <Select value={selectedStatus.length > 0 ? selectedStatus[0] : 'all'} onValueChange={(v) => setSelectedStatus(v === 'all' ? [] : [v])}>
                                        <SelectTrigger><SelectValue placeholder={t('Status')} /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">{t('All Status')}</SelectItem>
                                            <SelectItem value="draft">{t('Draft')}</SelectItem>
                                            <SelectItem value="posted">{t('Posted')}</SelectItem>
                                            <SelectItem value="partial">{t('Partial')}</SelectItem>
                                            <SelectItem value="paid">{t('Paid')}</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="hidden sm:flex items-center gap-2 shrink-0">
                                    <TooltipProvider><Tooltip delayDuration={0}><TooltipTrigger asChild><Button size="sm" onClick={() => handleGenerateReport('view')}><Search className="h-4 w-4" /></Button></TooltipTrigger><TooltipContent><p>{t('View Report')}</p></TooltipContent></Tooltip></TooltipProvider>
                                    <TooltipProvider><Tooltip delayDuration={0}><TooltipTrigger asChild><Button size="sm" variant="outline" className="text-muted-foreground" onClick={() => { const now = new Date(); const start = new Date(now.getFullYear(), now.getMonth(), 1); const end = new Date(now.getFullYear(), now.getMonth() + 1, 0); const fmt = (d: Date) => `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`; setDateRange(`${fmt(start)} - ${fmt(end)}`); setSelectedVendors([]); setSelectedWarehouses([]); setSelectedStatus([]); axios.post(route('smart-reports.purchase-invoice.generate'), { start_date: fmt(start), end_date: fmt(end), vendor_ids: null, warehouse_ids: null, status: null, export_type: 'view' }).then(r => { if (r.data.success) { setReportData(r.data.data.data || []); setSummary(r.data.data.summary || null); } }).catch(() => {}); }}><FilterX className="h-4 w-4" /></Button></TooltipTrigger><TooltipContent><p>{t('Clear Filter')}</p></TooltipContent></Tooltip></TooltipProvider>
                                </div>
                            </div>
                        </>
                    )}
                </div>
                {/* Buttons for <sm only */}
                <div className="flex sm:hidden items-center justify-end gap-2 mt-2">
                    <TooltipProvider><Tooltip delayDuration={0}><TooltipTrigger asChild><Button size="sm" onClick={() => handleGenerateReport('view')}><Search className="h-4 w-4" /></Button></TooltipTrigger><TooltipContent><p>{t('View Report')}</p></TooltipContent></Tooltip></TooltipProvider>
                    <TooltipProvider><Tooltip delayDuration={0}><TooltipTrigger asChild><Button size="sm" variant="outline" className="text-muted-foreground" onClick={() => { const now = new Date(); const start = new Date(now.getFullYear(), now.getMonth(), 1); const end = new Date(now.getFullYear(), now.getMonth() + 1, 0); const fmt = (d: Date) => `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`; setDateRange(`${fmt(start)} - ${fmt(end)}`); setSelectedVendors([]); setSelectedWarehouses([]); setSelectedStatus([]); axios.post(route('smart-reports.purchase-invoice.generate'), { start_date: fmt(start), end_date: fmt(end), vendor_ids: null, warehouse_ids: null, status: null, export_type: 'view' }).then(r => { if (r.data.success) { setReportData(r.data.data.data || []); setSummary(r.data.data.summary || null); } }).catch(() => {}); }}><FilterX className="h-4 w-4" /></Button></TooltipTrigger><TooltipContent><p>{t('Clear Filter')}</p></TooltipContent></Tooltip></TooltipProvider>
                </div>
            </CardContent>
        </Card>
    );

    const pageActions = (
        <div className="flex items-center gap-2">
            <ExportButton
                data={reportData || []}
                columns={[
                    { key: 'invoice_number', header: t('Invoice #') },
                    { key: 'vendor_name', header: t('Vendor') },
                    { key: 'status', header: t('Status'), type: 'status' as const },
                ]}
                filename={`purchase-invoice-report-${dateRange.replace(' - ', '-to-')}`}
                title={t('Purchase Invoice Report')}
                groupedConfig={{
                    sheetName: 'Purchase Invoice',
                    groupKey: (r) => {
                        if (groupBy === 'vendor') return r.vendor_name;
                        if (groupBy === 'warehouse') return r.warehouse_name || 'No Warehouse';
                        const d = new Date(r.invoice_date);
                        return `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}`;
                    },
                    summaryColumns: [
                        { key: 'group_name',     header: groupBy === 'vendor' ? t('Vendor') : groupBy === 'warehouse' ? t('Warehouse') : t('Period') },
                        { key: 'total_invoices', header: t('Total Invoices'), type: 'number' },
                        { key: 'total_amount',   header: t('Total Amount'),   type: 'currency' },
                        { key: 'paid_amount',    header: t('Paid Amount'),    type: 'currency' },
                        { key: 'balance_amount', header: t('Balance Due'),    type: 'currency' },
                    ],
                    detailColumns: [
                        { key: 'invoice_number',  header: t('Invoice #') },
                        { key: 'invoice_date',    header: t('Invoice Date'), type: 'date' },
                        { key: 'due_date',        header: t('Due Date'),     type: 'date' },
                        { key: 'vendor_name',     header: t('Vendor') },
                        { key: 'warehouse_name',  header: t('Warehouse') },
                        { key: 'total_amount',    header: t('Amount'),       type: 'currency' },
                        { key: 'paid_amount',     header: t('Paid'),         type: 'currency' },
                        { key: 'balance_amount',  header: t('Balance'),      type: 'currency' },
                        { key: 'status',          header: t('Status'),       type: 'status' },
                    ],
                    summaryBuilder: (rows) => {
                        const gName = groupBy === 'vendor' ? rows[0].vendor_name
                            : groupBy === 'warehouse' ? (rows[0].warehouse_name || 'No Warehouse')
                            : (() => { const d = new Date(rows[0].invoice_date); return d.toLocaleDateString('en-US', { month: 'long', year: 'numeric' }); })();
                        return {
                            group_name:     gName,
                            total_invoices: rows.length,
                            total_amount:   rows.reduce((s, r) => s + (+r.total_amount || 0), 0),
                            paid_amount:    rows.reduce((s, r) => s + (+r.paid_amount || 0), 0),
                            balance_amount: rows.reduce((s, r) => s + (+r.balance_amount || 0), 0),
                        };
                    },
                }}
            />
            <Button variant="outline" size="sm" onClick={() => router.visit(route('smart-reports.index'))}>
                <ArrowLeft className="h-4 w-4" />
                {t('Back')}
            </Button>
        </div>
    );

    const breadcrumbs = [
        { label: t('Smart Reports'), url: route('smart-reports.index') },
        { label: t('Purchase Invoice Report') },
    ];

    if (!reportData || reportData.length === 0) {
        return (
            <AuthenticatedLayout breadcrumbs={breadcrumbs} pageTitle={t('Purchase Invoice Report')} pageActions={pageActions}>
                <Head title={t('Purchase Invoice Report')} />
                <div className="space-y-6">
                    {filterSection}
                    {reportData !== null && reportData.length === 0 && (
                        <Card>
                            <CardContent className="text-center py-12">
                                <ShoppingCart className="h-12 w-12 mx-auto text-muted-foreground mb-4" />
                                <p className="text-lg font-medium text-muted-foreground">{t('No purchase invoices found.')}</p>
                            </CardContent>
                        </Card>
                    )}
                </div>
            </AuthenticatedLayout>
        );
    }

    return (
        <AuthenticatedLayout breadcrumbs={breadcrumbs} pageTitle={t('Purchase Invoice Report')} pageActions={pageActions}>
            <Head title={t('Purchase Invoice Report')} />

            <div className="space-y-6">
                {filterSection}

                {summary && (
                    <div className="flex flex-wrap xl:flex-nowrap items-stretch gap-3">
                        <Card className="bg-blue-50/50 border-blue-200 dark:bg-blue-950/20 dark:border-blue-900/50 w-full sm:w-[calc(50%-6px)] xl:flex-1">
                            <CardContent className="py-3 px-4">
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-2 min-w-0">
                                        <ShoppingCart className="h-4 w-4 text-blue-600 dark:text-blue-400 shrink-0" />
                                        <span className="text-sm font-medium text-blue-700 dark:text-blue-300 truncate">{t('Total Invoices')}</span>
                                    </div>
                                    <div className="text-2xl font-bold text-blue-900 dark:text-blue-100 shrink-0">{summary.total_invoices}</div>
                                </div>
                            </CardContent>
                        </Card>
                        <Card className="bg-green-50/50 border-green-200 dark:bg-green-950/20 dark:border-green-900/50 w-full sm:w-[calc(50%-6px)] xl:flex-1">
                            <CardContent className="py-3 px-4">
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-2 min-w-0">
                                        <TrendingUp className="h-4 w-4 text-green-600 dark:text-green-400 shrink-0" />
                                        <span className="text-sm font-medium text-green-700 dark:text-green-300 truncate">{t('Total Amount')}</span>
                                    </div>
                                    <div className="text-xl font-bold text-green-700 dark:text-green-300 shrink-0">{formatCurrency(summary.total_amount)}</div>
                                </div>
                            </CardContent>
                        </Card>
                        <Card className="bg-teal-50/50 border-teal-200 dark:bg-teal-950/20 dark:border-teal-900/50 w-full sm:w-[calc(50%-6px)] xl:flex-1">
                            <CardContent className="py-3 px-4">
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-2 min-w-0">
                                        <DollarSign className="h-4 w-4 text-teal-600 dark:text-teal-400 shrink-0" />
                                        <span className="text-sm font-medium text-teal-700 dark:text-teal-300 truncate">{t('Paid Amount')}</span>
                                    </div>
                                    <div className="text-xl font-bold text-teal-700 dark:text-teal-300 shrink-0">{formatCurrency(summary.total_paid)}</div>
                                </div>
                            </CardContent>
                        </Card>
                        <Card className="bg-red-50/50 border-red-200 dark:bg-red-950/20 dark:border-red-900/50 w-full sm:w-[calc(50%-6px)] xl:flex-1">
                            <CardContent className="py-3 px-4">
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-2 min-w-0">
                                        <FileText className="h-4 w-4 text-red-600 dark:text-red-400 shrink-0" />
                                        <span className="text-sm font-medium text-red-700 dark:text-red-300 truncate">{t('Balance Due')}</span>
                                    </div>
                                    <div className="text-xl font-bold text-red-700 dark:text-red-300 shrink-0">{formatCurrency(summary.total_balance)}</div>
                                </div>
                            </CardContent>
                        </Card>
                        {reportData && reportData.length > 0 && (
                            <div className="flex items-center justify-end w-full xl:w-auto shrink-0">
                                <div className="flex border border-border dark:border-zinc-800 rounded-lg">
                                    <TooltipProvider>
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <Button variant={groupBy === 'vendor' ? 'default' : 'ghost'} size="sm" onClick={() => setGroupBy('vendor')} className="rounded-r-none">
                                                    <Building2 className="h-4 w-4" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent><p>{t('By Vendor')}</p></TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>
                                    <TooltipProvider>
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <Button variant={groupBy === 'warehouse' ? 'default' : 'ghost'} size="sm" onClick={() => setGroupBy('warehouse')} className="rounded-l-none rounded-r-none border-x border-border dark:border-zinc-800">
                                                    <Warehouse className="h-4 w-4" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent><p>{t('By Warehouse')}</p></TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>
                                    <TooltipProvider>
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <Button variant={groupBy === 'monthly' ? 'default' : 'ghost'} size="sm" onClick={() => setGroupBy('monthly')} className="rounded-l-none">
                                                    <Clock className="h-4 w-4" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent><p>{t('By Month')}</p></TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {reportData && reportData.length > 0 && !summary && (
                    <div className="flex justify-end">
                        <div className="flex border border-border dark:border-zinc-800 rounded-lg">
                            <TooltipProvider>
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant={groupBy === 'vendor' ? 'default' : 'ghost'} size="sm" onClick={() => setGroupBy('vendor')} className="rounded-r-none">
                                            <Building2 className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent><p>{t('By Vendor')}</p></TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                            <TooltipProvider>
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant={groupBy === 'warehouse' ? 'default' : 'ghost'} size="sm" onClick={() => setGroupBy('warehouse')} className="rounded-l-none rounded-r-none border-x border-border dark:border-zinc-800">
                                            <Warehouse className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent><p>{t('By Warehouse')}</p></TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                            <TooltipProvider>
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant={groupBy === 'monthly' ? 'default' : 'ghost'} size="sm" onClick={() => setGroupBy('monthly')} className="rounded-l-none">
                                            <Clock className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent><p>{t('By Month')}</p></TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                        </div>
                    </div>
                )}

                {(() => {
                    const totalPages = Math.ceil(filteredGroups.length / perPage);
                    const paginatedGroups = filteredGroups.slice((currentPage - 1) * perPage, currentPage * perPage);
                    return (
                    <Card>
                        <CardContent className="p-4 border-b border-border bg-gray-50/50 dark:bg-zinc-800/40">
                            <div className="flex items-center justify-between gap-4">
                                <div className="flex-1 max-w-md relative">
                                    <Search
                                        className="absolute top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground pointer-events-none"
                                        style={{ [isRTL ? 'right' : 'left']: '0.75rem' }}
                                    />
                                    <Input
                                        type="text"
                                        placeholder={t('Search...')}
                                        value={searchQuery}
                                        onChange={(e) => {
                                            setSearchQuery(e.target.value);
                                            setCurrentPage(1);
                                        }}
                                        className="w-full"
                                        style={{
                                            [isRTL ? 'paddingRight' : 'paddingLeft']: '2.25rem',
                                            [isRTL ? 'paddingLeft' : 'paddingRight']: searchQuery ? '2.25rem' : '1rem'
                                        }}
                                    />
                                    {searchQuery && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => {
                                                setSearchQuery('');
                                                setCurrentPage(1);
                                            }}
                                            className="absolute top-1/2 -translate-y-1/2 h-6 w-6 p-0 text-muted-foreground hover:text-foreground"
                                            style={{ [isRTL ? 'left' : 'right']: '0.5rem' }}
                                        >
                                            <X className="h-4 w-4" />
                                        </Button>
                                    )}
                                </div>
                                <div className="flex items-center gap-2">
                                    <PerPageSelector
                                        routeName="smart-reports.purchase-invoice.index"
                                        defaultValue={perPage.toString()}
                                        onPageChange={(val) => { setPerPage(Number(val)); setCurrentPage(1); }}
                                    />
                                </div>
                            </div>
                        </CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 dark:bg-zinc-800/60 sticky top-0">
                                    <tr>
                                        <th className="px-4 py-3 text-left rtl:text-right font-medium w-12"></th>
                                        <th className="px-4 py-3 text-left rtl:text-right font-medium">
                                            {groupBy === 'vendor' ? t('Vendor') : groupBy === 'warehouse' ? t('Warehouse') : t('Period')}
                                        </th>
                                        <th className="px-4 py-3 text-center font-medium">{t('Total Invoices')}</th>
                                        <th className="px-4 py-3 text-right rtl:text-left font-medium">{t('Total Amount')}</th>
                                        <th className="px-4 py-3 text-right rtl:text-left font-medium">{t('Paid Amount')}</th>
                                        <th className="px-4 py-3 text-right rtl:text-left font-medium">{t('Balance Due')}</th>
                                        <th className="px-4 py-3 text-center font-medium">{t('Payment %')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border dark:divide-zinc-800">
                                    {paginatedGroups.length === 0 ? (
                                        <tr>
                                            <td colSpan={7} className="px-4 py-12 text-center text-muted-foreground">
                                                <ShoppingCart className="h-12 w-12 mx-auto mb-2 opacity-50" />
                                                <p>{t('No records found')}</p>
                                            </td>
                                        </tr>
                                    ) : (
                                        paginatedGroups.map((group) => (
                                            <React.Fragment key={group.key}>
                                                <tr
                                                    className="hover:bg-muted/50 dark:hover:bg-zinc-800/50 transition-colors bg-blue-50/30 dark:bg-blue-950/20 cursor-pointer"
                                                    onClick={() => toggleGroup(group.key)}
                                                >
                                                    <td className="px-4 py-3">
                                                        {expandedGroups.has(group.key) ? <ChevronDown className="h-4 w-4" /> : <ChevronRight className="h-4 w-4" />}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div>
                                                            <div className="font-semibold text-foreground">{group.name}</div>
                                                            {groupBy === 'vendor' && group.email && (
                                                                <div className="text-xs text-muted-foreground">{group.email}</div>
                                                            )}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3 text-center">
                                                        <span className="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold bg-blue-100 text-blue-800 dark:bg-blue-950/60 dark:text-blue-300">
                                                            {group.total_invoices}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3 text-right rtl:text-left font-bold text-foreground">{formatCurrency(group.total_amount)}</td>
                                                    <td className="px-4 py-3 text-right rtl:text-left font-semibold text-green-600 dark:text-green-400">{formatCurrency(group.paid_amount)}</td>
                                                    <td className="px-4 py-3 text-right rtl:text-left font-semibold text-red-600 dark:text-red-400">{formatCurrency(group.balance_amount)}</td>
                                                    <td className="px-4 py-3 text-center">
                                                        <div className="flex items-center justify-center gap-2">
                                                            <div className="w-16 bg-gray-200 dark:bg-zinc-700 rounded-full h-2">
                                                                <div
                                                                    className="bg-green-500 h-2 rounded-full"
                                                                    style={{ width: `${group.total_amount > 0 ? Math.min((group.paid_amount / group.total_amount * 100), 100) : 0}%` }}
                                                                ></div>
                                                            </div>
                                                            <span className="text-xs font-semibold text-gray-700 dark:text-zinc-300">
                                                                {group.total_amount > 0 ? Math.round(group.paid_amount / group.total_amount * 100) : 0}%
                                                            </span>
                                                        </div>
                                                    </td>
                                                </tr>

                                                {expandedGroups.has(group.key) && (() => {
                                                    if (groupBy === 'vendor') {
                                                        return (
                                                            <tr>
                                                                <td colSpan={7} className="bg-gray-50/50 dark:bg-zinc-900/60 p-0">
                                                                    <div className="px-8 py-4">
                                                                        <table className="w-full text-sm">
                                                                            <thead className="bg-white dark:bg-zinc-800/60">
                                                                                <tr className="border-b border-border dark:border-zinc-800">
                                                                                    <th className="px-3 py-2 text-left rtl:text-right font-medium text-xs uppercase text-muted-foreground">{t('Invoice #')}</th>
                                                                                    <th className="px-3 py-2 text-left rtl:text-right font-medium text-xs uppercase text-muted-foreground">{t('Warehouse')}</th>
                                                                                    <th className="px-3 py-2 text-left rtl:text-right font-medium text-xs uppercase text-muted-foreground">{t('Invoice Date')}</th>
                                                                                    <th className="px-3 py-2 text-left rtl:text-right font-medium text-xs uppercase text-muted-foreground">{t('Due Date')}</th>
                                                                                    <th className="px-3 py-2 text-right rtl:text-left font-medium text-xs uppercase text-muted-foreground">{t('Amount')}</th>
                                                                                    <th className="px-3 py-2 text-right rtl:text-left font-medium text-xs uppercase text-muted-foreground">{t('Paid')}</th>
                                                                                    <th className="px-3 py-2 text-right rtl:text-left font-medium text-xs uppercase text-muted-foreground">{t('Balance')}</th>
                                                                                    <th className="px-3 py-2 text-center font-medium text-xs uppercase text-muted-foreground">{t('Status')}</th>
                                                                                </tr>
                                                                            </thead>
                                                                            <tbody className="divide-y divide-border dark:divide-zinc-800">
                                                                                {group.invoices.map((record, idx) => (
                                                                                    <tr key={idx} className="hover:bg-white dark:hover:bg-zinc-800/40 transition-colors">
                                                                                        <td className="px-3 py-2 font-medium text-foreground">{record.invoice_number}</td>
                                                                                        <td className="px-3 py-2 text-foreground">{record.warehouse_name || '-'}</td>
                                                                                        <td className="px-3 py-2 whitespace-nowrap text-foreground">{formatDate(record.invoice_date)}</td>
                                                                                        <td className="px-3 py-2 whitespace-nowrap text-foreground">{formatDate(record.due_date)}</td>
                                                                                        <td className="px-3 py-2 text-right rtl:text-left font-semibold text-foreground">{formatCurrency(record.total_amount)}</td>
                                                                                        <td className="px-3 py-2 text-right rtl:text-left text-green-600 dark:text-green-400 font-semibold">{formatCurrency(record.paid_amount)}</td>
                                                                                        <td className="px-3 py-2 text-right rtl:text-left text-red-600 dark:text-red-400 font-semibold">{formatCurrency(record.balance_amount)}</td>
                                                                                        <td className="px-3 py-2 text-center">
                                                                                            <span className={getStatusBadgeClass(record.status)}>
                                                                                                {t(record.status.charAt(0).toUpperCase() + record.status.slice(1))}
                                                                                            </span>
                                                                                        </td>
                                                                                    </tr>
                                                                                ))}
                                                                            </tbody>
                                                                        </table>
                                                                    </div>
                                                                </td>
                                                            </tr>
                                                        );
                                                    }

                                                    // 'monthly' or 'warehouse': sub-group by vendor
                                                    const vendorSubGroups = Object.values(
                                                        group.invoices.reduce((acc, inv) => {
                                                            if (!acc[inv.vendor_name]) {
                                                                acc[inv.vendor_name] = { name: inv.vendor_name, invoices: [], total: 0, paid: 0, balance: 0 };
                                                            }
                                                            acc[inv.vendor_name].invoices.push(inv);
                                                            acc[inv.vendor_name].total += +inv.total_amount;
                                                            acc[inv.vendor_name].paid += +inv.paid_amount;
                                                            acc[inv.vendor_name].balance += +inv.balance_amount;
                                                            return acc;
                                                        }, {} as Record<string, { name: string; invoices: PurchaseInvoiceRecord[]; total: number; paid: number; balance: number }>)
                                                    );

                                                    return (
                                                        <tr>
                                                            <td colSpan={7} className="bg-gray-50/50 dark:bg-zinc-900/60 p-0">
                                                                <div className="px-8 py-4">
                                                                    <table className="w-full text-sm">
                                                                        <thead className="bg-white dark:bg-zinc-800/60">
                                                                            <tr className="border-b border-border dark:border-zinc-800">
                                                                                <th className="w-8"></th>
                                                                                <th className="px-3 py-2 text-left rtl:text-right font-medium text-xs uppercase text-muted-foreground">{t('Vendor')}</th>
                                                                                <th className="px-3 py-2 text-center font-medium text-xs uppercase text-muted-foreground">{t('Invoices')}</th>
                                                                                <th className="px-3 py-2 text-left rtl:text-right font-medium text-xs uppercase text-muted-foreground">{t('Invoice Date')}</th>
                                                                                <th className="px-3 py-2 text-right rtl:text-left font-medium text-xs uppercase text-muted-foreground">{t('Amount')}</th>
                                                                                <th className="px-3 py-2 text-right rtl:text-left font-medium text-xs uppercase text-muted-foreground">{t('Paid')}</th>
                                                                                <th className="px-3 py-2 text-right rtl:text-left font-medium text-xs uppercase text-muted-foreground">{t('Balance')}</th>
                                                                                <th className="px-3 py-2 text-center font-medium text-xs uppercase text-muted-foreground">{t('Status')}</th>
                                                                            </tr>
                                                                        </thead>
                                                                        <tbody className="divide-y divide-border dark:divide-zinc-800">
                                                                            {vendorSubGroups.map((vg) => {
                                                                                const subKey = `${group.key}::${vg.name}`;
                                                                                const isSubExpanded = expandedGroups.has(subKey);
                                                                                const hasMultiple = vg.invoices.length > 1;
                                                                                return (
                                                                                    <React.Fragment key={subKey}>
                                                                                        {!hasMultiple ? (
                                                                                            <tr className="bg-card dark:bg-zinc-900/40 hover:bg-gray-50 dark:hover:bg-zinc-800/40 transition-colors">
                                                                                                <td></td>
                                                                                                <td className="px-3 py-2 font-medium text-gray-800 dark:text-zinc-200">{vg.name}<span className="ml-2 rtl:ml-0 rtl:mr-2 text-xs text-muted-foreground font-normal">({vg.invoices[0].invoice_number})</span></td>
                                                                                                <td className="px-3 py-2 text-center">
                                                                                                    <span className="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold bg-blue-100 text-blue-800 dark:bg-blue-950/60 dark:text-blue-300">1</span>
                                                                                                </td>
                                                                                                <td className="px-3 py-2 text-xs text-muted-foreground whitespace-nowrap">{formatDate(vg.invoices[0].invoice_date)}</td>
                                                                                                <td className="px-3 py-2 text-right rtl:text-left font-bold text-foreground">{formatCurrency(vg.invoices[0].total_amount)}</td>
                                                                                                <td className="px-3 py-2 text-right rtl:text-left text-green-600 dark:text-green-400 font-semibold">{formatCurrency(vg.invoices[0].paid_amount)}</td>
                                                                                                <td className="px-3 py-2 text-right rtl:text-left text-red-600 dark:text-red-400 font-semibold">{formatCurrency(vg.invoices[0].balance_amount)}</td>
                                                                                                <td className="px-3 py-2 text-center">
                                                                                                    <span className={getStatusBadgeClass(vg.invoices[0].status)}>
                                                                                                        {t(vg.invoices[0].status.charAt(0).toUpperCase() + vg.invoices[0].status.slice(1))}
                                                                                                    </span>
                                                                                                </td>
                                                                                            </tr>
                                                                                        ) : (
                                                                                            <>
                                                                                                <tr className="bg-card dark:bg-zinc-900/40 hover:bg-blue-50/30 dark:hover:bg-blue-950/30 transition-colors cursor-pointer" onClick={() => toggleGroup(subKey)}>
                                                                                                    <td className="px-2 py-2 text-center">
                                                                                                        {isSubExpanded ? <ChevronDown className="h-3 w-3" /> : <ChevronRight className="h-3 w-3" />}
                                                                                                    </td>
                                                                                                    <td className="px-3 py-2 font-semibold text-gray-800 dark:text-zinc-200">{vg.name}</td>
                                                                                                    <td className="px-3 py-2 text-center">
                                                                                                        <span className="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold bg-blue-100 text-blue-800 dark:bg-blue-950/60 dark:text-blue-300">{vg.invoices.length}</span>
                                                                                                    </td>
                                                                                                    <td className="px-3 py-2 text-left rtl:text-right text-xs text-muted-foreground">—</td>
                                                                                                    <td className="px-3 py-2 text-right rtl:text-left font-bold text-foreground">{formatCurrency(vg.total)}</td>
                                                                                                    <td className="px-3 py-2 text-right rtl:text-left text-green-600 dark:text-green-400 font-semibold">{formatCurrency(vg.paid)}</td>
                                                                                                    <td className="px-3 py-2 text-right rtl:text-left text-red-600 dark:text-red-400 font-semibold">{formatCurrency(vg.balance)}</td>
                                                                                                    <td></td>
                                                                                                </tr>
                                                                                                {isSubExpanded && vg.invoices.map((record, idx) => (
                                                                                                    <tr key={idx} className="bg-gray-50/60 dark:bg-zinc-900/60 hover:bg-white dark:hover:bg-zinc-800/50 transition-colors">
                                                                                                        <td></td>
                                                                                                        <td className="px-3 py-2 pl-6 rtl:pl-3 rtl:pr-6 font-medium text-gray-600 dark:text-zinc-400">{record.invoice_number}</td>
                                                                                                        <td className="px-3 py-2 text-center"><span className="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold bg-gray-100 text-gray-600 dark:bg-zinc-800 dark:text-zinc-300">1</span></td>
                                                                                                        <td className="px-3 py-2 text-left rtl:text-right text-xs text-muted-foreground whitespace-nowrap">{formatDate(record.invoice_date)}</td>
                                                                                                        <td className="px-3 py-2 text-right rtl:text-left text-foreground">{formatCurrency(record.total_amount)}</td>
                                                                                                        <td className="px-3 py-2 text-right rtl:text-left text-green-600 dark:text-green-400">{formatCurrency(record.paid_amount)}</td>
                                                                                                        <td className="px-3 py-2 text-right rtl:text-left text-red-600 dark:text-red-400">{formatCurrency(record.balance_amount)}</td>
                                                                                                        <td className="px-3 py-2 text-center">
                                                                                                            <span className={getStatusBadgeClass(record.status)}>
                                                                                                                {t(record.status.charAt(0).toUpperCase() + record.status.slice(1))}
                                                                                                            </span>
                                                                                                        </td>
                                                                                                    </tr>
                                                                                                ))}
                                                                                            </>
                                                                                        )}
                                                                                    </React.Fragment>
                                                                                );
                                                                            })}
                                                                        </tbody>
                                                                    </table>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    );
                                                })()}
                                            </React.Fragment>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                        <CardContent className="px-4 py-2 border-t border-border dark:border-zinc-800 bg-gray-50/30 dark:bg-zinc-800/30">
                            <Pagination
                                data={{ current_page: currentPage, last_page: totalPages, per_page: perPage, total: filteredGroups.length, from: ((currentPage - 1) * perPage) + 1, to: Math.min(currentPage * perPage, filteredGroups.length) }}
                                onPageChange={(page) => setCurrentPage(page)}
                            />
                        </CardContent>
                    </Card>
                    );
                })()}
            </div>
        </AuthenticatedLayout>
    );
};

export default PurchaseInvoiceReport;
