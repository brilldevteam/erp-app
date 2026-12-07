import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { FileText, Plus, ChevronDown, ChevronRight, Edit, Trash2, CheckCircle } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import NoRecordsFound from '@/components/no-records-found';
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { SearchInput } from "@/components/ui/search-input";
import { formatDate, formatCurrency } from '@/utils/helpers';
import { LedgerSummaryProps } from './types';

export default function Index() {
    const { t } = useTranslation();
    const { entries, accounts, auth } = usePage<LedgerSummaryProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState({
        search: urlParams.get('search') || '',
        status: urlParams.get('status') || '',
        date_range: (() => {
            const fromDate = urlParams.get('date_from');
            const toDate = urlParams.get('date_to');
            return (fromDate && toDate) ? `${fromDate} - ${toDate}` : '';
        })()
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'desc');
    const [showFilters, setShowFilters] = useState(false);
    const [expandedRows, setExpandedRows] = useState<Set<number>>(new Set());

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'double-entry.manual-journal-entries.destroy',
        defaultMessage: t('Are you sure you want to delete this journal entry?')
    });

    const handleFilter = () => {
        const filterParams: any = {...filters};
        if (filters.date_range) {
            const [fromDate, toDate] = filters.date_range.split(' - ');
            filterParams.date_from = fromDate;
            filterParams.date_to = toDate;
        }
        delete filterParams.date_range;
        router.get(route('double-entry.ledger-summary.index'), {...filterParams, per_page: perPage, sort: sortField, direction: sortDirection}, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('double-entry.ledger-summary.index'), {...filters, per_page: perPage, sort: field, direction}, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({ search: '', status: '', date_range: '' });
        router.get(route('double-entry.ledger-summary.index'), {per_page: perPage});
    };

    const toggleRow = (id: number) => {
        const newExpanded = new Set(expandedRows);
        if (newExpanded.has(id)) {
            newExpanded.delete(id);
        } else {
            newExpanded.add(id);
        }
        setExpandedRows(newExpanded);
    };

    const handleEditClick = (e: React.MouseEvent, entryId: number) => {
        e.stopPropagation();
        router.visit(route('double-entry.manual-journal-entries.edit', entryId));
    };

    const handlePostClick = (e: React.MouseEvent, entryId: number) => {
        e.stopPropagation();
        router.post(route('double-entry.manual-journal-entries.post', entryId));
    };

    const handleDeleteClick = (e: React.MouseEvent, entryId: number) => {
        e.stopPropagation();
        openDeleteDialog(entryId);
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Double Entry')},
                {label: t('Ledger Summary')}
            ]}
            pageTitle={t('Ledger Summary')}
            pageActions={
                <Button
                    size="sm"
                    onClick={() => router.visit(route('double-entry.manual-journal-entries.create'))}
                    className="gap-2"
                >
                    <Plus className="h-4 w-4" />
                </Button>
            }
        >
            <Head title={t('Ledger Summary')} />

            <Card className="shadow-sm">
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50">
                    <div className="flex flex-col gap-3 sm:gap-4">
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                            <div className="flex-1 min-w-0">
                                <SearchInput
                                    value={filters.search}
                                    onChange={(value) => setFilters({...filters, search: value})}
                                    onSearch={handleFilter}
                                    placeholder={t('Search journal entries...')}
                                    className="w-full"
                                />
                            </div>
                            <div className="flex items-center gap-2 flex-shrink-0">
                                <PerPageSelector
                                    routeName="double-entry.ledger-summary.index"
                                    filters={filters}
                                />
                                <div className="relative">
                                    <FilterButton
                                        showFilters={showFilters}
                                        onToggle={() => setShowFilters(!showFilters)}
                                    />
                                    {(() => {
                                        const activeFilters = [filters.status, filters.date_range].filter(f => f !== '' && f !== null && f !== undefined).length;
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
                                <label className="block text-sm font-medium text-gray-700 mb-2">{t('Status')}</label>
                                <Select value={filters.status} onValueChange={(value) => setFilters({...filters, status: value})}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by Status')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="draft">{t('Draft')}</SelectItem>
                                        <SelectItem value="posted">{t('Posted')}</SelectItem>
                                        <SelectItem value="reversed">{t('Reversed')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-2">{t('Date Range')}</label>
                                <DateRangePicker
                                    value={filters.date_range}
                                    onChange={(value) => setFilters({...filters, date_range: value})}
                                    placeholder={t('Select date range')}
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
                    {entries?.data && entries.data.length > 0 ? (
                        <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[60vh] w-full">
                            <div className="min-w-[1000px]">
                                <table className="w-full">
                                    <thead className="bg-gray-100 sticky top-0">
                                        <tr>
                                            <th className="px-4 py-3 text-left text-sm font-semibold w-12"></th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold">{t('Journal #')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold">{t('Date')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold">{t('Entry Type')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold">{t('Reference')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold">{t('Description')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold">{t('Total Debit')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold">{t('Total Credit')}</th>
                                            <th className="px-4 py-3 text-center text-sm font-semibold">{t('Status')}</th>
                                            <th className="px-4 py-3 text-center text-sm font-semibold">{t('Actions')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {entries.data.map((entry) => (
                                            <>
                                                <tr key={entry.id} className="border-t hover:bg-gray-50 dark:hover:bg-gray-800 cursor-pointer" onClick={() => toggleRow(entry.id)}>
                                                    <td className="px-4 py-3 text-sm">
                                                        {expandedRows.has(entry.id) ? <ChevronDown className="h-4 w-4" /> : <ChevronRight className="h-4 w-4" />}
                                                    </td>
                                                    <td className="px-4 py-3 text-sm font-medium">{entry.journal_number}</td>
                                                    <td className="px-4 py-3 text-sm">{formatDate(entry.journal_date)}</td>
                                                    <td className="px-4 py-3 text-sm capitalize">{entry.entry_type || '-'}</td>
                                                    <td className="px-4 py-3 text-sm">{entry.reference_type || '-'}</td>
                                                    <td className="px-4 py-3 text-sm">{entry.description}</td>
                                                    <td className="px-4 py-3 text-sm text-right">{formatCurrency(entry.total_debit)}</td>
                                                    <td className="px-4 py-3 text-sm text-right">{formatCurrency(entry.total_credit)}</td>
                                                    <td className="px-4 py-3 text-sm text-center">
                                                        <span className={`px-2 py-1 rounded-full text-sm ${
                                                            entry.status === 'posted' ? 'bg-green-100 text-green-800' : 
                                                            entry.status === 'draft' ? 'bg-yellow-100 text-yellow-800' :
                                                            'bg-gray-100 text-gray-800'
                                                        }`}>
                                                            {t(entry.status === 'posted' ? 'Posted' : entry.status === 'draft' ? 'Draft' : 'Reversed')}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3 text-sm text-center">
                                                        {entry.status === 'draft' ? (
                                                            <div className="flex items-center justify-center gap-1">
                                                                <TooltipProvider>
                                                                    <Tooltip delayDuration={0}>
                                                                        <TooltipTrigger asChild>
                                                                            <Button
                                                                                variant="ghost"
                                                                                size="sm"
                                                                                onClick={(e) => handlePostClick(e, entry.id)}
                                                                                className="h-8 w-8 p-0 text-purple-600 hover:text-purple-700 dark:text-purple-400 dark:hover:text-purple-300"
                                                                            >
                                                                                <CheckCircle className="h-4 w-4" />
                                                                            </Button>
                                                                        </TooltipTrigger>
                                                                        <TooltipContent>
                                                                            <p>{t('Post')}</p>
                                                                        </TooltipContent>
                                                                    </Tooltip>
                                                                    
                                                                    <Tooltip delayDuration={0}>
                                                                        <TooltipTrigger asChild>
                                                                            <Button
                                                                                variant="ghost"
                                                                                size="sm"
                                                                                onClick={(e) => handleEditClick(e, entry.id)}
                                                                                className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300"
                                                                            >
                                                                                <Edit className="h-4 w-4" />
                                                                            </Button>
                                                                        </TooltipTrigger>
                                                                        <TooltipContent>
                                                                            <p>{t('Edit')}</p>
                                                                        </TooltipContent>
                                                                    </Tooltip>
                                                                    
                                                                    <Tooltip delayDuration={0}>
                                                                        <TooltipTrigger asChild>
                                                                            <Button
                                                                                variant="ghost"
                                                                                size="sm"
                                                                                onClick={(e) => handleDeleteClick(e, entry.id)}
                                                                                className="h-8 w-8 p-0 text-destructive hover:text-destructive dark:text-red-400 dark:hover:text-red-300"
                                                                            >
                                                                                <Trash2 className="h-4 w-4" />
                                                                            </Button>
                                                                        </TooltipTrigger>
                                                                        <TooltipContent>
                                                                            <p>{t('Delete')}</p>
                                                                        </TooltipContent>
                                                                    </Tooltip>
                                                                </TooltipProvider>
                                                            </div>
                                                        ) : (
                                                            <span className="text-gray-400 text-xs">-</span>
                                                        )}
                                                    </td>
                                                </tr>
                                                {expandedRows.has(entry.id) && (
                                                    <tr>
                                                        <td colSpan={10} className="px-4 py-2 bg-gray-50 dark:bg-gray-800">
                                                            <table className="w-full">
                                                                <thead>
                                                                    <tr className="text-xs text-gray-600">
                                                                        <th className="px-4 py-2 text-left">{t('Account Code')}</th>
                                                                        <th className="px-4 py-2 text-left">{t('Account Name')}</th>
                                                                        <th className="px-4 py-2 text-left">{t('Description')}</th>
                                                                        <th className="px-4 py-2 text-right">{t('Debit')}</th>
                                                                        <th className="px-4 py-2 text-right">{t('Credit')}</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    {entry.items && entry.items.map((item, idx) => (
                                                                        <tr key={idx} className="text-sm">
                                                                            <td className="px-4 py-2">{item.account_code}</td>
                                                                            <td className="px-4 py-2">{item.account_name}</td>
                                                                            <td className="px-4 py-2">{item.description || '-'}</td>
                                                                            <td className="px-4 py-2 text-right">{item.debit_amount > 0 ? formatCurrency(item.debit_amount) : '-'}</td>
                                                                            <td className="px-4 py-2 text-right">{item.credit_amount > 0 ? formatCurrency(item.credit_amount) : '-'}</td>
                                                                        </tr>
                                                                    ))}
                                                                </tbody>
                                                            </table>
                                                        </td>
                                                    </tr>
                                                )}
                                            </>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    ) : (
                        <NoRecordsFound
                            icon={FileText}
                            title={t('No ledger entries found')}
                            description={t('No journal entries found for the selected filters.')}
                            hasFilters={!!(filters.search || filters.status)}
                            onClearFilters={clearFilters}
                            className="h-auto py-12"
                        />
                    )}
                </CardContent>

                <CardContent className="px-2 sm:px-4 py-2 border-t bg-gray-50/30 overflow-x-auto">
                    <Pagination
                        data={entries || { data: [], links: [], meta: {} }}
                        routeName="double-entry.ledger-summary.index"
                        filters={{...filters, per_page: perPage}}
                    />
                </CardContent>
            </Card>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Journal Entry')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
