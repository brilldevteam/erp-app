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
import { Plus, Edit as EditIcon, Trash2, Tag as TagIcon, Info } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { Badge } from '@/components/ui/badge';
import Create from './Create';
import EditContractType from './Edit';
import NoRecordsFound from '@/components/no-records-found';
import { ContractType, ContractTypesIndexProps, ContractTypeFilters, ContractTypeModalState } from './types';

export default function Index() {
    const { t } = useTranslation();
    const pageProps = usePage<ContractTypesIndexProps>().props;
    const { contracttypes, auth, stats } = pageProps;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<ContractTypeFilters>({
        name: urlParams.get('name') || '',
        is_active: urlParams.get('is_active') || '',
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');

    const [modalState, setModalState] = useState<ContractTypeModalState>({
        isOpen: false,
        mode: '',
        data: null
    });

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'contract-types.destroy',
        defaultMessage: t('Are you sure you want to delete this contract type?')
    });

    const handleFilter = () => {
        router.get(route('contract-types.index'), { ...filters, per_page: perPage, sort: sortField, direction: sortDirection }, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('contract-types.index'), { ...filters, per_page: perPage, sort: field, direction }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({ name: '', is_active: '' });
        router.get(route('contract-types.index'), { per_page: perPage });
    };

    const handleStatusFilter = (status: string) => {
        const newFilters = { ...filters, is_active: status };
        setFilters(newFilters);
        if (!status) {
            router.get(route('contract-types.index'), {}, { preserveState: false, replace: true });
        } else {
            router.get(route('contract-types.index'), { ...newFilters, per_page: perPage, sort: sortField, direction: sortDirection }, { preserveState: true, replace: true });
        }
    };

    const openModal = (mode: 'add' | 'edit', data: ContractType | null = null) => {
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
            key: 'contracts_count',
            header: t('Contract Count'),
            sortable: true,
            render: (value: number, contracttype: ContractType) => {
                const totalCount = value ?? 0;
                return (
                    <div className="space-y-1">
                        <div className="flex flex-wrap gap-1">
                            <Badge
                                key={totalCount}
                                variant="outline"
                                className={`text-xs bg-blue-50 dark:bg-blue-900/30 border-blue-200 dark:border-blue-800 text-blue-700 dark:text-blue-400 ${contracttype.is_active ? 'hover:bg-blue-100 dark:hover:bg-blue-900/50 cursor-pointer' : ''}`}
                                onClick={() => contracttype.is_active && router.get(route('contract.index'), { type_id: contracttype.id.toString() })}
                            >
                                {totalCount}
                            </Badge>
                        </div>
                    </div>
                );
            }
        },
        {
            key: 'is_active',
            header: t('Status'),
            sortable: false,
            render: (value: boolean) => (
                <span className={`px-2 py-1 rounded-full text-sm ${value ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400'}`}>
                    {value ? t('Active') : t('Inactive')}
                </span>
            )
        },
        ...(auth.user?.permissions?.some((p: string) => ['edit-contract-types', 'delete-contract-types'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, contracttype: ContractType) => (
                <div className="flex gap-1">
                    <TooltipProvider>
                        {auth.user?.permissions?.includes('edit-contract-types') && (contracttype.creator_id === auth.user?.id || contracttype.created_by === auth.user?.id) && (
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openModal('edit', contracttype)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                        <EditIcon className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('delete-contract-types') && (contracttype.creator_id === auth.user?.id || contracttype.created_by === auth.user?.id) && (
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(contracttype.id)} className="h-8 w-8 p-0 text-destructive hover:text-destructive">
                                        <Trash2 className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Delete')}</p></TooltipContent>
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
                { label: t('Contract'), url: route('contract.index') },
                { label: t('Contract Types') }
            ]}
            pageTitle={t('Manage Contract Types')}
            pageActions={
                <div className="flex items-center gap-2">
                    <TooltipProvider>
                        <Tooltip delayDuration={100}>
                            <TooltipTrigger asChild>
                                <Button variant="ghost" size="sm" className="h-9 w-9 p-0 text-blue-500 dark:text-blue-300 bg-blue-50 dark:bg-blue-950/40 hover:bg-blue-100 dark:hover:bg-blue-900/40 hover:text-blue-600 dark:hover:text-blue-300">
                                    <Info className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent side="bottom" align="end" className="max-w-56 bg-blue-50 dark:bg-blue-950 border border-blue-200 dark:border-blue-800">
                                <div className="flex items-start gap-2 p-1">
                                    <Info className="h-4 w-4 text-blue-500 dark:text-blue-400 flex-shrink-0 mt-0.5" />
                                    <p className="text-xs text-blue-700 dark:text-blue-300 leading-relaxed">
                                        {t('Click the contract count of an ACTIVE contract type to view all contracts associated with that type.')}
                                    </p>
                                </div>
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                    <TooltipProvider>
                        {auth.user?.permissions?.includes('create-contract-types') && (
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => openModal('add')}>
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Create')}</p></TooltipContent>
                            </Tooltip>
                        )}
                    </TooltipProvider>
                </div>
            }
        >
            <Head title={t('Contract Types')} />

            <Card className="shadow-sm min-w-0">
                {/* Search & Controls Header */}
                <CardContent className="p-3 sm:p-4 border-b bg-gray-50/50 dark:bg-muted/30">
                    {/* Row 1 (mobile: stacked, sm+: single row) */}
                    <div className="flex flex-wrap items-center gap-2">
                        {/* Search takes available width, shrinks to fit siblings */}
                        <div className="flex-1 min-w-[140px]">
                            <SearchInput
                                value={filters.name}
                                onChange={(value) => setFilters({ ...filters, name: value })}
                                onSearch={handleFilter}
                                placeholder={t('Search...')}
                            />
                        </div>
                        {/* Status filter pills — wrap naturally if needed */}
                        <div className="flex flex-wrap gap-1 shrink-0">
                            {([
                                ['', t('All'), 'gray', stats?.total ?? 0],
                                ['1', t('Active'), 'green', stats?.active ?? 0],
                                ['0', t('Inactive'), 'red', stats?.inactive ?? 0],
                            ] as const).map(([val, label, color, count]) => {
                                const isSelected = filters.is_active === val;
                                const cls = color === 'gray'
                                    ? isSelected ? 'bg-gray-500 text-white border-gray-500' : 'bg-white dark:bg-muted text-gray-500 dark:text-gray-400 border-gray-300 dark:border-gray-600 hover:bg-gray-100 dark:hover:bg-muted/80 hover:text-gray-600'
                                    : color === 'green'
                                    ? isSelected ? 'bg-green-600 text-white border-green-600' : 'bg-white dark:bg-muted text-green-600 dark:text-green-400 border-green-400 dark:border-green-700 hover:bg-green-50 dark:hover:bg-green-900/20'
                                    : isSelected ? 'bg-red-500 text-white border-red-500' : 'bg-white dark:bg-muted text-red-500 dark:text-red-400 border-red-400 dark:border-red-700 hover:bg-red-50 dark:hover:bg-red-900/20';
                                return (
                                    <button key={val} onClick={() => handleStatusFilter(val)}
                                        className={`px-2.5 py-1.5 rounded-md text-xs sm:text-sm font-medium border transition-colors whitespace-nowrap ${cls}`}>
                                        {label} ({count})
                                    </button>
                                );
                            })}
                        </div>
                        {/* Per-page selector — stays right, never shrinks */}
                        <div className="shrink-0 ml-auto">
                            <PerPageSelector routeName="contract-types.index" filters={{ ...filters }} />
                        </div>
                    </div>
                </CardContent>

                {/* Table Content */}
                <CardContent className="p-0">
                    <div className="overflow-x-auto overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none">
                        <div className="min-w-[480px]">
                            <DataTable
                                data={contracttypes?.data || []}
                                columns={tableColumns}
                                onSort={handleSort}
                                sortKey={sortField}
                                sortDirection={sortDirection as 'asc' | 'desc'}
                                className="rounded-none"
                                emptyState={
                                    <NoRecordsFound
                                        icon={TagIcon}
                                        title={t('No Contract Types found')}
                                        description={t('Get started by creating your first Contract Type.')}
                                        hasFilters={!!(filters.name || filters.is_active)}
                                        onClearFilters={clearFilters}
                                        createPermission="create-contract-types"
                                        onCreateClick={() => openModal('add')}
                                        createButtonText={t('Create Contract Type')}
                                        className="h-auto"
                                    />
                                }
                            />
                        </div>
                    </div>
                </CardContent>

                {/* Pagination Footer */}
                <CardContent className="px-3 sm:px-4 py-2 border-t bg-gray-50/30 dark:bg-muted/20">
                    <Pagination
                        data={contracttypes || { data: [], links: [], meta: {} }}
                        routeName="contract-types.index"
                        filters={{ ...filters, per_page: perPage }}
                    />
                </CardContent>
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <EditContractType
                        contracttype={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Contract Type')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
