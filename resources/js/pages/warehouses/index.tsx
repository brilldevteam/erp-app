import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { usePageButtons } from '@/hooks/usePageButtons';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Badge } from '@/components/ui/badge';
import {
    Plus, Edit, Trash2, Warehouse as WarehouseIcon,
    CheckCircle2, XCircle, AlertTriangle, PackageSearch,
    MapPin, Phone, Mail, CalendarDays, PackageX
} from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { SearchInput } from "@/components/ui/search-input";
import Create from './create';
import EditWarehouse from './edit';
import NoRecordsFound from '@/components/no-records-found';
import { Warehouse, WarehousesIndexProps, WarehouseFilters, WarehouseModalState } from './types';
import { cn } from '@/lib/utils';
import { formatDate, formatCurrency } from '@/utils/helpers';

export default function Index() {
    const { t } = useTranslation();
    const { warehouses, auth, stats } = usePage<WarehousesIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<WarehouseFilters>({
        search: urlParams.get('search') || ''
    });

    const [modalState, setModalState] = useState<WarehouseModalState>({
        isOpen: false,
        mode: '',
        data: null
    });

    useFlashMessages();

    // Add hook here
    const pageButtons = usePageButtons('warehouseBtn','Test data');
    const googleDriveBtn = usePageButtons('googleDriveBtn', { module: 'Warehouse', settingKey: 'GoogleDrive Warehouse' });
    const oneDriveBtn = usePageButtons('oneDriveBtn', { module: 'Warehouse', settingKey: 'OneDrive Warehouse' });
    const dropboxBtn = usePageButtons('dropboxBtn', { module: 'Warehouse', settingKey: 'Dropbox Warehouse' });
    const boxBtn = usePageButtons('boxBtn', { module: 'Warehouse', settingKey: 'Box Warehouse' });

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'warehouses.destroy',
        defaultMessage: t('Are you sure you want to delete this warehouse?')
    });

    const [reactivateTarget, setReactivateTarget] = useState<Warehouse | null>(null);

    const confirmReactivate = () => {
        if (!reactivateTarget) return;
        router.put(route('warehouses.update', reactivateTarget.id), {
            name: reactivateTarget.name,
            address: reactivateTarget.address,
            city: reactivateTarget.city,
            zip_code: reactivateTarget.zip_code,
            phone: reactivateTarget.phone,
            email: reactivateTarget.email,
            is_active: true
        }, {
            onSuccess: () => setReactivateTarget(null)
        });
    };

    const handleSearch = () => {
        router.get(route('warehouses.index'), { ...filters }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({ search: '' });
        router.get(route('warehouses.index'));
    };

    const openModal = (mode: 'add' | 'edit', data: Warehouse | null = null) => {
        setModalState({
            isOpen: true,
            mode,
            data
        });
    };

    const closeModal = () => {
        setModalState({
            isOpen: false,
            mode: '',
            data: null
        });
    };

    const activeWarehouses = warehouses.filter((w) => w.is_active);
    const inactiveWarehouses = warehouses.filter((w) => !w.is_active);
    const needsAttentionCount = warehouses.filter((w) => w.has_stranded_stock || w.is_never_stocked || !!w.out_of_stock_count).length;
    const hasActiveFilters = !!filters.search;

    const renderNudge = ({
        tone, icon: Icon, message, title, actionLabel, onAction
    }: {
        tone: 'red' | 'amber';
        icon: React.ComponentType<{ className?: string }>;
        message: string;
        title?: string;
        actionLabel?: string;
        onAction?: () => void;
    }) => {
        const toneClasses = tone === 'red'
            ? { wrap: 'border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950', icon: 'text-red-600 dark:text-red-400', text: 'text-red-800 dark:text-red-200', btn: 'border-red-300 dark:border-red-800 text-red-700 dark:text-red-300 hover:bg-red-100 dark:hover:bg-red-900 hover:text-red-800 dark:hover:text-red-200' }
            : { wrap: 'border-amber-200 dark:border-amber-900 bg-amber-50 dark:bg-amber-950', icon: 'text-amber-600 dark:text-amber-400', text: 'text-amber-800 dark:text-amber-200', btn: 'border-amber-300 dark:border-amber-800 text-amber-700 dark:text-amber-300 hover:bg-amber-100 dark:hover:bg-amber-900 hover:text-amber-800 dark:hover:text-amber-200' };
        return (
            <div className={cn('mb-3 flex items-center justify-between gap-2 rounded-md border pl-3 pr-1.5 py-1.5', toneClasses.wrap)} title={title}>
                <div className="flex items-center gap-1.5 min-w-0">
                    <Icon className={cn('h-3.5 w-3.5 shrink-0', toneClasses.icon)} />
                    <p className={cn('text-xs truncate', toneClasses.text)}>{message}</p>
                </div>
                {actionLabel && onAction && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={onAction}
                        className={cn('h-6 px-2.5 text-xs font-medium bg-white dark:bg-slate-800 shrink-0', toneClasses.btn)}
                    >
                        {actionLabel}
                    </Button>
                )}
            </div>
        );
    };

    const renderCard = (warehouse: Warehouse) => (
        <Card key={warehouse.id} className="border border-gray-200 dark:border-gray-700 flex flex-col hover:shadow-md dark:hover:shadow-lg transition-shadow">
            <div className="p-4 flex-1">
                <div className="flex items-end justify-between gap-2 mb-3">
                    <div className="flex items-center gap-3 min-w-0">
                        <div className={cn(
                            'p-2 rounded-lg shrink-0 transition-transform duration-200 hover:scale-110',
                            warehouse.is_active ? 'bg-green-50 dark:bg-green-950 text-green-600 dark:text-green-400' : 'bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400'
                        )}>
                            <WarehouseIcon className="h-5 w-5" />
                        </div>
                        <div className="min-w-0">
                            <h3 className="font-semibold text-base text-gray-900 dark:text-gray-100 truncate">{warehouse.name}</h3>
                            <p className="flex items-center gap-1 text-[11px] text-gray-400 dark:text-gray-500">
                                <CalendarDays className="h-3 w-3 shrink-0" />
                                {t('Added')} {formatDate(warehouse.created_at)}
                            </p>
                        </div>
                    </div>
                    <Badge variant="outline" className={cn('shrink-0', warehouse.is_active ? 'border-transparent !bg-green-100 dark:!bg-green-900 !text-green-800 dark:!text-green-200' : 'border-transparent !bg-red-100 dark:!bg-red-900 !text-red-700 dark:!text-red-200')}>
                        {warehouse.is_active ? t('Active') : t('Inactive')}
                    </Badge>
                </div>

                <div className="space-y-1.5 mb-3">
                    <div className="flex items-start gap-1.5 text-gray-600 dark:text-gray-400">
                        <MapPin className="h-3.5 w-3.5 mt-0.5 shrink-0" />
                        <p className="text-xs text-gray-900 dark:text-gray-100 truncate" title={`${warehouse.address}, ${warehouse.city} ${warehouse.zip_code}`}>
                            {warehouse.address}, {warehouse.city} {warehouse.zip_code}
                        </p>
                    </div>
                    {warehouse.phone && (
                        <div className="flex items-center gap-1.5 text-gray-600 dark:text-gray-400">
                            <Phone className="h-3.5 w-3.5 shrink-0" />
                            <p className="text-xs text-gray-900 dark:text-gray-100">{warehouse.phone}</p>
                        </div>
                    )}
                    {warehouse.email && (
                        <div className="flex items-center gap-1.5 text-gray-600 dark:text-gray-400">
                            <Mail className="h-3.5 w-3.5 shrink-0" />
                            <p className="text-xs text-gray-900 dark:text-gray-100 truncate">{warehouse.email}</p>
                        </div>
                    )}
                </div>

                <div className="bg-gray-50 dark:bg-gray-800 rounded-lg p-3 mb-3 grid grid-cols-2 divide-x divide-gray-200 dark:divide-gray-700">
                    <div className="text-center">
                        <p className="text-base font-bold text-gray-900 dark:text-gray-100">{formatCurrency(warehouse.stock_value ?? 0)}</p>
                        <p className="text-[11px] text-gray-500 dark:text-gray-400">{t('Stock Value')}</p>
                    </div>
                    <div className="text-center">
                        <p className="text-base font-bold text-gray-900 dark:text-gray-100">{warehouse.product_count ?? 0}</p>
                        <p className="text-[11px] text-gray-500 dark:text-gray-400">{t('Products')}</p>
                    </div>
                </div>

                {!!warehouse.out_of_stock_count && renderNudge({
                    tone: 'red',
                    icon: PackageX,
                    message: `${warehouse.out_of_stock_count} ${warehouse.out_of_stock_count === 1 ? t('product') : t('products')} ${t('out of stock')}`,
                    actionLabel: auth.user?.permissions?.includes('manage-stock') ? t('Restock') : undefined,
                    onAction: () => router.visit(route('product-service.stock.index')),
                })}

                {warehouse.has_stranded_stock && renderNudge({
                    tone: 'amber',
                    icon: AlertTriangle,
                    message: `${t('Inactive with')} ${warehouse.stock_quantity} ${t('units stranded')}`,
                    title: t('Inactive but still holds stock — invisible to transfers and sales until reactivated.'),
                    actionLabel: auth.user?.permissions?.includes('edit-warehouses') ? t('Reactivate') : undefined,
                    onAction: () => setReactivateTarget(warehouse),
                })}

                {warehouse.is_never_stocked && renderNudge({
                    tone: 'amber',
                    icon: PackageSearch,
                    message: t('No stock added in 2+ weeks'),
                    title: t('Active for over 2 weeks with no stock added yet.'),
                    actionLabel: auth.user?.permissions?.includes('manage-stock') ? t('Manage Stock') : undefined,
                    onAction: () => router.visit(route('product-service.stock.index')),
                })}
            </div>

            {(auth.user?.permissions?.includes('edit-warehouses') || auth.user?.permissions?.includes('delete-warehouses')) && (
                <div className="flex items-center justify-end gap-1 p-3 border-t border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-800/50">
                    <TooltipProvider>
                        {auth.user?.permissions?.includes('edit-warehouses') && (
                            <Tooltip delayDuration={300}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openModal('edit', warehouse)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300">
                                        <Edit className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Edit')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('delete-warehouses') && (
                            <Tooltip delayDuration={300}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openDeleteDialog(warehouse.id)}
                                        className="h-8 w-8 p-0 text-destructive dark:text-red-400 hover:text-destructive dark:hover:text-red-300"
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
            )}
        </Card>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[{label: t('Purchase')}, {label: t('Warehouses')}]}
            pageTitle={t('Manage Warehouses')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>
                        {pageButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {googleDriveBtn.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {oneDriveBtn.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {dropboxBtn.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {boxBtn.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {auth.user?.permissions?.includes('create-warehouses') && (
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
            <Head title={t('Warehouses')} />

            {/* Summary Stats */}
            <div className="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
                {[
                    { key: 'total', label: t('Total Warehouses'), count: stats?.total ?? 0, icon: WarehouseIcon, iconClass: 'text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-950' },
                    { key: 'active', label: t('Active'), count: stats?.active ?? 0, icon: CheckCircle2, iconClass: 'text-green-600 dark:text-green-400 bg-green-50 dark:bg-green-950' },
                    { key: 'inactive', label: t('Inactive'), count: stats?.inactive ?? 0, icon: XCircle, iconClass: 'text-red-600 dark:text-red-400 bg-red-50 dark:bg-red-950' },
                    { key: 'attention', label: t('Needs Attention'), count: needsAttentionCount, icon: AlertTriangle, iconClass: 'text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-950' },
                ].map((card) => {
                    const Icon = card.icon;
                    return (
                        <Card key={card.key} className="border border-gray-200 dark:border-gray-700 shadow-sm">
                            <CardContent className="p-3.5 flex items-center gap-3">
                                <div className={cn('p-2.5 rounded-xl shrink-0', card.iconClass)}>
                                    <Icon className="h-5 w-5" />
                                </div>
                                <div>
                                    <p className="text-xs text-gray-500 dark:text-gray-400 font-medium">{card.label}</p>
                                    <p className="text-sm font-bold text-gray-800 dark:text-gray-200">{card.count}</p>
                                </div>
                            </CardContent>
                        </Card>
                    );
                })}
            </div>

            {/* Search */}
            <div className="mb-4">
                <SearchInput
                    value={filters.search}
                    onChange={(value) => setFilters({ search: value })}
                    onSearch={handleSearch}
                    placeholder={t('Search warehouses by name, city or address...')}
                />
            </div>

            {warehouses.length === 0 ? (
                <Card className="shadow-sm border border-gray-200 dark:border-gray-700">
                    <NoRecordsFound
                        icon={WarehouseIcon}
                        title={t('No warehouses found')}
                        description={t('Get started by creating your first warehouse.')}
                        hasFilters={hasActiveFilters}
                        onClearFilters={clearFilters}
                        createPermission="create-warehouses"
                        onCreateClick={() => openModal('add')}
                        createButtonText={t('Create Warehouse')}
                    />
                </Card>
            ) : (
                <div className="space-y-6">
                    <div>
                        <div className="flex items-center gap-2 mb-3">
                            <CheckCircle2 className="h-4 w-4 text-green-600 dark:text-green-400" />
                            <h3 className="text-sm font-semibold text-gray-800 dark:text-gray-200">{t('Active Warehouses')}</h3>
                            <Badge variant="outline" className="border-transparent !bg-green-100 dark:!bg-green-900 !text-green-800 dark:!text-green-200">{activeWarehouses.length}</Badge>
                        </div>
                        {activeWarehouses.length > 0 ? (
                            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                                {activeWarehouses.map(renderCard)}
                            </div>
                        ) : (
                            <p className="text-sm text-gray-400 dark:text-gray-500 py-4">{t('No active warehouses.')}</p>
                        )}
                    </div>

                    <div>
                        <div className="flex items-center gap-2 mb-3">
                            <XCircle className="h-4 w-4 text-red-500 dark:text-red-400" />
                            <h3 className="text-sm font-semibold text-gray-500 dark:text-gray-400">{t('Inactive Warehouses')}</h3>
                            <Badge variant="outline" className="border-transparent !bg-red-100 dark:!bg-red-900 !text-red-700 dark:!text-red-200">{inactiveWarehouses.length}</Badge>
                        </div>
                        {inactiveWarehouses.length > 0 ? (
                            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                                {inactiveWarehouses.map(renderCard)}
                            </div>
                        ) : (
                            <p className="text-sm text-gray-400 dark:text-gray-500 py-4">{t('No inactive warehouses.')}</p>
                        )}
                    </div>
                </div>
            )}

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <EditWarehouse
                        data={modalState.data}
                        warehouse={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Warehouse')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />

            <ConfirmationDialog
                open={!!reactivateTarget}
                onOpenChange={(open) => !open && setReactivateTarget(null)}
                title={t('Reactivate Warehouse')}
                message={t('This will mark the warehouse as active again, making its stock visible across transfers and sales. Continue?')}
                confirmText={t('Reactivate')}
                onConfirm={confirmReactivate}
            />
        </AuthenticatedLayout>
    );
}
