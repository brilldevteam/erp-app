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
import { Plus, Edit, Trash2, MapPin, Eye, Building2, Layers, DoorOpen, Warehouse, MapPinned } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { ListGridToggle } from '@/components/ui/list-grid-toggle';
import { FilterButton } from "@/components/ui/filter-button";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

import Create from './Create';
import EditAssetLocation from './Edit';
import ViewAssetLocation from './View';
import NoRecordsFound from '@/components/no-records-found';
import { AssetLocation, AssetLocationsIndexProps, AssetLocationModalState } from './types';

interface AssetLocationFilters {
    name: string;
    type: string;
    is_active: string;
}

export default function Index() {
    const { t } = useTranslation();
    const { assetLocations, auth } = usePage<AssetLocationsIndexProps>().props;
    const urlParams = useMemo(() => new URLSearchParams(window.location.search), []);

    const [filters, setFilters] = useState<AssetLocationFilters>({
        name: urlParams.get('name') || '',
        type: urlParams.get('type') || 'all',
        is_active: urlParams.get('is_active') || 'all'
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [viewMode, setViewMode] = useState<'list' | 'grid'>(urlParams.get('view') as 'list' | 'grid' || 'list');
    const [showFilters, setShowFilters] = useState(false);

    const [modalState, setModalState] = useState<AssetLocationModalState>({
        isOpen: false,
        mode: '',
        data: null
    });

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'assets.asset-locations.destroy',
        defaultMessage: t('Are you sure you want to delete this Location?')
    });

    const handleFilter = () => {
        router.get(route('assets.asset-locations.index'), { ...filters, per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode }, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('assets.asset-locations.index'), { ...filters, per_page: perPage, sort: field, direction, view: viewMode }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({ name: '', type: 'all', is_active: 'all' });
        router.get(route('assets.asset-locations.index'), { per_page: perPage, view: viewMode });
    };

    const openModal = (mode: 'add' | 'edit' | 'view', data: AssetLocation | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    const tableColumns = [
        {
            key: 'name',
            header: t('Name'),
            sortable: true
        },
        {
            key: 'code',
            header: t('Code'),
            sortable: false
        },
        {
            key: 'type',
            header: t('Type'),
            sortable: true,
            render: (_: any, location: AssetLocation) => (
                <span className="capitalize">{location.type}</span>
            )
        },
        {
            key: 'parent',
            header: t('Parent Location'),
            render: (_: any, location: AssetLocation) => (
                <span>{(location as any).parent?.name || '-'}</span>
            )
        },
        {
            key: 'is_active',
            header: t('Status'),
            render: (_: any, location: AssetLocation) => (
                <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${location.is_active ? 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300' : 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300'
                    }`}>
                    {location.is_active ? t('Active') : t('Inactive')}
                </span>
            )
        },
        ...(auth.user?.permissions?.some((p: string) => ['view-asset-locations', 'edit-asset-locations', 'delete-asset-locations'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, location: AssetLocation) => (
                <div className="flex gap-1">
                    {auth.user?.permissions?.includes('view-asset-locations') && (
                        <Tooltip key={`view-${location.id}`} delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button variant="ghost" size="sm" onClick={() => openModal('view', location)} className="h-8 w-8 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                    <Eye className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p>{t('View')}</p>
                            </TooltipContent>
                        </Tooltip>
                    )}
                    {auth.user?.permissions?.includes('edit-asset-locations') && (
                        <Tooltip key={`edit-${location.id}`} delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button variant="ghost" size="sm" onClick={() => openModal('edit', location)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                    <Edit className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p>{t('Edit')}</p>
                            </TooltipContent>
                        </Tooltip>
                    )}
                    {auth.user?.permissions?.includes('delete-asset-locations') && (
                        <Tooltip key={`delete-${location.id}`} delayDuration={0}>
                            <TooltipTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => openDeleteDialog(location.id)}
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
                { label: t('Locations') }
            ]}
            pageTitle={t('Manage Locations')}
            pageActions={
                <TooltipProvider>
                    {auth.user?.permissions?.includes('create-asset-locations') && (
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
            <Head title={t('Locations')} />

            <Card className="shadow-sm">
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-gray-800/50">
                    <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                        <div className="flex-1 min-w-0">
                            <SearchInput
                                value={filters.name}
                                onChange={(value) => setFilters({ ...filters, name: value })}
                                onSearch={handleFilter}
                                placeholder={t('Search locations, Parent Location...')}
                                className="w-full"
                            />
                        </div>
                        <div className="flex items-center gap-2 flex-shrink-0">
                            <ListGridToggle
                                currentView={viewMode}
                                routeName="assets.asset-locations.index"
                                filters={{ ...filters, per_page: perPage }}
                            />
                            <PerPageSelector
                                routeName="assets.asset-locations.index"
                                filters={{ ...filters, view: viewMode }}
                                className="w-28 sm:w-32"
                            />
                            <div className="relative">
                                <FilterButton
                                    showFilters={showFilters}
                                    onToggle={() => setShowFilters(!showFilters)}
                                />
                                {(() => {
                                    const activeFilters = [filters.type !== 'all' ? filters.type : '', filters.is_active !== 'all' ? filters.is_active : ''].filter(Boolean).length;
                                    return activeFilters > 0 && (
                                        <span className="absolute -top-2 -right-2 bg-primary text-primary-foreground text-xs rounded-full h-5 w-5 flex items-center justify-center font-medium">
                                            {activeFilters}
                                        </span>
                                    );
                                })()}
                            </div>
                        </div>
                    </div>
                </CardContent>

                {showFilters && (
                    <CardContent className="p-3 sm:p-4 lg:p-6 bg-blue-50/30 dark:bg-blue-900/10 border-b">
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Type')}</label>
                                <Select value={filters.type} onValueChange={(value) => setFilters({ ...filters, type: value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by type')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Types')}</SelectItem>
                                        <SelectItem value="building">{t('Building')}</SelectItem>
                                        <SelectItem value="floor">{t('Floor')}</SelectItem>
                                        <SelectItem value="room">{t('Room')}</SelectItem>
                                        <SelectItem value="warehouse">{t('Warehouse')}</SelectItem>
                                        <SelectItem value="site">{t('Site')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Status')}</label>
                                <Select value={filters.is_active} onValueChange={(value) => setFilters({ ...filters, is_active: value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by status')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Statuses')}</SelectItem>
                                        <SelectItem value="1">{t('Active')}</SelectItem>
                                        <SelectItem value="0">{t('Inactive')}</SelectItem>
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
                                    data={assetLocations.data || assetLocations}
                                    columns={tableColumns}
                                    onSort={handleSort}
                                    sortKey={sortField}
                                    sortDirection={sortDirection as 'asc' | 'desc'}
                                    className="rounded-none"
                                    emptyState={
                                        <NoRecordsFound
                                            icon={MapPin}
                                            title={t('No locations found')}
                                            description={t('Get started by creating your first location.')}
                                            hasFilters={!!(filters.name)}
                                            onClearFilters={clearFilters}
                                            createPermission="create-asset-locations"
                                            onCreateClick={() => openModal('add')}
                                            createButtonText={t('Create Location')}
                                            className="h-auto"
                                        />
                                    }
                                />
                            </div>
                        </div>
                    ) : (
                        <div className="overflow-auto max-h-[70vh] p-3 sm:p-4 lg:p-6">
                            {(assetLocations?.data || assetLocations)?.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5 gap-4">
                                    {(assetLocations?.data || assetLocations)?.map((location: AssetLocation) => {
                                        const typeConfig: Record<string, { icon: React.ElementType; color: string; bg: string }> = {
                                            building: { icon: Building2, color: 'text-blue-600 dark:text-blue-300', bg: 'bg-blue-50 dark:bg-blue-950/40' },
                                            floor: { icon: Layers, color: 'text-violet-600 dark:text-violet-300', bg: 'bg-violet-50 dark:bg-violet-950/40' },
                                            room: { icon: DoorOpen, color: 'text-pink-600 dark:text-pink-300', bg: 'bg-pink-50 dark:bg-pink-950/40' },
                                            warehouse: { icon: Warehouse, color: 'text-orange-600 dark:text-orange-300', bg: 'bg-orange-50 dark:bg-orange-950/40' },
                                            site: { icon: MapPinned, color: 'text-teal-600 dark:text-teal-300', bg: 'bg-teal-50 dark:bg-teal-950/40' },
                                        };
                                        const type = typeConfig[location.type] ?? typeConfig.site;
                                        const TypeIcon = type.icon;
                                        return (
                                            <Card key={location.id} className="p-0 hover:shadow-lg transition-all duration-200 overflow-hidden flex flex-col group border border-gray-200 dark:border-gray-700">
                                                {/* Header */}
                                                <div className="px-4 pt-4 pb-3 flex items-start justify-between gap-2">
                                                    <div className="flex items-center gap-3 min-w-0">
                                                        <div className={`p-2.5 rounded-xl ${type.bg} flex-shrink-0`}>
                                                            <TypeIcon className={`h-5 w-5 ${type.color}`} />
                                                        </div>
                                                        <div className="min-w-0">
                                                            <h3 className="font-bold text-sm text-gray-900 dark:text-gray-100 truncate leading-tight">{location.name}</h3>
                                                            <span className="text-[11px] text-gray-500 dark:text-gray-400 font-medium mt-0.5 block">{location.code}</span>
                                                        </div>
                                                    </div>
                                                </div>

                                                {/* Divider */}
                                                <div className="mx-4 border-t border-gray-100 dark:border-gray-700" />

                                                {/* Body */}
                                                <div className="px-4 py-3 flex-1 space-y-2.5">
                                                    {/* Type + Parent + Status pills */}
                                                    <div className="flex flex-wrap items-center justify-between gap-1.5">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${type.bg} ${type.color}`}>
                                                                {t(location.type.charAt(0).toUpperCase() + location.type.slice(1))}
                                                            </span>
                                                            {(location as any).parent?.name && (
                                                                <span className="inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 max-w-[120px]">
                                                                    <span className="truncate">{(location as any).parent.name}</span>
                                                                </span>
                                                            )}
                                                        </div>
                                                        <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${location.is_active ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400'}`}>
                                                            {location.is_active ? t('Active') : t('Inactive')}
                                                        </span>
                                                    </div>

                                                    {/* Address details */}
                                                    <div className="bg-gray-50 dark:bg-gray-700/50 rounded-lg px-3 py-2 space-y-1.5">
                                                        <div className="flex items-start justify-between gap-2 text-[11px]">
                                                            <span className="text-gray-600 dark:text-gray-400 font-semibold flex-shrink-0">{t('Address')}</span>
                                                            <span className="text-gray-900 dark:text-gray-100 font-semibold truncate text-right">{location.address || '-'}</span>
                                                        </div>
                                                        <div className="flex items-center justify-between gap-2 text-[11px]">
                                                            <span className="text-gray-600 dark:text-gray-400 font-semibold flex-shrink-0">{t('City/State')}</span>
                                                            <span className="text-gray-900 dark:text-gray-100 font-semibold truncate text-right">
                                                                {[location.city, location.state, location.country].filter(Boolean).join(', ') || '-'}
                                                            </span>
                                                        </div>
                                                        <div className="flex items-center justify-between gap-2 text-[11px]">
                                                            <span className="text-gray-600 dark:text-gray-400 font-semibold flex-shrink-0">{t('Postal Code')}</span>
                                                            <span className="text-gray-900 dark:text-gray-100 font-semibold">{location.postal_code || '-'}</span>
                                                        </div>
                                                    </div>

                                                    {/* Contact details */}
                                                    <div className="bg-gray-50 dark:bg-gray-700/50 rounded-lg px-3 py-2 space-y-1.5">
                                                        <div className="flex items-center justify-between gap-2 text-[11px]">
                                                            <span className="text-gray-600 dark:text-gray-400 font-semibold flex-shrink-0">{t('Contact')}</span>
                                                            <span className="text-gray-900 dark:text-gray-100 font-semibold truncate text-right">{location.contact_person || '-'}</span>
                                                        </div>
                                                        <div className="flex items-center justify-between gap-2 text-[11px]">
                                                            <span className="text-gray-600 dark:text-gray-400 font-semibold flex-shrink-0">{t('Phone')}</span>
                                                            <span className="text-gray-900 dark:text-gray-100 font-semibold truncate text-right">{location.contact_phone || '-'}</span>
                                                        </div>
                                                        <div className="flex items-center justify-between gap-2 text-[11px]">
                                                            <span className="text-gray-600 dark:text-gray-400 font-semibold flex-shrink-0">{t('Email')}</span>
                                                            <span className="text-gray-900 dark:text-gray-100 font-semibold truncate text-right">{location.contact_email || '-'}</span>
                                                        </div>
                                                    </div>
                                                </div>

                                                {/* Actions Footer */}
                                                <div className="flex justify-end gap-0.5 p-3 border-t bg-gray-50/50 dark:bg-gray-800/50 dark:border-gray-700 flex-shrink-0 mt-auto">
                                                    <TooltipProvider>
                                                        {auth.user?.permissions?.includes('view-asset-locations') && (
                                                            <Tooltip delayDuration={300}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openModal('view', location)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                                                        <Eye className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('View')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {auth.user?.permissions?.includes('edit-asset-locations') && (
                                                            <Tooltip delayDuration={300}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openModal('edit', location)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                                                        <Edit className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {auth.user?.permissions?.includes('delete-asset-locations') && (
                                                            <Tooltip delayDuration={300}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(location.id)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-destructive hover:text-destructive">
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
                                    icon={MapPin}
                                    title={t('No locations found')}
                                    description={t('Get started by creating your first location.')}
                                    hasFilters={!!(filters.name)}
                                    onClearFilters={clearFilters}
                                    createPermission="create-asset-locations"
                                    onCreateClick={() => openModal('add')}
                                    createButtonText={t('Create Location')}
                                />
                            )}
                        </div>
                    )}
                </CardContent>

                {assetLocations.data && (
                    <CardContent className="px-2 sm:px-4 py-2 border-t bg-gray-50/30 dark:bg-gray-800/30 overflow-x-auto">
                        <Pagination
                            data={assetLocations}
                            routeName="assets.asset-locations.index"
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
                    <EditAssetLocation
                        assetLocation={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
                {modalState.mode === 'view' && modalState.data && (
                    <ViewAssetLocation
                        assetLocation={modalState.data}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Location')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
