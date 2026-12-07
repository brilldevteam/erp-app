import { useState, useMemo, useEffect } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { PerPageSelector } from '@/components/ui/per-page-selector';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit, Trash2, TrendingDown, Eye, Calendar, DollarSign, TrendingUp, Package, AlertTriangle, CheckCircle, XCircle } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { ListGridToggle } from '@/components/ui/list-grid-toggle';

import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { formatDate, formatCurrency } from '@/utils/helpers';
import {
    LineChart, Line, XAxis, YAxis, CartesianGrid, Tooltip as ReTooltip,
    Legend, ResponsiveContainer, PieChart, Pie, Cell
} from 'recharts';
import { DateRangePicker } from '@/components/ui/date-range-picker';

import Create from './Create';
import EditAssetDepreciation from './Edit';
import ViewAssetDepreciation from './View';
import NoRecordsFound from '@/components/no-records-found';
import { AssetDepreciation, AssetDepreciationIndexProps, AssetDepreciationModalState } from './types';

// ─── KPI Card ────────────────────────────────────────────────────────────────
function KpiCard({ icon: Icon, title, value, sub, iconClass }: {
    icon: React.ElementType;
    title: string;
    value: string | number;
    sub: string;
    iconClass: string;
}) {
    return (
        <div className="text-left rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4">
            <div className="flex items-center justify-between gap-2 mb-1">
                <p className="text-xs font-medium text-gray-500 dark:text-gray-400 truncate">{title}</p>
                <p className="text-xs text-gray-400 dark:text-gray-500 truncate shrink-0">{sub}</p>
            </div>
            <div className="flex items-center justify-between">
                <p className="text-2xl font-bold text-gray-900 dark:text-gray-100">{value}</p>
                <span className={`h-9 w-9 rounded-md flex items-center justify-center shrink-0 ${iconClass}`}>
                    <Icon className="h-4 w-4" />
                </span>
            </div>
        </div>
    );
}

// ─── Depreciation Trend Chart ────────────────────────────────────────────────
function DepreciationTrendChart({ data }: { data: { month: string; monthly: number | null; accumulated: number | null }[] }) {
    const { t } = useTranslation();
    const [year, setYear] = useState(new Date().getFullYear().toString());
    const years = [new Date().getFullYear(), new Date().getFullYear() - 1, new Date().getFullYear() - 2].map(String);
    const currentMonth = new Date().toLocaleString('default', { month: 'short' });

    return (
        <div className="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-[18px] shadow-sm px-6 py-3 flex flex-col" style={{ height: 230 }}>
            <div className="flex items-start justify-between mb-4">
                <div>
                    <div className="text-[17px] font-semibold text-gray-900 dark:text-gray-100">{t('Depreciation Trend')}</div>
                    <div className="text-[12px] text-gray-400 dark:text-gray-500 mt-0.5">{t('Monthly depreciation vs accumulated depreciation')}</div>
                </div>

            </div>
            <ResponsiveContainer width="100%" height="100%">
                <LineChart data={data} margin={{ top: 4, right: 8, left: 0, bottom: 0 }}>
                    <CartesianGrid strokeDasharray="3 3" stroke="#9ca3af" strokeOpacity={0.25} />
                    <XAxis dataKey="month" tick={{ fontSize: 11, fill: '#9ca3af' }} axisLine={false} tickLine={false}
                        tickFormatter={m => m === currentMonth ? `▶ ${m}` : m} />
                    <YAxis tick={{ fontSize: 11, fill: '#9ca3af' }} axisLine={false} tickLine={false}
                        tickFormatter={v => v >= 1000 ? `${(v / 1000).toFixed(0)}k` : v} />
                    <ReTooltip
                        contentStyle={{ borderRadius: 10, border: '1px solid hsl(var(--border))', background: 'hsl(var(--popover))', color: 'hsl(var(--popover-foreground))', fontSize: 12 }}
                        formatter={(val: number, name: string) => [formatCurrency(val), name]}
                    />
                    <Legend wrapperStyle={{ fontSize: 12, paddingTop: 8 }} />
                    <Line type="monotone" dataKey="monthly" name={t('Monthly Depreciation')} stroke="#08b848" strokeWidth={2.5} dot={false} activeDot={{ r: 5 }} />
                    <Line type="monotone" dataKey="accumulated" name={t('Accumulated Depreciation')} stroke="#3B82F6" strokeWidth={2.5} dot={false} activeDot={{ r: 5 }} />
                </LineChart>
            </ResponsiveContainer>
        </div>
    );
}

