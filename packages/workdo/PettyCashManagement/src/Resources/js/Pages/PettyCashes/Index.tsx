import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit as EditIcon, Trash2, Eye, DollarSign as DollarSignIcon, CheckCircle, Calendar } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { ListGridToggle } from '@/components/ui/list-grid-toggle';
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

import Create from './Create';
import Edit from './Edit';
import View from './View';
import NoRecordsFound from '@/components/no-records-found';
import { PettyCashesIndexProps, PettyCash, PettyCashFilters } from './types';
import { formatDate, formatCurrency } from '@/utils/helpers';

interface PettyCashCardProps {
    pettycash: PettyCash;
    permissions: string[];
    onApprove: (id: number) => void;
    onView: (pettycash: PettyCash) => void;
    onEdit: (pettycash: PettyCash) => void;
    onDelete: (id: number) => void;
}

function PettyCashCard({ pettycash, permissions, onApprove, onView, onEdit, onDelete }: PettyCashCardProps) {
    const { t } = useTranslation();
    const isApproved = pettycash.status == 1;
    const totalBalance = Number(pettycash.total_balance) || 0;
    const totalExpense = Number(pettycash.total_expense) || 0;
    const spentPercent = totalBalance > 0 ? Math.min(100, Math.max(0, Math.round((totalExpense / totalBalance) * 100))) : 0;
    const number = pettycash.pettycash_number || '-';

    const actions = [
        { key: 'approve', show: permissions.includes('approve-petty-cashes') && !isApproved, label: t('Approve'), icon: CheckCircle, onClick: () => onApprove(pettycash.id), className: 'text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300' },
        { key: 'view', show: permissions.includes('view-petty-cashes'), label: t('View'), icon: Eye, onClick: () => onView(pettycash), className: 'text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300' },
        { key: 'edit', show: permissions.includes('edit-petty-cashes') && !isApproved, label: t('Edit'), icon: EditIcon, onClick: () => onEdit(pettycash), className: 'text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300' },
        { key: 'delete', show: permissions.includes('delete-petty-cashes') && !isApproved, label: t('Delete'), icon: Trash2, onClick: () => onDelete(pettycash.id), className: 'text-destructive hover:text-destructive' },
    ].filter((action) => action.show);

    const metrics = [
        { label: t('Opening Balance'), value: formatCurrency(pettycash.opening_balance || 0), className: '' },
        { label: t('Added Amount'), value: `+${formatCurrency(pettycash.added_amount || 0)}`, className: 'text-green-600 dark:text-green-300' },
        // Money returned by corrections of spending in closed months, not a top-up.
        ...(Number(pettycash.corrected_amount) > 0 ? [{ label: t('Corrections'), value: `+${formatCurrency(pettycash.corrected_amount)}`, className: 'text-amber-600 dark:text-amber-300' }] : []),
        { label: t('Total Balance'), value: formatCurrency(totalBalance), className: '' },
        { label: t('Total Expense'), value: formatCurrency(totalExpense), className: totalExpense > 0 ? 'text-destructive' : '' },
    ];

    return (
        <Card className="p-0 h-full flex flex-col min-w-0 overflow-hidden rounded-lg border shadow-none transition-colors hover:border-primary/50">
            <div className="p-4 flex-1 flex flex-col gap-4">
                {/* Header */}
                <div className="flex items-start gap-3">
                    <div className="min-w-0 flex-1">
                        <h3 className="font-semibold text-sm text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300 hover:underline cursor-pointer truncate" title={number} onClick={() => permissions.includes('view-petty-cashes') && onView(pettycash)}>{number}</h3>
                        <p className="flex items-center gap-1 text-xs text-muted-foreground">
                            <Calendar className="h-3 w-3 shrink-0" />
                            <span className="truncate">{pettycash.date ? formatDate(pettycash.date) : '-'}</span>
                        </p>
                    </div>
                    <span className={`shrink-0 px-2 py-1 rounded-full text-xs font-medium ${
                        isApproved ? 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300' : 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300'
                    }`}>
                        {isApproved ? t('Approved') : t('Draft')}
                    </span>
                </div>

                {/* Hero */}
                <div className="min-w-0">
                    <p className="text-xs text-muted-foreground">{t('Closing Balance')}</p>
                    <p className="text-xl font-semibold text-foreground truncate">{formatCurrency(pettycash.closing_balance || 0)}</p>
                </div>

                {/* Spend progress */}
                <div>
                    <div className="h-1.5 w-full rounded-full bg-muted overflow-hidden">
                        <div className="h-full rounded-full bg-primary" style={{ width: `${spentPercent}%` }} />
                    </div>
                    <div className="mt-1.5 flex items-center justify-between gap-2 text-xs text-muted-foreground">
                        <span className="shrink-0">{t('Spent')} {spentPercent}%</span>
                        <span className="truncate text-end">{formatCurrency(totalExpense)} {t('of')} {formatCurrency(totalBalance)}</span>
                    </div>
                </div>

                {/* Metrics */}
                <div className="grid grid-cols-2 gap-4 pt-4 border-t mt-auto">
                    {metrics.map((metric) => (
                        <div key={metric.label} className="min-w-0 text-start">
                            <p className="text-xs text-muted-foreground mb-0.5">{metric.label}</p>
                            <p className={`text-sm font-semibold truncate ${metric.className}`}>{metric.value}</p>
                        </div>
                    ))}
                </div>
            </div>

            {/* Actions footer */}
            {actions.length > 0 && (
                <div className="flex justify-end gap-1 p-3 border-t bg-muted/30">
                    <TooltipProvider>
                        {actions.map(({ key, label, icon: Icon, onClick, className }) => (
                            <Tooltip key={key} delayDuration={300}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={onClick} aria-label={label} className={`h-8 w-8 p-0 ${className}`}>
                                        <Icon className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{label}</p>
                                </TooltipContent>
                            </Tooltip>
                        ))}
                    </TooltipProvider>
                </div>
            )}
        </Card>
    );
}

