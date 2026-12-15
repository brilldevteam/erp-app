import { useState, useEffect } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { usePageButtons } from '@/hooks/usePageButtons';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit as EditIcon, Trash2, Eye, Package as PackageIcon, Download, FileImage, Calendar, MapPin, DollarSign, Hash, Layers, CheckCircle, Wrench, XCircle, Archive, Undo2 } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { ListGridToggle } from '@/components/ui/list-grid-toggle';
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import Create from './Create';
import EditAsset from './Edit';
import ViewAsset from './View';
import DisposeAsset from './Dispose';

import NoRecordsFound from '@/components/no-records-found';
import { Asset, AssetsIndexProps, AssetFilters, AssetModalState } from './types';
import { formatDate, formatTime, formatDateTime, formatCurrency, getImagePath } from '@/utils/helpers';

const DisposedBadge = ({ asset }: { asset: Asset }) => {
    const { t } = useTranslation();
    return (
        <span className="ms-1 inline-flex items-center whitespace-nowrap rounded-full bg-slate-200 px-2 py-0.5 text-[10px] font-semibold text-slate-700 dark:bg-white/10 dark:text-slate-300">
            {t(asset.active_disposal?.disposal_type === 'sold' ? 'Sold' : 'Scrapped')} {formatDate(asset.active_disposal!.disposal_date)}
        </span>
    );
};

