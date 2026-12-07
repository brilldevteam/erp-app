import { useState, useMemo } from 'react';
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
import { Plus, Edit, Trash2, Wrench, Eye, Calendar, DollarSign, User, Tag, CheckCircle2 } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { ListGridToggle } from '@/components/ui/list-grid-toggle';
import { FilterButton } from "@/components/ui/filter-button";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { formatDate, formatCurrency } from '@/utils/helpers';
import { DateRangePicker } from '@/components/ui/date-range-picker';

import Create from './Create';
import EditAssetMaintenance from './Edit';
import ViewAssetMaintenance from './View';
import NoRecordsFound from '@/components/no-records-found';
import { AssetMaintenance, AssetMaintenanceIndexProps, AssetMaintenanceModalState } from './types';

interface MaintenanceFilters {
    title: string;
    maintenance_type: string;
    status: string;
    priority: string;
    asset_id: string;
    date_range: string;
}

export default function Index() {
    const { t } = useTranslation();
    const { maintenances, auth, assets } = usePage<AssetMaintenanceIndexProps>().props;
    const urlParams = useMemo(() => new URLSearchParams(window.location.search), []);

    const [filters, setFilters] = useState<MaintenanceFilters>({
        title: urlParams.get('title') || '',
        maintenance_type: urlParams.get('maintenance_type') || 'all',
        status: urlParams.get('status') || 'all',
        priority: urlParams.get('priority') || 'all',
        asset_id: urlParams.get('asset_id') || 'all',
        date_range: urlParams.get('date_range') || '',
    });
    const [pendingDateRange, setPendingDateRange] = useState(urlParams.get('date_range') || '');

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [viewMode, setViewMode] = useState<'list' | 'grid'>(urlParams.get('view') as 'list' | 'grid' || 'list');
    const [showFilters, setShowFilters] = useState(false);

    const [modalState, setModalState] = useState<AssetMaintenanceModalState>({
        isOpen: false,
        mode: '',
        data: null
    });

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'assets.asset-maintenance.destroy',
        defaultMessage: t('Are you sure you want to delete this maintenance record?')
    });

    const handleFilter = () => {
        const updatedFilters = { ...filters, date_range: pendingDateRange };
        setFilters(updatedFilters);
        router.get(route('assets.asset-maintenance.index'), { ...updatedFilters, per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode }, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('assets.asset-maintenance.index'), { ...filters, per_page: perPage, sort: field, direction, view: viewMode }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({ title: '', maintenance_type: 'all', status: 'all', priority: 'all', asset_id: 'all', date_range: '' });
        setPendingDateRange('');
        router.get(route('assets.asset-maintenance.index'), { per_page: perPage, view: viewMode });
    };

    const openModal = (mode: 'add' | 'edit' | 'view', data: AssetMaintenance | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    const getStatusBadge = (status: string) => {
        const colors = {
            scheduled: 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400',
            in_progress: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400',
            completed: 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400',
            cancelled: 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400'
        };
        return colors[status as keyof typeof colors] || 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300';
    };

    const getPriorityBadge = (priority: string) => {
        const colors = {
            low: 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400',
            medium: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400',
            high: 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400',
            critical: 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400'
        };
        return colors[priority as keyof typeof colors] || 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300';
    };

    const tableColumns = [
        {
            key: 'title',
            header: t('Title'),
            sortable: true
        },
        {
            key: 'asset.name',
            header: t('Asset'),
            render: (_: any, maintenance: AssetMaintenance) => maintenance.asset?.name || '-'
        },
        {
            key: 'maintenance_type',
            header: t('Type'),
            render: (_: any, maintenance: AssetMaintenance) => (
                <span className="capitalize">{maintenance.maintenance_type}</span>
            )
        },
        {
            key: 'scheduled_date',
            header: t('Scheduled Date'),
            sortable: true,
            render: (_: any, maintenance: AssetMaintenance) => formatDate(maintenance.scheduled_date)
        },
        {
            key: 'cost',
            header: t('Cost'),
            sortable: true,
            render: (_: any, maintenance: AssetMaintenance) => maintenance.cost ? formatCurrency(maintenance.cost) : '-'
        },
        {
            key: 'status',
            header: t('Status'),
            render: (_: any, maintenance: AssetMaintenance) => (
                <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${getStatusBadge(maintenance.status)}`}>
                    {t(maintenance.status).replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase())}
                </span>
            )
        },
        {
            key: 'priority',
            header: t('Priority'),
            render: (_: any, maintenance: AssetMaintenance) => (
                <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${getPriorityBadge(maintenance.priority)}`}>
                    {t(maintenance.priority).charAt(0).toUpperCase() + t(maintenance.priority).slice(1)}
                </span>
            )
        },

        ...(auth.user?.permissions?.some((p: string) => ['view-asset-maintenance', 'edit-asset-maintenance', 'delete-asset-maintenance'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, maintenance: AssetMaintenance) => (
                <div className="flex gap-1">
                    {auth.user?.permissions?.includes('view-asset-maintenance') && (
                        <Tooltip key={`view-${maintenance.id}`} delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button variant="ghost" size="sm" onClick={() => openModal('view', maintenance)} className="h-8 w-8 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                    <Eye className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p>{t('View')}</p>
                            </TooltipContent>
                        </Tooltip>
                    )}
                    {auth.user?.permissions?.includes('edit-asset-maintenance') && (
                        <Tooltip key={`edit-${maintenance.id}`} delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button variant="ghost" size="sm" onClick={() => openModal('edit', maintenance)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                    <Edit className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p>{t('Edit')}</p>
                            </TooltipContent>
                        </Tooltip>
                    )}
                    {auth.user?.permissions?.includes('delete-asset-maintenance') && (
                        <Tooltip key={`delete-${maintenance.id}`} delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => openDeleteDialog(maintenance.id)}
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
                { label: t('Maintenance') }
            ]}
            pageTitle={t('Manage Maintenance')}
            pageActions={
                <TooltipProvider>
                    {auth.user?.permissions?.includes('create-asset-maintenance') && (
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
            <Head title={t('Maintenance')} />

            <Card className="shadow-sm">
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-gray-800/50">
                    <div className="flex flex-col gap-3 sm:gap-4">
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                            <div className="flex-1 min-w-0">
                                <SearchInput
                                    value={filters.title}
                                    onChange={(value) => setFilters({ ...filters, title: value })}
                                    onSearch={handleFilter}
                                    placeholder={t('Search maintenance, Cost...')}
                                    className="w-full"
                                />
                            </div>
                            <div className="flex items-center gap-2 flex-shrink-0">
                                <ListGridToggle
                                    currentView={viewMode}
                                    routeName="assets.asset-maintenance.index"
                                    filters={{ ...filters, per_page: perPage }}
                                />
                                <PerPageSelector
                                    routeName="assets.asset-maintenance.index"
                                    filters={{ ...filters, view: viewMode }}
                                    className="w-28 sm:w-32"
                                />
                                <div className="relative">
                                    <FilterButton
                                        showFilters={showFilters}
                                        onToggle={() => setShowFilters(!showFilters)}
                                    />
                                    {(() => {
                                        const activeFilters = [filters.maintenance_type !== 'all' ? filters.maintenance_type : '', filters.status !== 'all' ? filters.status : '', filters.priority !== 'all' ? filters.priority : '', filters.asset_id !== 'all' ? filters.asset_id : '', filters.date_range].filter(Boolean).length;
                                        return activeFilters > 0 && (
                                            <span className="absolute -top-2 -right-2 bg-primary text-primary-foreground text-xs rounded-full h-5 w-5 flex items-center justify-center font-medium">
                                                {activeFilters}
                                            </span>
                                        );
                                    })()}
                                </div>
                            </div>
                        </div>
                    </div>
                </CardContent>

                {showFilters && (
                    <CardContent className="p-3 sm:p-4 lg:p-6 bg-blue-50/30 dark:bg-blue-900/10 border-b">
                        <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3 sm:gap-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Asset')}</label>
                                <Select value={filters.asset_id} onValueChange={(value) => setFilters({ ...filters, asset_id: value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('All Assets')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Assets')}</SelectItem>
                                        {assets?.map((asset) => (
                                            <SelectItem key={asset.id} value={asset.id.toString()}>{asset.name}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Scheduled Date Range')}</label>
                                <DateRangePicker
                                    value={pendingDateRange}
                                    onChange={(val) => setPendingDateRange(val)}
                                    placeholder={t('Select date range')}
                                />
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Type')}</label>
                                <Select value={filters.maintenance_type} onValueChange={(value) => setFilters({ ...filters, maintenance_type: value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by type')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Types')}</SelectItem>
                                        <SelectItem value="preventive">{t('Preventive')}</SelectItem>
                                        <SelectItem value="corrective">{t('Corrective')}</SelectItem>
                                        <SelectItem value="emergency">{t('Emergency')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Status')}</label>
                                <Select value={filters.status} onValueChange={(value) => setFilters({ ...filters, status: value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by status')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Statuses')}</SelectItem>
                                        <SelectItem value="scheduled">{t('Scheduled')}</SelectItem>
                                        <SelectItem value="in_progress">{t('In Progress')}</SelectItem>
                                        <SelectItem value="completed">{t('Completed')}</SelectItem>
                                        <SelectItem value="cancelled">{t('Cancelled')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Priority')}</label>
                                <Select value={filters.priority} onValueChange={(value) => setFilters({ ...filters, priority: value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by priority')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Priorities')}</SelectItem>
                                        <SelectItem value="low">{t('Low')}</SelectItem>
                                        <SelectItem value="medium">{t('Medium')}</SelectItem>
                                        <SelectItem value="high">{t('High')}</SelectItem>
                                        <SelectItem value="critical">{t('Critical')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="flex flex-col sm:flex-row items-stretch sm:items-end gap-2">
                                <Button onClick={handleFilter} size="sm" className="w-full sm:w-auto">{t('Apply')}</Button>
                                <Button variant="outline" onClick={clearFilters} size="sm" className="w-full sm:w-auto">{t('Clear')}</Button>
                            </div>
                        </div>
                    </CardContent>
                )}

                <CardContent className="p-0">
                    {viewMode === 'list' ? (
                        <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none w-full">
                            <div className="min-w-[800px]">
                                <DataTable
                                    data={maintenances.data || maintenances}
                                    columns={tableColumns}
                                    onSort={handleSort}
                                    sortKey={sortField}
                                    sortDirection={sortDirection as 'asc' | 'desc'}
                                    className="rounded-none"
                                    emptyState={
                                        <NoRecordsFound
                                            icon={Wrench}
                                            title={t('No maintenance records found')}
                                            description={t('Get started by creating your first maintenance record.')}
                                            hasFilters={!!(filters.title)}
                                            onClearFilters={clearFilters}
                                            createPermission="create-asset-maintenance"
                                            onCreateClick={() => openModal('add')}
                                            createButtonText={t('Create Maintenance')}
                                            className="h-auto"
                                        />
                                    }
                                />
                            </div>
                        </div>
                    ) : (
                        <div className="overflow-auto max-h-[70vh] p-4 sm:p-6">
                            {(maintenances?.data || maintenances)?.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5 gap-4">
                                    {(maintenances?.data || maintenances)?.map((maintenance: AssetMaintenance) => {
                                        const typeConfig: Record<string, { color: string; bg: string }> = {
                                            preventive: { color: 'text-blue-600 dark:text-blue-300', bg: 'bg-blue-50 dark:bg-blue-950/40' },
                                            corrective: { color: 'text-orange-600 dark:text-orange-300', bg: 'bg-orange-50 dark:bg-orange-950/40' },
                                            emergency: { color: 'text-red-600 dark:text-red-300', bg: 'bg-red-50 dark:bg-red-950/40' },
                                        };
                                        const statusConfig: Record<string, { color: string; bg: string }> = {
                                            scheduled: { color: 'text-blue-700 dark:text-blue-400', bg: 'bg-blue-100 dark:bg-blue-900/30' },
                                            in_progress: { color: 'text-yellow-700 dark:text-yellow-400', bg: 'bg-yellow-100 dark:bg-yellow-900/30' },
                                            completed: { color: 'text-green-700 dark:text-green-400', bg: 'bg-green-100 dark:bg-green-900/30' },
                                            cancelled: { color: 'text-red-700 dark:text-red-400', bg: 'bg-red-100 dark:bg-red-900/30' },
                                        };
                                        const priorityConfig: Record<string, { color: string; bg: string }> = {
                                            low: { color: 'text-green-700 dark:text-green-400', bg: 'bg-green-100 dark:bg-green-900/30' },
                                            medium: { color: 'text-yellow-700 dark:text-yellow-400', bg: 'bg-yellow-100 dark:bg-yellow-900/30' },
                                            high: { color: 'text-red-700 dark:text-red-400', bg: 'bg-red-100 dark:bg-red-900/30' },
                                            critical: { color: 'text-red-800 dark:text-red-400', bg: 'bg-red-200 dark:bg-red-900/30' },
                                        };
                                        const type = typeConfig[maintenance.maintenance_type] ?? typeConfig.preventive;
                                        const statusCfg = statusConfig[maintenance.status] ?? statusConfig.scheduled;
                                        const priorityCfg = priorityConfig[maintenance.priority] ?? priorityConfig.low;
                                        return (
                                            <Card key={maintenance.id} className="p-0 hover:shadow-lg transition-all duration-200 overflow-hidden flex flex-col group border border-gray-200 dark:border-gray-700 rounded-xl">
                                                {/* Header */}
                                                <div className="px-4 pt-4 pb-3">
                                                    <h3 className="font-bold text-sm text-gray-900 dark:text-gray-100 truncate leading-tight">{maintenance.title}</h3>
                                                    <span className="inline-flex items-center mt-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">
                                                        {t(maintenance.maintenance_type.charAt(0).toUpperCase() + maintenance.maintenance_type.slice(1))}
                                                    </span>
                                                </div>

                                                {/* Divider */}
                                                <div className="mx-4 border-t border-gray-100 dark:border-gray-700" />

                                                {/* Body */}
                                                <div className="px-4 py-3 flex-1 space-y-2.5">
                                                    {/* Asset */}
                                                    <div className="flex items-center gap-2">
                                                        <Tag className="h-3.5 w-3.5 text-purple-500 flex-shrink-0" />
                                                        <div className="flex-1 flex justify-between items-center min-w-0">
                                                            <span className="text-[10px] text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wide">{t('Asset')}</span>
                                                            <span className="text-xs font-semibold text-gray-700 dark:text-gray-200 truncate ml-2">{maintenance.asset?.name || '-'}</span>
                                                        </div>
                                                    </div>

                                                    {/* Technician */}
                                                    <div className="flex items-center gap-2">
                                                        <User className="h-3.5 w-3.5 text-indigo-500 flex-shrink-0" />
                                                        <div className="flex-1 flex justify-between items-center min-w-0">
                                                            <span className="text-[10px] text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wide">{t('Technician')}</span>
                                                            <span className="text-xs font-semibold text-gray-700 dark:text-gray-200 truncate ml-2">{maintenance.technician_name || '-'}</span>
                                                        </div>
                                                    </div>

                                                    {/* Scheduled Date */}
                                                    <div className="flex items-center gap-2">
                                                        <Calendar className="h-3.5 w-3.5 text-blue-500 flex-shrink-0" />
                                                        <div className="flex-1 flex justify-between items-center min-w-0">
                                                            <span className="text-[10px] text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wide">{t('Scheduled')}</span>
                                                            <span className="text-xs font-semibold text-gray-700 dark:text-gray-200">{formatDate(maintenance.scheduled_date)}</span>
                                                        </div>
                                                    </div>

                                                    {/* Cost */}
                                                    <div className="flex items-center gap-2">
                                                        <DollarSign className="h-3.5 w-3.5 text-green-600 dark:text-green-300 flex-shrink-0" />
                                                        <div className="flex-1 flex justify-between items-center min-w-0">
                                                            <span className="text-[10px] text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wide">{t('Cost')}</span>
                                                            <span className="text-xs font-bold text-green-600 dark:text-green-300">{maintenance.cost ? formatCurrency(maintenance.cost) : '-'}</span>
                                                        </div>
                                                    </div>

                                                    {/* Completed Date */}
                                                    <div className="flex items-center gap-2">
                                                        <CheckCircle2 className="h-3.5 w-3.5 text-green-500 flex-shrink-0" />
                                                        <div className="flex-1 flex justify-between items-center min-w-0">
                                                            <span className="text-[10px] text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wide">{t('Completed')}</span>
                                                            <span className="text-xs font-semibold text-gray-700 dark:text-gray-200">{maintenance.completed_date ? formatDate(maintenance.completed_date) : '-'}</span>
                                                        </div>
                                                    </div>

                                                </div>

                                                {/* Status & Priority */}
                                                <div className="mx-4 mb-3 grid grid-cols-2 gap-2">
                                                    <div className="rounded-lg border border-gray-200 dark:border-gray-600 px-3 py-2">
                                                        <p className="text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wide font-medium mb-1">{t('Status')}</p>
                                                        <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${statusCfg.bg} ${statusCfg.color}`}>
                                                            {t(maintenance.status).replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase())}
                                                        </span>
                                                    </div>
                                                    <div className="rounded-lg border border-gray-200 dark:border-gray-600 px-3 py-2">
                                                        <p className="text-[10px] text-gray-500 dark:text-gray-400 uppercase tracking-wide font-medium mb-1">{t('Priority')}</p>
                                                        <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${priorityCfg.bg} ${priorityCfg.color}`}>
                                                            {t(maintenance.priority.charAt(0).toUpperCase() + maintenance.priority.slice(1))}
                                                        </span>
                                                    </div>
                                                </div>

                                                {/* Actions Footer */}
                                                <div className="flex justify-end gap-0.5 p-3 border-t bg-gray-50/50 dark:bg-gray-800/50 dark:border-gray-700 flex-shrink-0 mt-auto">
                                                    <TooltipProvider>
                                                        {auth.user?.permissions?.includes('view-asset-maintenance') && (
                                                            <Tooltip delayDuration={300}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openModal('view', maintenance)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                                                        <Eye className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('View')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {auth.user?.permissions?.includes('edit-asset-maintenance') && (
                                                            <Tooltip delayDuration={300}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openModal('edit', maintenance)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                                                        <Edit className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {auth.user?.permissions?.includes('delete-asset-maintenance') && (
                                                            <Tooltip delayDuration={300}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(maintenance.id)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-destructive hover:text-destructive">
                                                                        <Trash2 className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                    </TooltipProvider>
                                                </div>
                                            </Card>
                                        );
                                    })}
                                </div>
                            ) : (
                                <NoRecordsFound
                                    icon={Wrench}
                                    title={t('No maintenance records found')}
                                    description={t('Get started by creating your first maintenance record.')}
                                    hasFilters={!!(filters.title)}
                                    onClearFilters={clearFilters}
                                    createPermission="create-asset-maintenance"
                                    onCreateClick={() => openModal('add')}
                                    createButtonText={t('Create Maintenance')}
                                />
                            )}
                        </div>
                    )}
                </CardContent>

                {maintenances.data && (
                    <CardContent className="px-2 sm:px-4 py-2 border-t bg-gray-50/30 dark:bg-gray-800/30 overflow-x-auto">
                        <Pagination
                            data={maintenances}
                            routeName="assets.asset-maintenance.index"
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
                    <EditAssetMaintenance
                        maintenance={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
                {modalState.mode === 'view' && modalState.data && (
                    <ViewAssetMaintenance
                        maintenance={modalState.data}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Maintenance')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