export default function Index() {
    const { t } = useTranslation();
    const { pettycashes, auth } = usePage<PettyCashesIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<PettyCashFilters>({
        pettycash_number: urlParams.get('pettycash_number') || '',
        status: urlParams.get('status') || 'all',
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [viewMode, setViewMode] = useState<'list' | 'grid'>(urlParams.get('view') as 'list' | 'grid' || 'grid');

    const [viewingItem, setViewingItem] = useState<PettyCash | null>(null);
    const [modalState, setModalState] = useState<{ mode: 'add' | 'edit' | null; data?: PettyCash; isOpen: boolean }>({
        mode: null,
        data: undefined,
        isOpen: false
    });
    const [approveState, setApproveState] = useState<{ isOpen: boolean; pettycashId: number | null }>({
        isOpen: false,
        pettycashId: null
    });

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'petty-cash-management.petty-cashes.destroy',
        defaultMessage: t('Are you sure you want to delete this petty cash?')
    });

    const openModal = (mode: 'add' | 'edit', data?: PettyCash) => {
        setModalState({ mode, data, isOpen: true });
    };

    const closeModal = () => {
        setModalState({ mode: null, data: undefined, isOpen: false });
    };

    const getCleanFilters = (filtersObj: any) => {
        const clean: any = {};
        Object.keys(filtersObj).forEach(key => {
            if (filtersObj[key] !== 'all' && filtersObj[key] !== '') {
                clean[key] = filtersObj[key];
            }
        });
        return clean;
    };

    const handleFilter = (updatedFilters = filters) => {
        router.get(route('petty-cash-management.petty-cashes.index'), {...getCleanFilters(updatedFilters), per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode}, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('petty-cash-management.petty-cashes.index'), {...getCleanFilters(filters), per_page: perPage, sort: field, direction, view: viewMode}, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({
            pettycash_number: '',
            status: 'all',
        });
        router.get(route('petty-cash-management.petty-cashes.index'), {per_page: perPage, view: viewMode});
    };

    const openApproveDialog = (pettycashId: number) => {
        setApproveState({ isOpen: true, pettycashId });
    };

    const closeApproveDialog = () => {
        setApproveState({ isOpen: false, pettycashId: null });
    };

    const confirmApprove = () => {
        if (approveState.pettycashId) {
            router.post(route('petty-cash-management.petty-cashes.approve', approveState.pettycashId));
            closeApproveDialog();
        }
    };

    const tableColumns = [
        {
            key: 'pettycash_number',
            header: t('Petty Cash Number'),
            sortable: false,
            render: (value: string, row: PettyCash) => value ? (
                <span
                    className="text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300 hover:underline cursor-pointer"
                    onClick={() => auth.user?.permissions?.includes('view-petty-cashes') && setViewingItem(row)}
                >
                    {value}
                </span>
            ) : '-'
        },
        {
            key: 'date',
            header: t('Date'),
            sortable: false,
            render: (value: string) => value ? formatDate(value) : '-'
        },
        {
            key: 'opening_balance',
            header: t('Opening Balance'),
            sortable: false,
            render: (value: number) => value ? formatCurrency(value) : '-'
        },
        {
            key: 'added_amount',
            header: t('Added Amount'),
            sortable: false,
            render: (value: number, row: any) => (
                <>
                    {value ? formatCurrency(value) : '-'}
                    {Number(row.corrected_amount) > 0 && <div className="text-xs text-amber-600 dark:text-amber-300">{t('Corrections')}: +{formatCurrency(row.corrected_amount)}</div>}
                </>
            )
        },
        {
            key: 'total_balance',
            header: t('Total Balance'),
            sortable: false,
            render: (value: number) => value ? formatCurrency(value) : '-'
        },
        {
            key: 'total_expense',
            header: t('Total Expense'),
            sortable: false,
            render: (value: number) => value ? formatCurrency(value) : '-'
        },
        {
            key: 'closing_balance',
            header: t('Closing Balance'),
            sortable: false,
            render: (value: number) => value ? formatCurrency(value) : '-'
        },
        {
            key: 'status',
            header: t('Status'),
            sortable: false,
            render: (value: number) => (
                <span className={`px-2 py-1 rounded-full text-xs font-medium ${
                    value == 1
                        ? 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300'
                        : 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300'
                }`}>
                    {value == 1 ? t('Approved') : t('Draft')}
                </span>
            )
        },
        ...(auth.user?.permissions?.some((p: string) => ['view-petty-cashes', 'edit-petty-cashes', 'delete-petty-cashes'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, pettycash: PettyCash) => {
                const isApproved = pettycash.status == 1;
                return (
                    <div className="flex gap-1">
                        <TooltipProvider>
                            {auth.user?.permissions?.includes('approve-petty-cashes') && !isApproved && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant="ghost" size="sm" onClick={() => openApproveDialog(pettycash.id)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                            <CheckCircle className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Approve')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('view-petty-cashes') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant="ghost" size="sm" onClick={() => setViewingItem(pettycash)} className="h-8 w-8 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                            <Eye className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('View')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('edit-petty-cashes') && !isApproved && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant="ghost" size="sm" onClick={() => openModal('edit', pettycash)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                            <EditIcon className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Edit')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('delete-petty-cashes') && !isApproved && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => openDeleteDialog(pettycash.id)}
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
                );
            }
        }] : [])
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Petty Cash Management')},
                {label: t('Petty Cashes')}
            ]}
            pageTitle={t('Manage Petty Cashes')}