// ─── Assets by Status Doughnut ───────────────────────────────────────────────
function AssetsByStatusChart({ total, active, partial, fullyDep, disposed }: {
    total: number; active: number; partial: number; fullyDep: number; disposed: number;
}) {
    const { t } = useTranslation();
    const data = [
        { name: t('Active'), value: active, gradId: 'sg-active', c0: '#3B82F6', c1: '#93c5fd' },
        { name: t('Partially Depreciated'), value: partial, gradId: 'sg-partial', c0: '#00c548', c1: '#69f09a' },
        { name: t('Fully Depreciated'), value: fullyDep, gradId: 'sg-fully', c0: '#e00000', c1: '#f15f5f' },
    ].filter(d => d.value > 0);

    return (
        <div className="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-[18px] shadow-sm px-6 py-3 flex flex-col" style={{ height: 230 }}>
            <div className="text-[17px] font-semibold text-gray-900 dark:text-gray-100 mb-3">{t('Assets by Status')}</div>
            <div className="flex-1 flex flex-row items-center gap-4">
                {/* Doughnut – left */}
                <div className="relative shrink-0" style={{ width: 130, height: 130 }}>
                    <ResponsiveContainer width="100%" height="100%">
                        <PieChart>
                            <defs>
                                {data.map(d => (
                                    <linearGradient key={d.gradId} id={d.gradId} x1="0%" y1="0%" x2="100%" y2="100%">
                                        <stop offset="0%" stopColor={d.c0} stopOpacity={1} />
                                        <stop offset="100%" stopColor={d.c1} stopOpacity={0.6} />
                                    </linearGradient>
                                ))}
                            </defs>
                            <Pie data={data} cx="50%" cy="50%" innerRadius={40} outerRadius={58}
                                dataKey="value" paddingAngle={3} stroke="none">
                                {data.map((d, i) => <Cell key={i} fill={`url(#${d.gradId})`} />)}
                            </Pie>
                        </PieChart>
                    </ResponsiveContainer>
                    <div className="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                        <span className="text-[22px] font-bold text-gray-900 dark:text-gray-100">{total}</span>
                        <span className="text-[10px] text-gray-400 dark:text-gray-500">{t('Total')}</span>
                    </div>
                </div>
                {/* Legend – right */}
                <div className="flex-1 flex flex-col justify-center gap-2.5">
                    {data.map((d, i) => (
                        <div key={i} className="flex items-center gap-2">
                            <span className="w-2.5 h-2.5 rounded-full shrink-0" style={{ background: d.c0 }} />
                            <div>
                                <p className="text-[12px] text-gray-600 dark:text-gray-400 leading-tight">{d.name}</p>
                                <p className="text-[13px] font-bold leading-tight" style={{ color: d.c0 }}>
                                    {total > 0 ? Math.round((d.value / total) * 100) : 0}%
                                </p>
                            </div>
                        </div>
                    ))}
                </div>
            </div>
        </div>
    );
}

