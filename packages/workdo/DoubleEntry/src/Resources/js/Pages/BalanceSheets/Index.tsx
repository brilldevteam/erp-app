import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { usePageButtons } from '@/hooks/usePageButtons';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Eye, Trash2, FileText, CheckCircle, GitCompare, Calendar, Download, FileSpreadsheet, Printer } from "lucide-react";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

import NoRecordsFound from '@/components/no-records-found';
import Generate from './Generate';
import YearEndClose, { YEAR_END_CLOSE_ENABLED } from './YearEndClose';
import { BalanceSheet, BalanceSheetsIndexProps, BalanceSheetFilters } from './types';
import { formatDate, formatCurrency } from '@/utils/helpers';
import { formatBalanceSheetPeriod } from './period';

export default function Index() {
    const { t } = useTranslation();
    const { balanceSheets, auth } = usePage<BalanceSheetsIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<BalanceSheetFilters>({
        financial_year: urlParams.get('financial_year') || '',
        status: urlParams.get('status') || '',
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || 'balance_sheet_date');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'desc');
    const [showFilters, setShowFilters] = useState(false);
    const [showGenerateModal, setShowGenerateModal] = useState(false);
    const [showYearEndModal, setShowYearEndModal] = useState(false);

    useFlashMessages();
    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'BalanceSheet', settingKey: 'GoogleDrive BalanceSheet' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'BalanceSheet', settingKey: 'OneDrive BalanceSheet' });
    const dropboxBtn = usePageButtons('dropboxBtn', { module: 'BalanceSheet', settingKey: 'Dropbox BalanceSheet' });
    const boxBtn = usePageButtons('boxBtn', { module: 'BalanceSheet', settingKey: 'Box BalanceSheet' });

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'double-entry.balance-sheets.destroy',
        defaultMessage: t('Are you sure you want to delete this balance sheet?')
    });

    const handleFilter = () => {
        router.get(route('double-entry.balance-sheets.list'), {...filters, per_page: perPage, sort: sortField, direction: sortDirection}, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('double-entry.balance-sheets.list'), {...filters, per_page: perPage, sort: field, direction}, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({
            financial_year: '',
            status: '',
        });
        router.get(route('double-entry.balance-sheets.list'), {per_page: perPage, sort: sortField, direction: sortDirection});
    };

    const handleFinalize = (id: number) => {
        router.post(route('double-entry.balance-sheets.finalize', id), {}, {
            preserveState: true,
            onSuccess: () => {
                // Success message will be handled by flash messages
            }
        });
    };



    const tableColumns = [
        {
            key: 'balance_sheet_date',
            header: t('Date'),
            sortable: true,
            render: (_: string, row: BalanceSheet) => formatBalanceSheetPeriod(row)
        },
        {
            key: 'financial_year',
            header: t('Financial Year'),
            sortable: true
        },
        {
            key: 'total_assets',
            header: t('Total Assets'),
            sortable: false,
            render: (value: number) => formatCurrency(value)
        },
        {
            key: 'total_liabilities',
            header: t('Total Liabilities'),
            sortable: false,
            render: (value: number) => formatCurrency(value)
        },
        {
            key: 'total_equity',
            header: t('Total Equity'),
            sortable: false,
            render: (value: number) => formatCurrency(value)
        },
        {
            key: 'is_balanced',
            header: t('Balanced'),
            sortable: false,
            render: (value: boolean) => (
                <span className={`px-2 py-1 rounded-full text-sm ${
                    value ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300' : 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300'
                }`}>
                    {t(value ? 'Yes' : 'No')}
                </span>
            )
        },
        {
            key: 'status',
            header: t('Status'),
            sortable: true,
            render: (value: string) => (
                <span className={`px-2 py-1 rounded-full text-sm ${
                    value === 'finalized' ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300' : 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300'
                }`}>
                    {t(value === 'finalized' ? 'Finalized' : 'Draft')}
                </span>
            )
        },
        ...(auth.user?.permissions?.some((p: string) => ['view-balance-sheets', 'print-balance-sheets', 'finalize-balance-sheets', 'delete-balance-sheets'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, balanceSheet: BalanceSheet) => (
                <div className="flex gap-1">
                    <TooltipProvider>
                    {auth.user?.permissions?.includes('finalize-balance-sheets') && balanceSheet.status === 'draft' && balanceSheet.is_balanced && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => handleFinalize(balanceSheet.id)}
                                        className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300"
                                    >
                                        <CheckCircle className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Finalize')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('print-balance-sheets') && (
                            <DropdownMenu>
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <DropdownMenuTrigger asChild>
                                            <Button variant="ghost" size="sm" className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                                <Download className="h-4 w-4" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                    </TooltipTrigger>
                                    <TooltipContent><p>{t('Download')}</p></TooltipContent>
                                </Tooltip>
                                <DropdownMenuContent align="end" className="min-w-[190px]">
                                    <DropdownMenuItem onSelect={() => window.open(route('double-entry.balance-sheets.print', balanceSheet.id) + '?download=pdf', '_blank')}>
                                        <Printer className="h-4 w-4" /> {t('Download as PDF')}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => { window.location.href = route('double-entry.balance-sheets.excel', balanceSheet.id); }}>
                                        <FileSpreadsheet className="h-4 w-4" /> {t('Download as Excel')}
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                        {auth.user?.permissions?.includes('view-balance-sheets') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => router.get(route('double-entry.balance-sheets.show', balanceSheet.id))}
                                        className="h-8 w-8 p-0 text-green-600 hover:text-green-700 dark:text-green-400 dark:hover:text-green-300"
                                    >
                                        <Eye className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('View')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('delete-balance-sheets') && balanceSheet.status === 'draft' && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openDeleteDialog(balanceSheet.id)}
                                        className="h-8 w-8 p-0 text-destructive hover:text-destructive dark:text-red-400 dark:hover:text-red-300"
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
                {label: t('Reports')},
                {label: t('Balance Sheets')}
            ]}
            pageTitle={t('Balance Sheets')}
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
                        {auth.user?.permissions?.includes('view-balance-sheet-comparisons') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="outline" size="sm" onClick={() => router.get(route('double-entry.balance-sheets.comparisons'))}>
                                        <GitCompare className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('View Comparisons')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {YEAR_END_CLOSE_ENABLED && auth.user?.permissions?.includes('year-end-close') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="outline" size="sm" onClick={() => setShowYearEndModal(true)}>
                                        <Calendar className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Year-End Close')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('create-balance-sheets') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => setShowGenerateModal(true)}>
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Generate Balance Sheet')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                    </TooltipProvider>
                </div>
            }
        >
            <Head title={t('Balance Sheets')} />

            <Card className="shadow-sm">
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-gray-800/50">
                    <div className="flex flex-col gap-3 sm:gap-4">
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                            <div className="flex-1 min-w-0">
                                <SearchInput
                                    value={filters.financial_year || ''}
                                    onChange={(value) => setFilters({...filters, financial_year: value})}
                                    onSearch={handleFilter}
                                    placeholder={t('Search by financial year...')}
                                    className="w-full"
                                />
                            </div>
                            <div className="flex items-center gap-2 flex-shrink-0">
                                <PerPageSelector
                                    routeName="double-entry.balance-sheets.list"
                                    filters={filters}
                                />
                                <div className="relative">
                                    <FilterButton
                                        showFilters={showFilters}
                                        onToggle={() => setShowFilters(!showFilters)}
                                    />
                                    {(() => {
                                        const activeFilters = [filters.status].filter(f => f !== '' && f !== null && f !== undefined).length;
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
                    <CardContent className="p-3 sm:p-4 lg:p-6 bg-blue-50/30 dark:bg-blue-900/20 border-b">
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Status')}</label>
                                <Select value={filters.status} onValueChange={(value) => setFilters({...filters, status: value})}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by Status')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="draft">{t('Draft')}</SelectItem>
                                        <SelectItem value="finalized">{t('Finalized')}</SelectItem>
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
                    <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800 max-h-[70vh] rounded-none w-full">
                        <div className="min-w-[800px]">
                            <DataTable
                                data={balanceSheets?.data || []}
                                columns={tableColumns}
                                onSort={handleSort}
                                sortKey={sortField}
                                sortDirection={sortDirection as 'asc' | 'desc'}
                                className="rounded-none"
                                emptyState={
                                    <NoRecordsFound
                                        icon={FileText}
                                        title={t('No Balance Sheets found')}
                                        description={t('Get started by generating your first balance sheet.')}
                                        hasFilters={!!(filters.financial_year || filters.status)}
                                        onClearFilters={clearFilters}
                                        createPermission="create-balance-sheets"
                                        onCreateClick={() => setShowGenerateModal(true)}
                                        createButtonText={t('Generate Balance Sheet')}
                                        className="h-auto"
                                    />
                                }
                            />
                        </div>
                    </div>
                </CardContent>

                <CardContent className="px-2 sm:px-4 py-2 border-t bg-gray-50/30 dark:bg-gray-800/30 overflow-x-auto">
                    <Pagination
                        data={balanceSheets || { data: [], links: [], meta: {} }}
                        routeName="double-entry.balance-sheets.list"
                        filters={{...filters, per_page: perPage}}
                    />
                </CardContent>
            </Card>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Balance Sheet')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />

            <Generate
                open={showGenerateModal}
                onOpenChange={setShowGenerateModal}
            />

            <YearEndClose
                open={showYearEndModal}
                onOpenChange={setShowYearEndModal}
            />
        </AuthenticatedLayout>
    );
}
