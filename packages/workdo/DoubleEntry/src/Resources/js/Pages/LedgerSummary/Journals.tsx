import { Fragment, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { FileText, Plus, ChevronDown, ChevronRight, Edit, Trash2, CheckCircle, ShieldCheck } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import NoRecordsFound from '@/components/no-records-found';
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { SearchInput } from "@/components/ui/search-input";
import { formatDate, formatCurrency } from '@/utils/helpers';
import { LedgerSummaryProps } from './types';
import LedgerTabs from './LedgerTabs';

export default function Index() {
    const { t } = useTranslation();
    const { entries, accounts, auth } = usePage<LedgerSummaryProps>().props;
    // Stage C3: approval of manual journals (company setting, off by default).
    const approvalEnabled = Boolean((usePage().props as any).approvalEnabled);
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState({
        search: urlParams.get('search') || '',
        status: urlParams.get('status') || '',
        account_id: urlParams.get('account_id') || '',
        date_range: (() => {
            const fromDate = urlParams.get('date_from');
            const toDate = urlParams.get('date_to');
            return (fromDate && toDate) ? `${fromDate} - ${toDate}` : '';
        })()
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const [showFilters, setShowFilters] = useState(false);
    const [expandedRows, setExpandedRows] = useState<Set<number>>(new Set());

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'double-entry.manual-journal-entries.destroy',
        defaultMessage: t('Are you sure you want to delete this journal entry?')
    });

    // Filters as the server reads them: the date range as two dates.
    const [date_from = '', date_to = ''] = (filters.date_range || '').split(' - ');
    const query = { view: 'journals', search: filters.search, status: filters.status, account_id: filters.account_id, date_from, date_to };

    const handleFilter = () => {
        router.get(route('double-entry.ledger-summary.index'), {...query, per_page: perPage}, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({ search: '', status: '', account_id: '', date_range: '' });
        router.get(route('double-entry.ledger-summary.index'), {view: 'journals', per_page: perPage});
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

    const [postId, setPostId] = useState<number | null>(null);
    const handlePostClick = (e: React.MouseEvent, entryId: number) => {
        e.stopPropagation();
        setPostId(entryId);
    };
    const confirmPost = () => {
        if (postId) router.post(route('double-entry.manual-journal-entries.post', postId));
        setPostId(null);
    };

    const handleDeleteClick = (e: React.MouseEvent, entryId: number) => {
        e.stopPropagation();
        openDeleteDialog(entryId);
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Reports')},
                {label: t('Ledger Summary')}
            ]}
            pageTitle={t('Ledger Summary')}
            pageActions={can('create-journal-entries') &&
                <Button
                    size="sm"
                    onClick={() => router.visit(route('double-entry.manual-journal-entries.create'))}
                    className="gap-2"
                >
                    <Plus className="h-4 w-4" />
                    {t('New draft journal')}
                </Button>
            }
        >
            <Head title={t('Ledger Summary')} />

            <Card className="shadow-sm">
                <LedgerTabs active="journals" />
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-white/5">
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
                                    filters={query}
                                />
                                <div className="relative">
                                    <FilterButton
                                        showFilters={showFilters}
                                        onToggle={() => setShowFilters(!showFilters)}
                                    />
                                    {(() => {
                                        const activeFilters = [filters.status, filters.account_id, filters.date_range].filter(f => f !== '' && f !== null && f !== undefined).length;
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
                    <CardContent className="p-3 sm:p-4 lg:p-6 bg-blue-50/30 dark:bg-blue-950/40 border-b">
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2">{t('Status')}</label>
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
                                <label className="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2">{t('Account')}</label>
                                <Select value={filters.account_id} onValueChange={(value) => setFilters({...filters, account_id: value})}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('All Accounts')} />
                                    </SelectTrigger>
                                    <SelectContent searchable>
                                        {accounts.map((account) => (
                                            <SelectItem key={account.id} value={account.id.toString()}>
                                                {account.account_code} - {account.account_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2">{t('Date Range')}</label>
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
                                    <thead className="bg-gray-100 dark:bg-gray-800 sticky top-0">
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
                                            <Fragment key={entry.id}>
                                                <tr className="border-t hover:bg-gray-50 dark:hover:bg-gray-800 cursor-pointer" onClick={() => toggleRow(entry.id)}>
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
                                                            entry.status === 'posted' ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300' : 
                                                            entry.status === 'draft' ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300' :
                                                            'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300'
                                                        }`}>
                                                            {t(entry.status === 'posted' ? 'Posted' : entry.status === 'draft' ? 'Draft' : 'Reversed')}
                                                        </span>
                                                        {(entry as any).approved_by_name ? <p className="mt-1 text-xs text-muted-foreground">{t('Approved by {{name}}', { name: (entry as any).approved_by_name })}</p>
                                                            : approvalEnabled && entry.status === 'draft' && entry.entry_type === 'manual' && <p className="mt-1 text-xs text-amber-700 dark:text-amber-300">{t('Waiting for approval')}</p>}
                                                    </td>
                                                    <td className="px-4 py-3 text-sm text-center">
                                                        {entry.status === 'draft' && entry.entry_type === 'manual' ? (
                                                            <div className="flex items-center justify-center gap-1">
                                                                <TooltipProvider>
                                                                    {(entry as any).can_approve && <Tooltip delayDuration={0}>
                                                                        <TooltipTrigger asChild>
                                                                            <Button variant="ghost" size="sm" aria-label={t('Approve')}
                                                                                onClick={(e) => { e.stopPropagation(); router.post(route('account.journal-entries.approve', entry.id), {}, { preserveScroll: true }); }}
                                                                                className="h-8 w-8 p-0 text-emerald-600 hover:text-emerald-700 dark:text-emerald-400">
                                                                                <ShieldCheck className="h-4 w-4" />
                                                                            </Button>
                                                                        </TooltipTrigger>
                                                                        <TooltipContent><p>{t('Approve')}</p></TooltipContent>
                                                                    </Tooltip>}
                                                                    {can('create-journal-entries') && !(approvalEnabled && !(entry as any).approved_by_name) && <Tooltip delayDuration={0}>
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
                                                                    </Tooltip>}
                                                                    
                                                                    {can('create-journal-entries') && <Tooltip delayDuration={0}>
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
                                                                    </Tooltip>}
                                                                    
                                                                    {can('delete-journal-entries') && <Tooltip delayDuration={0}>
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
                                                                    </Tooltip>}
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
                                                                    <tr className="text-xs text-gray-600 dark:text-gray-400">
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
                                            </Fragment>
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
                            hasFilters={!!(filters.search || filters.status || filters.account_id || filters.date_range)}
                            onClearFilters={clearFilters}
                            className="h-auto py-12"
                        />
                    )}
                </CardContent>

                <CardContent className="px-2 sm:px-4 py-2 border-t bg-gray-50/30 dark:bg-white/5 overflow-x-auto">
                    <Pagination
                        data={entries || { data: [], links: [], meta: {} }}
                        routeName="double-entry.ledger-summary.index"
                        filters={{...query, per_page: perPage}}
                    />
                </CardContent>
            </Card>

            <ConfirmationDialog
                open={postId !== null}
                onOpenChange={() => setPostId(null)}
                title={t('Post Journal Entry')}
                message={t('A posted journal counts in the books and can no longer be edited. Post it?')}
                confirmText={t('Post')}
                onConfirm={confirmPost}
            />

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
