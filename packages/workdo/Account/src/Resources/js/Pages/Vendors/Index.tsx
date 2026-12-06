import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Plus, Edit as EditIcon, Trash2, Building2, FileText, Eye, Lock } from "lucide-react";
import { getImagePath } from '@/utils/helpers';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { DataTable } from "@/components/ui/data-table";
import { SearchInput } from "@/components/ui/search-input";
import { ListGridToggle } from "@/components/ui/list-grid-toggle";
import { PerPageSelector } from "@/components/ui/per-page-selector";
import { FilterButton } from "@/components/ui/filter-button";
import { ConfirmationDialog } from "@/components/ui/confirmation-dialog";
import NoRecordsFound from '@/components/no-records-found';
import { Pagination } from "@/components/ui/pagination";
import Create from './Create';
import Edit from './Edit';
import View from './View';
import { VendorsIndexProps, VendorFilters, VendorModalState, Vendor } from './types';
import { usePageButtons } from '@/hooks/usePageButtons';

export default function Index() {
    const { vendors, users, auth } = usePage<VendorsIndexProps>().props;
    const { t } = useTranslation();
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<VendorFilters>({
        company_name: urlParams.get('company_name') || '',
        vendor_code: urlParams.get('vendor_code') || '',
        tax_number: urlParams.get('tax_number') || ''
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [viewMode, setViewMode] = useState<'list' | 'grid'>(urlParams.get('view') as 'list' | 'grid' || 'grid');
    const [modalState, setModalState] = useState<VendorModalState>({
        isOpen: false,
        mode: '',
        data: null
    });
    const [viewingItem, setViewingItem] = useState<Vendor | null>(null);
    const [showFilters, setShowFilters] = useState(false);

    useFlashMessages();

    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Vender', settingKey: 'GoogleDrive Vender' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Vender', settingKey: 'OneDrive Vender' });
    const dropboxBtn = usePageButtons('dropboxBtn', { module: 'Vender', settingKey: 'Dropbox Vender' });
    const boxBtn = usePageButtons('boxBtn', { module: 'Vender', settingKey: 'Box Vender' });
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'account.vendors.destroy',
        defaultMessage: t('Are you sure you want to delete this vendor?')
    });

    const handleFilter = () => {
        router.get(route('account.vendors.index'), {
            ...filters,
            per_page: perPage,
            sort: sortField,
            direction: sortDirection,
            view: viewMode
        }, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('account.vendors.index'), {
            ...filters,
            per_page: perPage,
            sort: field,
            direction,
            view: viewMode
        }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({ company_name: '', vendor_code: '', tax_number: '' });
        router.get(route('account.vendors.index'), {per_page: perPage, view: viewMode});
    };

    const openModal = (mode: 'add' | 'edit', data: Vendor | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    const tableColumns = [
        {
            key: 'user',
            header: t('User'),
            render: (value: any, vendor: any) => {
                if (!vendor.user) return null;
                return (
                    <div className="flex items-center gap-2">
                        <div className="w-8 h-8 rounded-lg overflow-hidden bg-gray-100 border flex items-center justify-center">
                            {vendor.user.avatar ? (
                                <img
                                    src={getImagePath(vendor.user.avatar)}
                                    alt="Avatar"
                                    className="w-full h-full object-cover"
                                />
                            ) : (
                                <UserIcon className="w-4 h-4 text-gray-400" />
                            )}
                        </div>
                        <span className="text-sm">{vendor.user.name}</span>
                    </div>
                );
            }
        },
        {
            key: 'vendor_code',
            header: t('Vendor Code'),
            sortable: true
        },
        {
            key: 'company_name',
            header: t('Company Name'),
            sortable: true
        },
        {
            key: 'contact_person_name',
            header: t('Contact Person'),
            sortable: true
        },
        {
            key: 'contact_person_email',
            header: t('Email'),
            sortable: false
        },
        {
            key: 'tax_number',
            header: t('Tax Number'),
            sortable: false
        },
        ...(auth.user?.permissions?.some((p: string) => ['view-vendors', 'edit-vendors', 'delete-vendors', 'view-vendor-detail-report'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, vendor: Vendor) => (
                <div className="flex gap-1">
                    {vendor.user?.is_disable === 1 ? (
                        <Tooltip delayDuration={0}>
                            <TooltipTrigger asChild>
                                <div className="h-8 w-8 p-0 flex items-center justify-center text-gray-400">
                                    <Lock className="h-4 w-4" />
                                </div>
                            </TooltipTrigger>
                            <TooltipContent><p>{t('User is disabled')}</p></TooltipContent>
                        </Tooltip>
                    ) : (
                        <TooltipProvider>
                            {auth.user?.permissions?.includes('view-vendor-detail-report') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant="ghost" size="sm" onClick={() => router.visit(route('account.reports.vendor-detail', vendor.user_id))} className="h-8 w-8 p-0 text-orange-600 hover:text-orange-700">
                                            <FileText className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent><p>{t('View Report')}</p></TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('view-vendors') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant="ghost" size="sm" onClick={() => setViewingItem(vendor)} className="h-8 w-8 p-0 text-green-600 hover:text-green-700">
                                            <Eye className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent><p>{t('View')}</p></TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('edit-vendors') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant="ghost" size="sm" onClick={() => openModal('edit', vendor)} className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700">
                                            <EditIcon className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('delete-vendors') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => openDeleteDialog(vendor.id)}
                                            className="h-8 w-8 p-0 text-destructive hover:text-destructive"
                                        >
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                </Tooltip>
                            )}
                        </TooltipProvider>
                    )}
                </div>
            )
        }] : [])
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[{label: t('Accounting'), url:route('account.index')},{label: t('Vendors')}]}
            pageTitle={t('Manage Vendors')}
            pageActions={
                <div className="flex gap-2">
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
                    <TooltipProvider>
                        {auth.user?.permissions?.includes('create-vendors') && (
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
            <Head title="Vendors" />

            <Card className="shadow-sm">
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50">
                    <div className="flex flex-col gap-3 sm:gap-4">
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                            <div className="flex-1 min-w-0">
                                <SearchInput
                                    value={filters.company_name}
                                    onChange={(value) => setFilters({...filters, company_name: value})}
                                    onSearch={handleFilter}
                                    placeholder="Search vendors..."
                                    className="w-full"
                                />
                            </div>
                            <div className="flex items-center gap-2 flex-shrink-0">
                                <ListGridToggle
                                    currentView={viewMode}
                                    routeName="account.vendors.index"
                                    filters={{...filters, per_page: perPage}}
                                />
                                <PerPageSelector
                                    routeName="account.vendors.index"
                                    filters={{...filters, view: viewMode}}
                                    className="w-28 sm:w-32"
                                />
                                <div className="relative">
                                    <FilterButton
                                        showFilters={showFilters}
                                        onToggle={() => setShowFilters(!showFilters)}
                                    />
                                    {(() => {
                                        const activeFilters = [filters.vendor_code, filters.tax_number].filter(Boolean).length;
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
                    <CardContent className="p-3 sm:p-4 lg:p-6 bg-blue-50/30 border-b">
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-2">{t('Vendor Code')}</label>
                                <Input
                                    value={filters.vendor_code}
                                    onChange={(e) => setFilters({...filters, vendor_code: e.target.value})}
                                    placeholder={t('Filter by vendor code')}
                                />
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-2">{t('Company Name')}</label>
                                <Input
                                    value={filters.company_name}
                                    onChange={(e) => setFilters({...filters, company_name: e.target.value})}
                                    placeholder={t('Filter by company name')}
                                />
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-2">{t('Tax Number')}</label>
                                <Input
                                    value={filters.tax_number}
                                    onChange={(e) => setFilters({...filters, tax_number: e.target.value})}
                                    placeholder={t('Filter by tax number')}
                                />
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
                                data={vendors.data}
                                columns={tableColumns}
                                onSort={handleSort}
                                sortKey={sortField}
                                sortDirection={sortDirection as 'asc' | 'desc'}
                                className="rounded-none"
                                emptyState={
                                    <NoRecordsFound
                                        icon={Building2}
                                        title="No vendors found"
                                        description="Get started by creating your first vendor."
                                        hasFilters={!!(filters.company_name || filters.vendor_code || filters.tax_number)}
                                        onClearFilters={clearFilters}
                                        createPermission="create-vendors"
                                        onCreateClick={() => openModal('add')}
                                        createButtonText="Create Vendor"
                                        className="h-auto"
                                    />
                                }
                            />
                            </div>
                        </div>
                    ) : (
                        <div className="overflow-auto max-h-[70vh] p-4 sm:p-6">
                            {vendors.data.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 2xl:grid-cols-5 gap-4">
                                    {vendors.data.map((vendor) => (
                                        <Card key={vendor.id} className="overflow-hidden flex flex-col border border-gray-200 dark:border-slate-700 rounded-lg shadow-sm hover:shadow-md transition-all duration-300 dark:bg-slate-800">

                                            {/* Badge Row */}
                                            <div className="px-3 pt-3 pb-0 flex items-center justify-end flex-shrink-0">
                                                <span className="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-300 truncate max-w-full">
                                                    {vendor.vendor_code}
                                                </span>
                                                {vendor.currency_code && (
                                                    <span className="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-gray-100 text-gray-600 dark:bg-slate-700 dark:text-gray-300">
                                                        {vendor.currency_code}
                                                    </span>
                                                )}
                                            </div>

                                            {/* Avatar */}
                                            <div className="pt-3 pb-1 flex justify-center flex-shrink-0">
                                                <div className="w-16 h-16 sm:w-20 sm:h-20 rounded-full overflow-hidden bg-gray-100 dark:bg-slate-700 border-2 border-gray-200 dark:border-slate-600 flex items-center justify-center">
                                                    {vendor.user?.avatar ? (
                                                        <img
                                                            src={getImagePath(vendor.user.avatar)}
                                                            alt={vendor.user.name}
                                                            className="w-full h-full object-cover"
                                                        />
                                                    ) : (
                                                        <div className="w-full h-full flex items-center justify-center bg-gradient-to-br from-gray-200 dark:from-slate-600 to-gray-300 dark:to-slate-700">
                                                            <Building2 className="w-7 h-7 text-gray-400 dark:text-gray-500" />
                                                        </div>
                                                    )}
                                                </div>
                                            </div>

                                            {/* Company Name & Contact Person */}
                                            <div className="px-3 pb-2 text-center flex-shrink-0">
                                                <h3 className="font-bold text-sm text-gray-900 dark:text-white leading-tight line-clamp-1">{vendor.company_name}</h3>
                                                <p className="text-xs text-gray-500 dark:text-gray-400 mt-0.5 truncate">{vendor.contact_person_name || '-'}</p>
                                            </div>

                                            {/* Info Rows */}
                                            <div className="mx-2 mb-2 px-2 py-2 bg-gray-50 dark:bg-slate-700 rounded flex-1">
                                                <div className="space-y-1.5 text-xs">
                                                    <div className="flex justify-between items-center gap-2">
                                                        <span className="text-gray-500 dark:text-gray-400 shrink-0">{t('Email')}</span>
                                                        <span className="text-gray-800 dark:text-gray-200 font-medium truncate text-right">{vendor.contact_person_email || '-'}</span>
                                                    </div>
                                                    <div className="flex justify-between items-center gap-2">
                                                        <span className="text-gray-500 dark:text-gray-400 shrink-0">{t('Mobile')}</span>
                                                        <span className="text-gray-800 dark:text-gray-200 font-medium truncate text-right">{vendor.contact_person_mobile || '-'}</span>
                                                    </div>
                                                    <div className="flex justify-between items-center gap-2">
                                                        <span className="text-gray-500 dark:text-gray-400 shrink-0">{t('Tax No.')}</span>
                                                        <span className="text-gray-800 dark:text-gray-200 font-medium truncate text-right">{vendor.tax_number || '-'}</span>
                                                    </div>
                                                    <div className="flex justify-between items-center gap-2">
                                                        <span className="text-gray-500 dark:text-gray-400 shrink-0">{t('Payment')}</span>
                                                        <span className="text-gray-800 dark:text-gray-200 font-medium truncate text-right">{vendor.payment_terms || '-'}</span>
                                                    </div>
                                                    <div className="flex justify-between items-center gap-2">
                                                        <span className="text-gray-500 dark:text-gray-400 shrink-0">{t('City')}</span>
                                                        <span className="text-gray-800 dark:text-gray-200 font-medium truncate text-right">{vendor.billing_address?.city || '-'}</span>
                                                    </div>
                                                    <div className="flex justify-between items-center gap-2">
                                                        <span className="text-gray-500 dark:text-gray-400 shrink-0">{t('Country')}</span>
                                                        <span className="text-gray-800 dark:text-gray-200 font-medium truncate text-right">{vendor.billing_address?.country || '-'}</span>
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Footer Actions */}
                                            <div className="px-2 py-2 border-t border-gray-100 dark:border-slate-600 bg-white dark:bg-slate-800 flex items-center justify-center gap-1 flex-shrink-0">
                                                <TooltipProvider>
                                                    {auth.user?.permissions?.includes('view-vendor-detail-report') && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => router.visit(route('account.reports.vendor-detail', vendor.user_id))} className="h-8 w-8 p-0 text-orange-600 hover:text-orange-700">
                                                                    <FileText className="h-4 w-4" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('View Report')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('view-vendors') && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => setViewingItem(vendor)} className="h-8 w-8 p-0 text-green-600 hover:text-green-700">
                                                                    <Eye className="h-4 w-4" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('View')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('edit-vendors') && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openModal('edit', vendor)} className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700">
                                                                    <EditIcon className="h-4 w-4" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('delete-vendors') && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(vendor.id)} className="h-8 w-8 p-0 text-destructive hover:text-destructive">
                                                                    <Trash2 className="h-4 w-4" />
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
                                    icon={Building2}
                                    title="No vendors found"
                                    description="Get started by creating your first vendor."
                                    hasFilters={!!(filters.company_name || filters.vendor_code || filters.tax_number)}
                                    onClearFilters={clearFilters}
                                    createPermission="create-vendors"
                                    onCreateClick={() => openModal('add')}
                                    createButtonText="Create Vendor"
                                    className="h-auto"
                                />
                            )}
                        </div>
                    )}
                </CardContent>

                <CardContent className="px-2 sm:px-4 py-2 border-t bg-gray-50/30 overflow-x-auto">
                    <Pagination
                        data={vendors}
                        routeName="account.vendors.index"
                        filters={{...filters, per_page: perPage, view: viewMode}}
                    />
                </CardContent>
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} users={users} auth={auth} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <Edit
                        vendor={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
            </Dialog>

            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View vendor={viewingItem} />}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title="Delete Vendor"
                message={deleteState.message}
                confirmText="Delete"
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