export default function Index() {
    const { t } = useTranslation();
    const { assets, auth, categories, locations, summary } = usePage<AssetsIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<AssetFilters>({
        name: urlParams.get('name') || '',
        serial_code: urlParams.get('serial_code') || '',
        location_id: urlParams.get('location_id') || 'all',
        category_id: urlParams.get('category_id') || 'all',
        date_range: urlParams.get('date_range') || '',
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    // Default matches the server: newest purchase first.
    const [sortField, setSortField] = useState(urlParams.get('sort') || 'purchase_date');
    const [sortDirection, setSortDirection] = useState(urlParams.get('sort') ? (urlParams.get('direction') || 'asc') : 'desc');
    const [viewMode, setViewMode] = useState<'list' | 'grid'>(urlParams.get('view') as 'list' | 'grid' || 'grid');
    const [modalState, setModalState] = useState<AssetModalState>({
        isOpen: false,
        mode: '',
        data: null
    });
    const [undoAsset, setUndoAsset] = useState<Asset | null>(null);
    const [isInitialMount, setIsInitialMount] = useState(true);
    const [pendingDateRange, setPendingDateRange] = useState(urlParams.get('date_range') || '');

    const pageButtons = usePageButtons('videoHubBtn', { addonModule: 'Assets', fallbackName: 'Assets', subModuleKeyword: '' });
    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Assets', settingKey: 'GoogleDrive Assets' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Assets', settingKey: 'OneDrive Assets' });
    const dropboxBtn = usePageButtons('dropboxBtn', { module: 'Assets', settingKey: 'Dropbox Assets' });
    const boxBtn = usePageButtons('boxBtn', { module: 'Assets', settingKey: 'Box Assets' });
    const spreadsheetButtons = usePageButtons('spreadsheetBtn', { module: 'Assets' });

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'assets.assets.destroy',
        defaultMessage: t('Are you sure you want to delete this asset?')
    });

    const buildParams = (overrides: Partial<AssetFilters> = {}) => {
        const merged = { ...filters, ...overrides };
        const params: any = { per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode };
        if (merged.name) params.name = merged.name;
        if (merged.category_id !== 'all') params.category_id = merged.category_id;
        if (merged.location_id !== 'all') params.location_id = merged.location_id;
        if (merged.date_range) params.date_range = merged.date_range;
        return params;
    };

    const handleFilter = () => {
        const updatedFilters = { ...filters, date_range: pendingDateRange };
        setFilters(updatedFilters);
        const params: any = { per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode };
        if (updatedFilters.name) params.name = updatedFilters.name;
        if (updatedFilters.category_id !== 'all') params.category_id = updatedFilters.category_id;
        if (updatedFilters.location_id !== 'all') params.location_id = updatedFilters.location_id;
        if (updatedFilters.date_range) params.date_range = updatedFilters.date_range;
        router.get(route('assets.assets.index'), params, { preserveState: true, replace: true });
    };

    useEffect(() => {
        if (isInitialMount) {
            setIsInitialMount(false);
            return;
        }
        router.get(route('assets.assets.index'), buildParams(), { preserveState: true, replace: true });
    }, [filters.category_id, filters.location_id]);

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('assets.assets.index'), { ...buildParams(), sort: field, direction }, { preserveState: true, replace: true });
    };

    const clearFilters = () => {
        const cleared: AssetFilters = { name: '', serial_code: '', location_id: 'all', category_id: 'all', date_range: '' };
        setFilters(cleared);
        router.get(route('assets.assets.index'), { per_page: perPage, view: viewMode });
    };

    const activeFilterCount = [
        filters.category_id !== 'all' ? 1 : 0,
        filters.location_id !== 'all' ? 1 : 0,
        filters.date_range ? 1 : 0,
    ].reduce((a, b) => a + b, 0);

    const openModal = (mode: 'add' | 'edit' | 'view' | 'dispose', data: Asset | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };



    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    const tableColumns = [
        {
            key: 'image',
            header: t('Image'),
            render: (value: string, asset: Asset) => (
                <div className="w-10 h-10 rounded-lg overflow-hidden bg-gray-100 dark:bg-gray-700 border flex items-center justify-center cursor-pointer" onClick={() => openModal('view', asset)}>
                    {value ? (
                        <img
                            src={getImagePath(value)}
                            alt="Asset"
                            className="w-full h-full object-cover hover:opacity-80 transition-opacity"
                        />
                    ) : (
                        <FileImage className="w-5 h-5 text-gray-400" />
                    )}
                </div>
            )
        },
        {
            key: 'name',
            header: t('Name'),
            sortable: true,
            render: (value: string, asset: Asset) => (
                <div onClick={() => openModal('view', asset)} className="text-blue-600 dark:text-blue-300 cursor-pointer">
                    {value}
                    {asset.active_disposal && <DisposedBadge asset={asset} />}
                </div>
            )
        },
        {
            key: 'category.name',
            header: t('Category Name'),
            sortable: true,
            render: (value: any, row: any) => row.category?.name || '-'
        },
        {
            key: 'purchase_date',
            header: t('Purchase Date'),
            sortable: true,
            render: (value: string) => value ? formatDate(value) : '-'
        },
        {
            key: 'serial_code',
            header: t('Serial Code'),
            sortable: true
        },
        {
            key: 'quantity',
            header: t('Quantity'),
            sortable: true,
            render: (value: number) => value || '-'
        },
        {
            key: 'unit_price',
            header: t('Unit Price'),
            sortable: true,
            render: (value: number) => value ? formatCurrency(value) : '-'
        },
        {
            key: 'purchase_cost',
            header: t('Purchase Cost'),
            sortable: true,
            render: (value: number) => value ? formatCurrency(value) : '-'
        },
        {
            key: 'location',
            header: t('Location'),
            sortable: false,
            render: (_: any, asset: Asset) => asset.location?.name || '-'
        },
        ...(auth.user?.permissions?.some((p: string) => ['edit-assets', 'delete-assets', 'view-assets', 'dispose-assets', 'undo-asset-disposal'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, asset: Asset) => (
                <div className="flex gap-1">
                    <TooltipProvider>
                        {auth.user?.permissions?.includes('view-assets') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openModal('view', asset)} className="h-8 w-8 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                        <Eye className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('View')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('edit-assets') && !asset.active_disposal && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openModal('edit', asset)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                        <EditIcon className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Edit')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}

                        {auth.user?.permissions?.includes('dispose-assets') && !asset.active_disposal && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openModal('dispose', asset)} aria-label={t('Dispose Asset')} className="h-8 w-8 p-0 text-amber-600 dark:text-amber-300 hover:text-amber-700 dark:hover:text-amber-300">
                                        <Archive className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Dispose Asset')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('undo-asset-disposal') && asset.active_disposal && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => setUndoAsset(asset)} aria-label={t('Undo Disposal')} className="h-8 w-8 p-0 text-amber-600 dark:text-amber-300 hover:text-amber-700 dark:hover:text-amber-300">
                                        <Undo2 className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Undo Disposal')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('delete-assets') && !asset.active_disposal && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openDeleteDialog(asset.id)}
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
                    </TooltipProvider>
                </div>
            )
        }] : [])
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Assets')}
            ]}
            pageTitle={t('Manage Assets')}
            pageActions={
                <div className="flex items-center gap-2">
                    {spreadsheetButtons.map((button) => (
                        <div key={button.id}>{button.component}</div>
                    ))}
                    {googleDriveButtons.map((button) => (
                        <div key={button.id}>{button.component}</div>
                    ))}
                    {oneDriveButtons.map((button) => (
                        <div key={button.id}>{button.component}</div>
                    ))}
                    {dropboxBtn.map((button) => (
                        <div key={button.id}>{button.component}</div>
                    ))}
                    {boxBtn.map((button) => (
                        <div key={button.id}>{button.component}</div>
                    ))}
                    {pageButtons.map((button) => (
                        <div key={button.id}>{button.component}</div>
                    ))}
                    <TooltipProvider>
                        {auth.user?.permissions?.includes('create-assets') && (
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
                </div>
            }
        >
            <Head title={t('Assets')} />

            {/* Counter Cards */}
            <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 mb-5">
                <Card className="border shadow-sm">
                    <CardContent className="p-3.5 flex items-center gap-3">
                        <div className="p-2.5 bg-blue-50 dark:bg-blue-900/30 rounded-xl shrink-0">
                            <Layers className="h-5 w-5 text-blue-600 dark:text-blue-400" />
                        </div>
                        <div className="min-w-0">
                            <p className="text-xs text-gray-500 dark:text-gray-400 font-medium truncate">{t('Total Assets')}</p>
                            <p className="text-base font-bold text-gray-800 dark:text-gray-100">{summary?.totalAssets ?? 0}</p>
                        </div>
                    </CardContent>
                </Card>
                <Card className="border shadow-sm">
                    <CardContent className="p-3.5 flex items-center gap-3">
                        <div className="p-2.5 bg-emerald-50 dark:bg-emerald-900/30 rounded-xl shrink-0">
                            <CheckCircle className="h-5 w-5 text-emerald-600 dark:text-emerald-400" />
                        </div>
                        <div className="min-w-0">
                            <p className="text-xs text-gray-500 dark:text-gray-400 font-medium truncate">{t('Available Assets')}</p>
                            <p className="text-base font-bold text-gray-800 dark:text-gray-100">{summary?.availableAssets ?? 0}</p>
                        </div>
                    </CardContent>
                </Card>
                <Card className="border shadow-sm">
                    <CardContent className="p-3.5 flex items-center gap-3">
                        <div className="p-2.5 bg-amber-50 dark:bg-amber-900/30 rounded-xl shrink-0">
                            <Wrench className="h-5 w-5 text-amber-600 dark:text-amber-400" />
                        </div>
                        <div className="min-w-0">
                            <p className="text-xs text-gray-500 dark:text-gray-400 font-medium truncate">{t('Under Maintenance')}</p>
                            <p className="text-base font-bold text-gray-800 dark:text-gray-100">{summary?.underMaintenance ?? 0}</p>
                        </div>
                    </CardContent>
                </Card>
                <Card className="border shadow-sm">
                    <CardContent className="p-3.5 flex items-center gap-3">
                        <div className="p-2.5 bg-purple-50 dark:bg-purple-900/30 rounded-xl shrink-0">
                            <DollarSign className="h-5 w-5 text-purple-600 dark:text-purple-400" />
                        </div>
                        <div className="min-w-0">
                            <p className="text-xs text-gray-500 dark:text-gray-400 font-medium truncate">{t('Total Purchase Cost')}</p>
                            <p className="text-base font-bold text-gray-800 dark:text-gray-100 truncate">{formatCurrency(summary?.totalPurchaseCost ?? 0)}</p>
                        </div>
                    </CardContent>
                </Card>
            </div>

            {/* Main Content Card */}
            <Card className="shadow-sm">
                {/* Search & Controls Header */}
                <CardContent className="p-4 border-b bg-gray-50/50 dark:bg-gray-800/50">
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="w-full sm:flex-1 sm:min-w-[180px] sm:max-w-xs">
                            <SearchInput
                                value={filters.name}
                                onChange={(value) => setFilters({...filters, name: value})}
                                onSearch={handleFilter}
                                placeholder={t('Search Assets, Quantity, Unit Price...')}
                            />
                        </div>
                        <Select value={filters.category_id} onValueChange={(value) => setFilters({...filters, category_id: value})}>
                            <SelectTrigger className="w-full sm:w-40 text-sm font-normal">
                                <SelectValue placeholder={t('All Categories')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('All Categories')}</SelectItem>
                                {categories?.map((category: any) => (
                                    <SelectItem key={category.id} value={category.id.toString()}>{category.name}</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Select value={filters.location_id} onValueChange={(value) => setFilters({...filters, location_id: value})}>
                            <SelectTrigger className="w-full sm:w-40 text-sm font-normal">
                                <SelectValue placeholder={t('All Locations')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('All Locations')}</SelectItem>
                                {locations?.map((location: any) => (
                                    <SelectItem key={location.id} value={location.id.toString()}>{location.name}</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <div className="w-full sm:w-56">
                            <DateRangePicker
                                value={pendingDateRange}
                                onChange={(val) => setPendingDateRange(val)}
                                placeholder={t('Purchase date range')}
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
                            {filters.date_range && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button size="sm" variant="outline" onClick={() => {
                                            setPendingDateRange('');
                                            setFilters(f => ({ ...f, date_range: '' }));
                                            const params: any = { per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode };
                                            if (filters.name) params.name = filters.name;
                                            if (filters.category_id !== 'all') params.category_id = filters.category_id;
                                            if (filters.location_id !== 'all') params.location_id = filters.location_id;
                                            router.get(route('assets.assets.index'), params, { preserveState: true, replace: true });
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
                                routeName="assets.assets.index"
                                filters={buildParams()}
                            />
                            <PerPageSelector
                                routeName="assets.assets.index"
                                filters={buildParams()}
                            />
                        </div>
                    </div>
                </CardContent>

                {/* Table Content */}
                <CardContent className="p-0">
                    {viewMode === 'list' ? (
                        <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none w-full">
                            <div className="min-w-[800px]">
                            <DataTable
                                data={assets?.data || []}
                                columns={tableColumns}
                                onSort={handleSort}
                                sortKey={sortField}
                                sortDirection={sortDirection as 'asc' | 'desc'}
                                className="rounded-none"
                                emptyState={
                                    <NoRecordsFound
                                        icon={PackageIcon}
                                        title={t('No Assets found')}
                                        description={t('Get started by creating your first Asset.')}
                                        hasFilters={!!(filters.name || (filters.category_id !== 'all' && filters.category_id) || (filters.location_id !== 'all' && filters.location_id) || filters.date_range)}
                                        onClearFilters={clearFilters}
                                        createPermission="create-assets"
                                        onCreateClick={() => openModal('add')}
                                        createButtonText={t('Create Asset')}
                                        className="h-auto"
                                    />
                                }
                            />
                            </div>
                        </div>
                    ) : (
                        <div className="p-6 bg-gradient-to-br from-gray-50/50 to-blue-50/30 dark:from-gray-900/50 dark:to-blue-900/10">
                            {assets?.data?.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 2xl:grid-cols-5 gap-5">
                                    {assets?.data?.map((asset) => (
                                        <Card key={asset.id} className="group hover:shadow-xl hover:-translate-y-1 transition-all duration-300 flex flex-col overflow-hidden shadow-md bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700">
                                            {/* Header */}
                                            <div className="relative bg-white dark:bg-gray-800 px-3 pt-3 pb-3 border-b border-gray-300 dark:border-gray-600">
                                                <div className="flex items-center gap-3">
                                                    <div className="w-12 h-12 rounded-lg overflow-hidden bg-gray-100 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 shadow-sm flex-shrink-0 cursor-pointer" onClick={() => openModal('view', asset)}>
                                                        {asset.image ? (
                                                            <img src={getImagePath(asset.image)} alt={asset.name} className="w-full h-full object-cover hover:opacity-80 transition-opacity" />
                                                        ) : (
                                                            <div className="w-full h-full flex items-center justify-center bg-gradient-to-br from-gray-100 to-gray-200 dark:from-gray-700 dark:to-gray-600">
                                                                <FileImage className="w-6 h-6 text-gray-400" />
                                                            </div>
                                                        )}
                                                    </div>
                                                    <div className="min-w-0 flex-1">
                                                        <h3 onClick={() => openModal('view', asset)} className="font-semibold text-sm text-blue-600 dark:text-blue-400 truncate leading-tight mb-1 cursor-pointer">{asset.name}</h3>
                                                        <span className="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-primary/10 text-primary truncate max-w-full">
                                                            {asset.category?.name || t('Uncategorized')}
                                                        </span>
                                                        {asset.active_disposal && <DisposedBadge asset={asset} />}
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Body */}
                                            <div className="px-3 py-3 flex-1 space-y-3.5 bg-gradient-to-b from-white to-gray-50/50 dark:from-gray-800 dark:to-gray-800/80">
                                                {/* Info Grid */}
                                                <div className="grid grid-cols-2 gap-2.5">
                                                    <div className="bg-white dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl px-3 py-2.5 shadow-sm hover:shadow-md transition-shadow">
                                                        <div className="flex items-center gap-1.5 mb-1">
                                                            <Hash className="h-3 w-3 text-blue-500 dark:text-blue-400" />
                                                            <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{t('Serial Code')}</p>
                                                        </div>
                                                        <p className="text-xs font-semibold text-gray-900 dark:text-gray-100 truncate">{asset.serial_code || '-'}</p>
                                                    </div>
                                                    <div className="bg-white dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl px-3 py-2.5 shadow-sm hover:shadow-md transition-shadow">
                                                        <div className="flex items-center gap-1.5 mb-1">
                                                            <Calendar className="h-3 w-3 text-purple-500 dark:text-purple-400" />
                                                            <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{t('Purchase Date')}</p>
                                                        </div>
                                                        <p className="text-xs font-semibold text-gray-900 dark:text-gray-100">{asset.purchase_date ? formatDate(asset.purchase_date) : '-'}</p>
                                                    </div>
                                                </div>

                                                <div className="bg-white dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl px-3 py-2.5 shadow-sm hover:shadow-md transition-shadow">
                                                    <div className="flex items-center gap-1.5 mb-1">
                                                        <MapPin className="h-3 w-3 text-red-500 dark:text-red-400" />
                                                        <p className="text-[9px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{t('Location')}</p>
                                                    </div>
                                                    <p className="text-xs font-semibold text-gray-900 dark:text-gray-100 truncate">{asset.location?.name || '-'}</p>
                                                </div>

                                                {/* Financial Summary */}
                                                <div className="bg-gradient-to-br from-slate-50 to-slate-100/50 dark:from-gray-700 dark:to-gray-700/50 rounded-xl overflow-hidden border border-slate-200 dark:border-gray-600 shadow-sm">
                                                    <div className="flex items-center justify-between px-3 py-2.5 border-b border-slate-200 dark:border-gray-600">
                                                        <div className="flex items-center gap-1.5">
                                                            <DollarSign className="h-3.5 w-3.5 text-blue-600 dark:text-blue-400" />
                                                            <span className="text-[10px] font-bold text-gray-600 dark:text-gray-300 uppercase tracking-wide">{t('Unit Price')}</span>
                                                        </div>
                                                        <span className="text-xs font-bold text-gray-800 dark:text-gray-100">{asset.unit_price ? formatCurrency(asset.unit_price) : '-'}</span>
                                                    </div>
                                                    <div className="flex items-center justify-between px-3 py-2.5 border-b border-slate-200 dark:border-gray-600 bg-white/50 dark:bg-gray-600/30">
                                                        <div className="flex items-center gap-1.5">
                                                            <Hash className="h-3.5 w-3.5 text-orange-600 dark:text-orange-400" />
                                                            <span className="text-[10px] font-bold text-gray-600 dark:text-gray-300 uppercase tracking-wide">{t('Quantity')}</span>
                                                        </div>
                                                        <span className="text-xs font-bold text-orange-600 dark:text-orange-400">{asset.quantity || '-'}</span>
                                                    </div>
                                                    <div className="flex items-center justify-between px-3 py-3 bg-gradient-to-r from-green-50 to-emerald-50 dark:from-green-900/30 dark:to-emerald-900/30">
                                                        <div className="flex items-center gap-1.5">
                                                            <DollarSign className="h-4 w-4 text-green-600 dark:text-green-400" />
                                                            <span className="text-[10px] font-bold text-green-700 dark:text-green-400 uppercase tracking-wide">{t('Purchase Cost')}</span>
                                                        </div>
                                                        <span className="text-sm font-extrabold text-green-700 dark:text-green-400">{asset.purchase_cost ? formatCurrency(asset.purchase_cost) : '-'}</span>
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Actions Footer */}
                                            <div className="flex justify-end gap-0.5 p-3 border-t bg-gray-50/50 dark:bg-gray-800/50 dark:border-gray-700 flex-shrink-0 mt-auto">
                                                <TooltipProvider>
                                                    {auth.user?.permissions?.includes('view-assets') && (
                                                        <Tooltip delayDuration={200}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openModal('view', asset)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                                                    <Eye className="h-3.5 w-3.5" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent>
                                                                <p>{t('View')}</p>
                                                            </TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('edit-assets') && !asset.active_disposal && (
                                                        <Tooltip delayDuration={200}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openModal('edit', asset)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                                                    <EditIcon className="h-3.5 w-3.5" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent>
                                                                <p>{t('Edit')}</p>
                                                            </TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('dispose-assets') && !asset.active_disposal && (
                                                        <Tooltip delayDuration={200}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openModal('dispose', asset)} aria-label={t('Dispose Asset')} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-amber-600 dark:text-amber-300 hover:text-amber-700 dark:hover:text-amber-300">
                                                                    <Archive className="h-3.5 w-3.5" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent>
                                                                <p>{t('Dispose Asset')}</p>
                                                            </TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('undo-asset-disposal') && asset.active_disposal && (
                                                        <Tooltip delayDuration={200}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => setUndoAsset(asset)} aria-label={t('Undo Disposal')} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-amber-600 dark:text-amber-300 hover:text-amber-700 dark:hover:text-amber-300">
                                                                    <Undo2 className="h-3.5 w-3.5" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent>
                                                                <p>{t('Undo Disposal')}</p>
                                                            </TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('delete-assets') && !asset.active_disposal && (
                                                        <Tooltip delayDuration={200}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(asset.id)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-destructive hover:text-destructive">
                                                                    <Trash2 className="h-3.5 w-3.5" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent>
                                                                <p>{t('Delete')}</p>
                                                            </TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                </TooltipProvider>
                                            </div>
                                        </Card>
                                    ))}
                                </div>
                            ) : (
                                <NoRecordsFound
                                    icon={PackageIcon}
                                    title={t('No Assets found')}
                                    description={t('Get started by creating your first Asset.')}
                                    hasFilters={!!(filters.name || (filters.category_id !== 'all' && filters.category_id) || (filters.location_id !== 'all' && filters.location_id) || filters.date_range)}
                                    onClearFilters={clearFilters}
                                    createPermission="create-assets"
                                    onCreateClick={() => openModal('add')}
                                    createButtonText={t('Create Asset')}
                                />
                            )}
                        </div>
                    )}
                </CardContent>

                {/* Pagination Footer */}
                <CardContent className="px-4 py-2 border-t bg-gray-50/30 dark:bg-gray-800/30">
                    <Pagination
                        data={assets || { data: [], links: [], meta: {} }}
                        routeName="assets.assets.index"
                        filters={buildParams()}
                    />
                </CardContent>
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <EditAsset
                        asset={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
                {modalState.mode === 'view' && modalState.data && (
                    <ViewAsset
                        asset={modalState.data}
                    />
                )}
                {modalState.mode === 'dispose' && modalState.data && (
                    <DisposeAsset asset={modalState.data} onSuccess={closeModal} />
                )}

            </Dialog>

            <ConfirmationDialog
                open={!!undoAsset}
                onOpenChange={() => setUndoAsset(null)}
                title={t('Undo Disposal')}
                message={`${undoAsset?.name || ''}: ${t('The asset goes back into use and into the asset reports. If you posted a gain or loss journal, reverse it too.')}`}
                confirmText={t('Undo Disposal')}
                onConfirm={() => {
                    if (undoAsset) router.delete(route('assets.assets.undo-disposal', undoAsset.id), { preserveScroll: true });
                    setUndoAsset(null);
                }}
            />



            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Asset')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