pageActions={
                <div className="flex items-center gap-2">
                    {auth.user?.permissions?.includes('create-petty-cashes') && (
                        <TooltipProvider>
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
                        </TooltipProvider>
                    )}
                </div>
            }
        >
            <Head title={t('Petty Cashes')} />

            {/* Main Content Card */}
            <Card className="shadow-sm">
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-white/5">
                    <div className="flex flex-col gap-3 sm:gap-4">
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                            <div className="flex-1 min-w-0">
                                <SearchInput
                                    value={filters.pettycash_number}
                                    onChange={(value) => setFilters({...filters, pettycash_number: value})}
                                    onSearch={() => handleFilter()}
                                    placeholder={t('Search by petty cash number or remarks...')}
                                    className="w-full"
                                />
                            </div>
                            <div className="flex items-center gap-2 flex-shrink-0">
                                <Select value={filters.status} onValueChange={(value) => {
                                        const updated = { ...filters, status: value };
                                        setFilters(updated);
                                        handleFilter(updated);
                                    }}>
                                    <SelectTrigger className="w-32 sm:w-40 text-sm font-normal">
                                        <SelectValue placeholder={t('All Statuses')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Statuses')}</SelectItem>
                                        <SelectItem value="0">{t('Draft')}</SelectItem>
                                        <SelectItem value="1">{t('Approved')}</SelectItem>
                                    </SelectContent>
                                </Select>
                                <ListGridToggle
                                    currentView={viewMode}
                                    routeName="petty-cash-management.petty-cashes.index"
                                    filters={{...getCleanFilters(filters), per_page: perPage}}
                                />
                                <PerPageSelector
                                    routeName="petty-cash-management.petty-cashes.index"
                                    filters={{...getCleanFilters(filters), view: viewMode}}
                                    className="w-28 sm:w-32"
                                />
                            </div>
                        </div>
                    </div>
                </CardContent>

                {/* Table Content */}
                <CardContent className="p-0">
                    {viewMode === 'list' ? (
                        <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none w-full">
                            <div className="min-w-[800px]">
                            <DataTable
                                data={pettycashes?.data || []}
                                columns={tableColumns}
                                onSort={handleSort}
                                sortKey={sortField}
                                sortDirection={sortDirection as 'asc' | 'desc'}
                                className="rounded-none"
                                emptyState={
                                    <NoRecordsFound
                                        icon={DollarSignIcon}
                                        title={t('No Petty Cashes found')}
                                        description={t('Get started by creating your first Petty Cash.')}
                                        hasFilters={!!(filters.pettycash_number || (filters.status && filters.status !== 'all'))}
                                        onClearFilters={clearFilters}
                                        createPermission="create-petty-cashes"
                                        onCreateClick={() => openModal('add')}
                                        createButtonText={t('Create Petty Cash')}
                                        className="h-auto"
                                    />
                                }
                            />
                            </div>
                        </div>
                    ) : (
                        <div className="overflow-auto max-h-[70vh] p-6">
                            {pettycashes?.data?.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5 gap-4">
                                    {pettycashes?.data?.map((pettycash) => (
                                        <PettyCashCard
                                            key={pettycash.id}
                                            pettycash={pettycash}
                                            permissions={auth.user?.permissions || []}
                                            onApprove={openApproveDialog}
                                            onView={setViewingItem}
                                            onEdit={(item) => openModal('edit', item)}
                                            onDelete={openDeleteDialog}
                                        />
                                    ))}
                                </div>
                            ) : (
                                <NoRecordsFound
                                    icon={DollarSignIcon}
                                    title={t('No Petty Cashes found')}
                                    description={t('Get started by creating your first Petty Cash.')}
                                    hasFilters={!!(filters.pettycash_number || (filters.status && filters.status !== 'all'))}
                                    onClearFilters={clearFilters}
                                    createPermission="create-petty-cashes"
                                    onCreateClick={() => openModal('add')}
                                    createButtonText={t('Create Petty Cash')}
                                />
                            )}
                        </div>
                    )}
                </CardContent>

                {/* Pagination Footer */}
                <CardContent className="px-2 sm:px-4 py-2 border-t bg-gray-50/30 dark:bg-white/5 overflow-x-auto">
                    <Pagination
                        data={pettycashes || { data: [], links: [], meta: {} }}
                        routeName="petty-cash-management.petty-cashes.index"
                        filters={{...getCleanFilters(filters), per_page: perPage, view: viewMode}}
                    />
                </CardContent>
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <Edit
                        pettycash={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
            </Dialog>

            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View
                    pettycash={pettycashes.data.find((item) => item.id === viewingItem.id) || viewingItem}
                    canEdit={!!auth.user?.permissions?.includes('edit-petty-cashes')}
                />}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Petty Cash')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />

            <ConfirmationDialog
                open={approveState.isOpen}
                onOpenChange={closeApproveDialog}
                title={t('Approve Petty Cash')}
                message={t('Are you sure you want to approve this petty cash?')}
                confirmText={t('Approve')}
                onConfirm={confirmApprove}
                variant="default"
            />
        </AuthenticatedLayout>
    );
}