// ─── Depreciation Methods Bars ───────────────────────────────────────────────
function DepreciationMethodsChart({ methods }: {
    methods: { label: string; count: number; color: string }[];
}) {
    const { t } = useTranslation();
    const total = methods.reduce((s, m) => s + m.count, 0);
    return (
        <div className="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-[18px] shadow-sm px-6 py-3 flex flex-col" style={{ height: 230 }}>
            <div className="text-[17px] font-semibold text-gray-900 dark:text-gray-100 mb-1">{t('Depreciation Methods')}</div>
            <div className="flex-1 flex flex-col justify-center gap-5">
                {methods.map((m, i) => {
                    const pct = total > 0 ? Math.round((m.count / total) * 100) : 0;
                    return (
                        <div key={i}>
                            <div className="flex items-center justify-between mb-1.5">
                                <span className="text-[13px] font-medium text-gray-700 dark:text-gray-300">{m.label}</span>
                                <div className="flex items-center gap-2">
                                    <span className="text-[12px] text-gray-400 dark:text-gray-500">{m.count} {t('assets')}</span>
                                    <span className="text-[13px] font-bold" style={{ color: m.color }}>{pct}%</span>
                                </div>
                            </div>
                            <div className="h-1.5 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden">
                                <div
                                    className="h-full rounded-full transition-all duration-700"
                                    style={{ width: `${pct}%`, background: m.color }}
                                />
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

interface DepreciationFilters {
    asset_name: string;
    asset_id: string;
    depreciation_method: string;
    status: string;
    date_range: string;
}

export default function Index() {
    const { t } = useTranslation();
    const { depreciations, auth, assets: assetsList, kpiStats, statusBreakdown, methodBreakdown, trendData } = usePage<AssetDepreciationIndexProps>().props;

    const methodCounts = useMemo(() => [
        { label: t('Straight Line'), count: methodBreakdown['straight_line'] ?? 0, color: '#11ce57' },
        { label: t('Declining Balance'), count: methodBreakdown['declining_balance'] ?? 0, color: '#3B82F6' },
        { label: t('Sum of Years'), count: methodBreakdown['sum_of_years'] ?? 0, color: '#ff9a52' },
    ], [methodBreakdown, t]);
    const urlParams = useMemo(() => new URLSearchParams(window.location.search), []);

    const [filters, setFilters] = useState<DepreciationFilters>({
        asset_name: urlParams.get('asset_name') || '',
        asset_id: urlParams.get('asset_id') || 'all',
        depreciation_method: urlParams.get('depreciation_method') || 'all',
        status: urlParams.get('status') || 'all',
        date_range: urlParams.get('date_range') || '',
    });
    const [pendingDateRange, setPendingDateRange] = useState(urlParams.get('date_range') || '');
    const [isInitialMount, setIsInitialMount] = useState(true);

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [viewMode, setViewMode] = useState<'list' | 'grid'>(urlParams.get('view') as 'list' | 'grid' || 'grid');

    const [modalState, setModalState] = useState<AssetDepreciationModalState>({
        isOpen: false,
        mode: '',
        data: null
    });

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'assets.asset-depreciation.destroy',
        defaultMessage: t('Are you sure you want to delete this depreciation record?')
    });

    const buildParams = (overrides: Partial<DepreciationFilters> = {}) => {
        const merged = { ...filters, ...overrides };
        const params: any = { per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode };
        if (merged.asset_name) params.asset_name = merged.asset_name;
        if (merged.asset_id !== 'all') params.asset_id = merged.asset_id;
        if (merged.depreciation_method !== 'all') params.depreciation_method = merged.depreciation_method;
        if (merged.status !== 'all') params.status = merged.status;
        if (merged.date_range) params.date_range = merged.date_range;
        return params;
    };

    const handleFilter = () => {
        const updated = { ...filters, date_range: pendingDateRange };
        setFilters(updated);
        const params: any = { per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode };
        if (updated.asset_name) params.asset_name = updated.asset_name;
        if (updated.asset_id !== 'all') params.asset_id = updated.asset_id;
        if (updated.depreciation_method !== 'all') params.depreciation_method = updated.depreciation_method;
        if (updated.status !== 'all') params.status = updated.status;
        if (updated.date_range) params.date_range = updated.date_range;
        router.get(route('assets.asset-depreciation.index'), params, { preserveState: true, replace: true });
    };

    useEffect(() => {
        if (isInitialMount) { setIsInitialMount(false); return; }
        router.get(route('assets.asset-depreciation.index'), buildParams(), { preserveState: true, replace: true });
    }, [filters.asset_id, filters.depreciation_method, filters.status]);

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('assets.asset-depreciation.index'), { ...buildParams(), sort: field, direction }, { preserveState: true, replace: true });
    };

    const clearFilters = () => {
        setFilters({ asset_name: '', asset_id: 'all', depreciation_method: 'all', status: 'all', date_range: '' });
        setPendingDateRange('');
        router.get(route('assets.asset-depreciation.index'), { per_page: perPage, view: viewMode });
    };

    const openModal = (mode: 'add' | 'edit' | 'view', data: AssetDepreciation | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    const tableColumns = [
        {
            key: 'asset.name',
            header: t('Asset'),
            render: (_: any, depreciation: AssetDepreciation) => (
                <div onClick={() => openModal('view', depreciation)} className="text-blue-600 dark:text-blue-300 cursor-pointer">{depreciation.asset?.name || '-'}</div>
            )
        },
        {
            key: 'depreciation_method',
            header: t('Method'),
            render: (_: any, depreciation: AssetDepreciation) => (
                <span className="capitalize">{depreciation.depreciation_method.replace(/_/g, ' ')}</span>
            )
        },
        {
            key: 'useful_life_years',
            header: t('Useful Life'),
            render: (_: any, depreciation: AssetDepreciation) => `${depreciation.useful_life_years} ${t('years')}`
        },
        {
            key: 'salvage_value',
            header: t('Salvage Value'),
            sortable: true,
            render: (_: any, depreciation: AssetDepreciation) => formatCurrency(depreciation.salvage_value || 0)
        },
        {
            key: 'annual_depreciation',
            header: t('Annual Depreciation'),
            sortable: true,
            render: (_: any, depreciation: AssetDepreciation) => formatCurrency(depreciation.annual_depreciation)
        },
        {
            key: 'accumulated_depreciation',
            header: t('Accumulated'),
            render: (_: any, depreciation: AssetDepreciation) => formatCurrency(depreciation.accumulated_depreciation || 0)
        },
        {
            key: 'book_value',
            header: t('Book Value'),
            sortable: true,
            render: (_: any, depreciation: AssetDepreciation) => formatCurrency(depreciation.book_value)
        },
        {
            key: 'depreciation_start_date',
            header: t('Start Date'),
            sortable: true,
            render: (_: any, depreciation: AssetDepreciation) => formatDate(depreciation.depreciation_start_date)
        },
        {
            key: 'is_fully_depreciated',
            header: t('Status'),
            render: (_: any, depreciation: AssetDepreciation) => (
                <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${depreciation.is_fully_depreciated ? 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400' : 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400'
                    }`}>
                    {depreciation.is_fully_depreciated ? t('Fully Depreciated') : t('Active')}
                </span>
            )
        },
        ...(auth.user?.permissions?.some((p: string) => ['view-asset-depreciation', 'edit-asset-depreciation', 'delete-asset-depreciation'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, depreciation: AssetDepreciation) => (
                <div className="flex gap-1">
                    {auth.user?.permissions?.includes('view-asset-depreciation') && (
                        <Tooltip key={`view-${depreciation.id}`} delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button variant="ghost" size="sm" onClick={() => openModal('view', depreciation)} className="h-8 w-8 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                    <Eye className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p>{t('View')}</p>
                            </TooltipContent>
                        </Tooltip>
                    )}
                    {auth.user?.permissions?.includes('edit-asset-depreciation') && (
                        <Tooltip key={`edit-${depreciation.id}`} delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button variant="ghost" size="sm" onClick={() => openModal('edit', depreciation)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                    <Edit className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p>{t('Edit')}</p>
                            </TooltipContent>
                        </Tooltip>
                    )}
                    {auth.user?.permissions?.includes('delete-asset-depreciation') && (
                        <Tooltip key={`delete-${depreciation.id}`} delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => openDeleteDialog(depreciation.id)}
                                    className="h-8 w-8 p-0 text-destructive hover:text-destructive"
                                >
                                    <Trash2 className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p>{t('Delete')}</p>
                            </TooltipContent>
                        </Tooltip>
                    )}
                </div>
            )
        }] : [])
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Assets'), url: route('assets.assets.index') },
                { label: t('Depreciation') }
            ]}
            pageTitle={t('Manage Depreciation')}
            pageActions={
                <TooltipProvider>
                    {auth.user?.permissions?.includes('create-asset-depreciation') && (
                        <Tooltip delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button size="sm" onClick={() => openModal('add')}>
                                    <Plus className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p>{t('Create')}</p>
                            </TooltipContent>
                        </Tooltip>
                    )}
                </TooltipProvider>
            }
        >
            <Head title={t('Depreciation')} />

            {/* ── Analytics Dashboard ── */}
            <div className="mb-3">
                {/* Row 1 – KPI Cards */}
                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-3 mb-3">
                    <KpiCard
                        icon={Package}
                        title={t('Total Assets')}
                        value={kpiStats.total}
                        sub={t('Registered depreciable assets')}
                        iconClass="text-green-600 dark:text-green-300 bg-green-100 dark:bg-green-950/40"
                    />
                    <KpiCard
                        icon={DollarSign}
                        title={t('Current Book Value')}
                        value={formatCurrency(kpiStats.totalBookValue)}
                        sub={t('Net remaining value')}
                        iconClass="text-blue-600 dark:text-blue-300 bg-blue-100 dark:bg-blue-950/40"
                    />
                    <KpiCard
                        icon={TrendingDown}
                        title={t('Annual Depreciation')}
                        value={formatCurrency(kpiStats.totalAnnual)}
                        sub={t('Current fiscal year')}
                        iconClass="text-yellow-600 dark:text-yellow-300 bg-yellow-100 dark:bg-yellow-950/40"
                    />
                    <KpiCard
                        icon={Calendar}
                        title={t('Average Useful Life')}
                        value={`${kpiStats.avgLife} yrs`}
                        sub={t('Across all active assets')}
                        iconClass="text-purple-600 dark:text-purple-300 bg-purple-100 dark:bg-purple-950/40"
                    />
                    <KpiCard
                        icon={AlertTriangle}
                        title={t('Fully Depreciated')}
                        value={kpiStats.fullyDep}
                        sub={t('Assets reaching end of life')}
                        iconClass="text-red-600 dark:text-red-300 bg-red-100 dark:bg-red-950/40"
                    />
                </div>

                {/* Row 2 – Charts */}
                <div className="grid grid-cols-1 xl:grid-cols-4 gap-6">
                    <div className="xl:col-span-2">
                        <DepreciationTrendChart data={trendData} />
                    </div>
                    <div className="xl:col-span-1">
                        <AssetsByStatusChart
                            total={kpiStats.total}
                            active={statusBreakdown.active}
                            partial={statusBreakdown.partial}
                            fullyDep={statusBreakdown.fully_dep}
                            disposed={statusBreakdown.disposed}
                        />
                    </div>
                    <div className="xl:col-span-1">
                        <DepreciationMethodsChart methods={methodCounts} />
                    </div>
                </div>
            </div>

            <Card className="shadow-sm">
                <CardContent className="p-4 border-b bg-gray-50/50 dark:bg-gray-800/50">
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="w-full sm:flex-1 sm:min-w-[180px] sm:max-w-xs">
                            <SearchInput
                                value={filters.asset_name}
                                onChange={(value) => setFilters({ ...filters, asset_name: value })}
                                onSearch={handleFilter}
                                placeholder={t('Search asset, Useful Life, Salvage Value...')}
                            />
                        </div>
                        <Select value={filters.asset_id} onValueChange={(value) => setFilters({ ...filters, asset_id: value })}>
                            <SelectTrigger className="w-full sm:w-40 text-sm font-normal">
                                <SelectValue placeholder={t('All Assets')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('All Assets')}</SelectItem>
                                {assetsList?.map((a) => (
                                    <SelectItem key={a.id} value={a.id.toString()}>{a.name}</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Select value={filters.depreciation_method} onValueChange={(value) => setFilters({ ...filters, depreciation_method: value })}>
                            <SelectTrigger className="w-full sm:w-40 text-sm font-normal">
                                <SelectValue placeholder={t('All Methods')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('All Methods')}</SelectItem>
                                <SelectItem value="straight_line">{t('Straight Line')}</SelectItem>
                                <SelectItem value="declining_balance">{t('Declining Balance')}</SelectItem>
                                <SelectItem value="sum_of_years">{t('Sum Of Years')}</SelectItem>
                            </SelectContent>
                        </Select>
                        <Select value={filters.status} onValueChange={(value) => setFilters({ ...filters, status: value })}>
                            <SelectTrigger className="w-full sm:w-36 text-sm font-normal">
                                <SelectValue placeholder={t('All Status')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('All Status')}</SelectItem>
                                <SelectItem value="active">{t('Active')}</SelectItem>
                                <SelectItem value="fully_depreciated">{t('Fully Depreciated')}</SelectItem>
                            </SelectContent>
                        </Select>
                        <div className="w-full sm:w-56">
                            <DateRangePicker
                                value={pendingDateRange}
                                onChange={(val) => setPendingDateRange(val)}
                                placeholder={t('Start date range')}
                            />
                        </div>
                        <TooltipProvider>
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={handleFilter}>
                                        <CheckCircle className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Apply')}</p></TooltipContent>
                            </Tooltip>
                            {pendingDateRange && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button size="sm" variant="outline" onClick={() => {
                                            setPendingDateRange('');
                                            setFilters(f => ({ ...f, date_range: '' }));
                                            router.get(route('assets.asset-depreciation.index'), buildParams({ date_range: '' }), { preserveState: true, replace: true });
                                        }}>
                                            <XCircle className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent><p>{t('Clear')}</p></TooltipContent>
                                </Tooltip>
                            )}
                        </TooltipProvider>
                        <div className="w-full sm:w-auto sm:ms-auto flex items-center gap-2">
                            <ListGridToggle
                                currentView={viewMode}
                                routeName="assets.asset-depreciation.index"
                                filters={buildParams()}
                            />
                            <PerPageSelector
                                routeName="assets.asset-depreciation.index"
                                filters={buildParams()}
                            />
                        </div>
                    </div>
                </CardContent>

                <CardContent className="p-0">
                    {viewMode === 'list' ? (
                        <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none w-full">
                            <div className="min-w-[800px]">
                                <DataTable
                                    data={depreciations.data || depreciations}
                                    columns={tableColumns}
                                    onSort={handleSort}
                                    sortKey={sortField}
                                    sortDirection={sortDirection as 'asc' | 'desc'}
                                    className="rounded-none"
                                    emptyState={
                                        <NoRecordsFound
                                            icon={TrendingDown}
                                            title={t('No depreciation records found')}
                                            description={t('Get started by creating your first depreciation record.')}
                                            hasFilters={!!(filters.asset_name || filters.asset_id !== 'all' || filters.depreciation_method !== 'all' || filters.status !== 'all' || filters.date_range)}
                                            onClearFilters={clearFilters}
                                            createPermission="create-asset-depreciation"
                                            onCreateClick={() => openModal('add')}
                                            createButtonText={t('Create Depreciation')}
                                            className="h-auto"
                                        />
                                    }
                                />
                            </div>
                        </div>
                    ) : (
                        <div className="p-3 bg-gradient-to-br from-gray-50/50 to-blue-50/30 dark:from-gray-900/50 dark:to-gray-800/30">
                            {(depreciations?.data || depreciations)?.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5 gap-5">
                                    {(depreciations?.data || depreciations)?.map((depreciation: AssetDepreciation) => (
                                        <Card key={depreciation.id} className="group hover:shadow-xl hover:-translate-y-1 transition-all duration-300 flex flex-col overflow-hidden shadow-md bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700">
                                            {/* Header */}
                                            <div className="relative bg-white dark:bg-gray-800 px-3 pt-3 pb-3 border-b border-gray-300 dark:border-gray-600">
                                                <div className="flex items-center gap-3">
                                                    <div className="flex-1 min-w-0">
                                                        <h3 onClick={() => openModal('view', depreciation)} className="font-semibold text-xs text-blue-600 dark:text-blue-300 truncate leading-tight cursor-pointer">{depreciation.asset?.name}</h3>
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Body */}
                                            <div className="px-3 py-3 flex-1 space-y-3.5 bg-gradient-to-b from-white to-gray-50/50 dark:from-gray-800 dark:to-gray-800/80">
                                                {/* Info Grid */}
                                                <div className="grid grid-cols-2 gap-2.5">
                                                    <div className="bg-white dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl px-3 py-2 shadow-sm hover:shadow-md transition-shadow">
                                                        <div className="flex items-center gap-1.5 mb-1">
                                                            <Calendar className="h-3 w-3 text-blue-500" />
                                                            <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{t('Start Date')}</p>
                                                        </div>
                                                        <p className="text-xs font-semibold text-gray-900 dark:text-gray-100">{formatDate(depreciation.depreciation_start_date)}</p>
                                                    </div>
                                                    <div className="bg-white dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl px-3 py-2 shadow-sm hover:shadow-md transition-shadow">
                                                        <div className="flex items-center gap-1.5 mb-1">
                                                            <TrendingUp className="h-3 w-3 text-purple-500" />
                                                            <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{t('Useful Life')}</p>
                                                        </div>
                                                        <p className="text-xs font-semibold text-gray-900 dark:text-gray-100">{depreciation.useful_life_years} {t('years')}</p>
                                                    </div>
                                                </div>

                                                <div className="grid grid-cols-2 gap-2.5">
                                                    <div className="bg-white dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl px-3 py-2 shadow-sm hover:shadow-md transition-shadow">
                                                        <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">{t('Method')}</p>
                                                        <p className="text-xs font-semibold text-gray-900 dark:text-gray-100 capitalize truncate">{depreciation.depreciation_method.replace(/_/g, ' ')}</p>
                                                    </div>
                                                    <div className="bg-white dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl px-3 py-2 shadow-sm hover:shadow-md transition-shadow">
                                                        <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">{t('Status')}</p>
                                                        <span className={`inline-flex items-center px-2 py-1 rounded-full text-[10px] font-semibold ${depreciation.is_fully_depreciated
                                                            ? 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400'
                                                            : 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400'
                                                            }`}>

                                                            {depreciation.is_fully_depreciated ? t('Fully Depreciated') : t('Active')}
                                                        </span>
                                                    </div>

                                                </div>

                                                {/* Financial Summary */}
                                                <div className="bg-gradient-to-br from-slate-50 to-slate-100/50 dark:from-gray-700 dark:to-gray-700/80 rounded-xl overflow-hidden border border-slate-200 dark:border-gray-600 shadow-sm">
                                                    <div className="flex items-center justify-between px-3 py-2.5 border-b border-slate-200 dark:border-gray-600">
                                                        <div className="flex items-center gap-1.5">
                                                            <DollarSign className="h-3.5 w-3.5 text-blue-600 dark:text-blue-300" />
                                                            <span className="text-[10px] font-bold text-gray-600 dark:text-gray-400 uppercase tracking-wide">{t('Salvage')}</span>
                                                        </div>
                                                        <span className="text-xs font-bold text-gray-800 dark:text-gray-200">{formatCurrency(depreciation.salvage_value || 0)}</span>
                                                    </div>
                                                    <div className="flex items-center justify-between px-3 py-2.5 border-b border-slate-200 dark:border-gray-600 bg-white/50 dark:bg-gray-600/30">
                                                        <div className="flex items-center gap-1.5">
                                                            <TrendingDown className="h-3.5 w-3.5 text-orange-600 dark:text-orange-300" />
                                                            <span className="text-[10px] font-bold text-gray-600 dark:text-gray-400 uppercase tracking-wide">{t('Annual')}</span>
                                                        </div>
                                                        <span className="text-xs font-bold text-orange-600 dark:text-orange-300">{formatCurrency(depreciation.annual_depreciation)}</span>
                                                    </div>
                                                    <div className="flex items-center justify-between px-3 py-2.5 border-b border-slate-200 dark:border-gray-600">
                                                        <div className="flex items-center gap-1.5">
                                                            <TrendingDown className="h-3.5 w-3.5 text-red-600 dark:text-red-300" />
                                                            <span className="text-[10px] font-bold text-gray-600 dark:text-gray-400 uppercase tracking-wide">{t('Accumulated')}</span>
                                                        </div>
                                                        <span className="text-xs font-bold text-red-600 dark:text-red-300">{formatCurrency(depreciation.accumulated_depreciation || 0)}</span>
                                                    </div>
                                                    <div className="flex items-center justify-between px-3 py-3 bg-gradient-to-r from-green-50 to-emerald-50 dark:from-green-900/30 dark:to-emerald-900/20">
                                                        <div className="flex items-center gap-1.5">
                                                            <DollarSign className="h-4 w-4 text-green-600 dark:text-green-300" />
                                                            <span className="text-[10px] font-bold text-green-700 dark:text-green-400 uppercase tracking-wide">{t('Book Value')}</span>
                                                        </div>
                                                        <span className="text-sm font-extrabold text-green-700 dark:text-green-400">{formatCurrency(depreciation.book_value)}</span>
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Actions Footer */}
                                            <div className="flex justify-end gap-0.5 p-3 border-t bg-gray-50/50 dark:bg-gray-800/50 dark:border-gray-700 flex-shrink-0 mt-auto">
                                                <TooltipProvider>
                                                    {auth.user?.permissions?.includes('view-asset-depreciation') && (
                                                        <Tooltip delayDuration={200}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openModal('view', depreciation)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                                                    <Eye className="h-3.5 w-3.5" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('View')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('edit-asset-depreciation') && (
                                                        <Tooltip delayDuration={200}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openModal('edit', depreciation)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                                                    <Edit className="h-3.5 w-3.5" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('delete-asset-depreciation') && (
                                                        <Tooltip delayDuration={200}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(depreciation.id)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-destructive hover:text-destructive">
                                                                    <Trash2 className="h-3.5 w-3.5" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                </TooltipProvider>
                                            </div>
                                        </Card>
                                    ))}
                                </div>
                            ) : (
                                <NoRecordsFound
                                    icon={TrendingDown}
                                    title={t('No depreciation records found')}
                                    description={t('Get started by creating your first depreciation record.')}
                                    hasFilters={!!(filters.asset_name || filters.asset_id !== 'all' || filters.depreciation_method !== 'all' || filters.status !== 'all' || filters.date_range)}
                                    onClearFilters={clearFilters}
                                    createPermission="create-asset-depreciation"
                                    onCreateClick={() => openModal('add')}
                                    createButtonText={t('Create Depreciation')}
                                />
                            )}
                        </div>
                    )}
                </CardContent>

                {depreciations.data && (
                    <CardContent className="px-4 py-2 border-t bg-gray-50/30 dark:bg-gray-800/30">
                        <Pagination
                            data={depreciations}
                            routeName="assets.asset-depreciation.index"
                            filters={{ ...filters, per_page: perPage, view: viewMode }}
                        />
                    </CardContent>
                )}
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <EditAssetDepreciation
                        depreciation={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
                {modalState.mode === 'view' && modalState.data && (
                    <ViewAssetDepreciation
                        depreciation={modalState.data}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Depreciation')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
