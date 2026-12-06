import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { usePageButtons } from '@/hooks/usePageButtons';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { PerPageSelector } from '@/components/ui/per-page-selector';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table"; 
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Eye, XCircle, CheckCircle, Trash2, User } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { ListGridToggle } from '@/components/ui/list-grid-toggle';
import { formatCurrency, formatDate, getImagePath } from '@/utils/helpers';
import NoRecordsFound from '@/components/no-records-found';

interface DebitNote {
    id: number;
    debit_note_number: string;
    debit_note_date: string;
    vendor: {
        name: string;
        avatar?: string;
    };
    total_amount: number;
    applied_amount: number;
    balance_amount: number;
    status: string;
    reason: string;
    purchase_return?: {
        return_number: string;
    };
    approved_by?: {
        name: string;
        avatar?: string;
    };
}

interface DebitNoteFilters {
    search: string;
    vendor_id: string;
    status: string;
    purchase_return_id: string;
}

interface DebitNoteIndexProps {
    debitNotes: {
        data: DebitNote[];
        links: any[];
        meta: any;
    };
    vendors: Array<{id: number; name: string}>;
    purchaseReturns: Array<{id: number; return_number: string}>;
    filters: DebitNoteFilters;
    auth: any;
    [key: string]: any;
}

export default function Index() {
    const { t } = useTranslation();
    const { debitNotes, vendors, purchaseReturns, filters: initialFilters, auth } = usePage<DebitNoteIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<DebitNoteFilters>({
        search: initialFilters?.search || urlParams.get('search') || '',
        vendor_id: initialFilters?.vendor_id || urlParams.get('vendor_id') || '',
        status: initialFilters?.status || urlParams.get('status') || '',
        purchase_return_id: initialFilters?.purchase_return_id || urlParams.get('purchase_return_id') || ''
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [viewMode, setViewMode] = useState<'list' | 'grid'>(urlParams.get('view') as 'list' | 'grid' || 'list');
    const [showFilters, setShowFilters] = useState(false);

    useFlashMessages();

    // Component for debit note action buttons
    const DebitNoteActionButtons = ({ debitNote }: { debitNote: DebitNote }) => {
        const actionButtons = usePageButtons('xeroSyncDebitNoteBtn', { debit_note_id: debitNote.id, auth, status: debitNote.status });

        return (
            <>
                {actionButtons.map((button) => (
                    <div key={button.id}>{button.component}</div>
                ))}
            </>
        );
    };

    const pageButtons = usePageButtons('debitNoteBtn', 'Debit Note data');

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'account.debit-notes.destroy',
        defaultMessage: t('Are you sure you want to delete this debit note?')
    });

    const getStatusBadgeClasses = (status: string) => {
        switch (status) {
            case 'draft': return 'bg-gray-100 text-gray-800';
            case 'partial': return 'bg-yellow-100 text-yellow-800';
            case 'approved': return 'bg-green-100 text-green-800';
            case 'applied': return 'bg-blue-100 text-blue-800';
            default: return 'bg-gray-100 text-gray-800';
        }
    };

    const handleFilter = () => {
        router.get(route('account.debit-notes.index'), {...filters, per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode}, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('account.debit-notes.index'), {...filters, per_page: perPage, sort: field, direction, view: viewMode}, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({ search: '', vendor_id: '', status: '', purchase_return_id: '' });
        router.get(route('account.debit-notes.index'), {per_page: perPage, view: viewMode});
    };

    const tableColumns = [
        {
            key: 'debit_note_number',
            header: t('Debit Note Number'),
            sortable: true,
            render: (value: string, debitNote: DebitNote) =>
                auth.user?.permissions?.includes('view-debit-notes') ? (
                    <span className="text-blue-600 hover:text-blue-700 cursor-pointer" onClick={() => router.get(route('account.debit-notes.show', debitNote.id))}>{value}</span>
                ) : (
                    value
                )
        },
        {
            key: 'purchase_return',
            header: t('Purchase Return'),
            render: (value: any, debitNote: DebitNote) =>
                value?.return_number ? (
                    auth.user?.permissions?.includes('view-purchase-return-invoices') ? (
                        <span className="text-blue-600 hover:text-blue-700 cursor-pointer" onClick={() => router.get(route('purchase-returns.show', debitNote.purchase_return?.id))}>
                            {value.return_number}
                        </span>
                    ) : (
                        value.return_number
                    )
                ) : '-'
        },
        {
            key: 'vendor',
            header: t('Vendor'),
            render: (value: any) => (
                <div className="flex items-center gap-2">
                    <div className="w-8 h-8 rounded-lg overflow-hidden bg-gray-100 border flex items-center justify-center flex-shrink-0">
                        {value?.avatar ? (
                            <img src={getImagePath(value.avatar)} alt="Avatar" className="w-full h-full object-cover" />
                        ) : (
                            <User className="w-4 h-4 text-gray-400" />
                        )}
                    </div>
                    <span className="text-sm">{value?.name || '-'}</span>
                </div>
            )
        },
        {
            key: 'debit_note_date',
            header: t('Date'),
            sortable: false,
            render: (value: string) => formatDate(value)
        },
        {
            key: 'total_amount',
            header: t('Total Amount'),
            sortable: false,
            render: (value: number) => formatCurrency(parseFloat(value.toString()))
        },
        {
            key: 'balance_amount',
            header: t('Balance'),
            sortable: false,
        render: (value: number) => formatCurrency(parseFloat(value.toString()))
        },

        {
            key: 'status',
            header: t('Status'),
            sortable: false,
            render: (value: string) => (
                <span className={`px-2 py-1 rounded-full text-sm ${getStatusBadgeClasses(value)}`}>
                    {t(value.charAt(0).toUpperCase() + value.slice(1))}
                </span>
            )
        },
        {
            key: 'approved_by',
            header: t('Approved By'),
            render: (value: any) => value?.name || '-'
        },
        ...(auth.user?.permissions?.some((p: string) => ['view-debit-notes', 'approve-debit-notes', 'delete-debit-notes'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, debitNote: DebitNote) => (
                <div className="flex gap-1">
                    <TooltipProvider>
                        <DebitNoteActionButtons debitNote={debitNote} />
                        {debitNote.status === 'draft' && auth.user?.permissions?.includes('approve-debit-notes') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => router.post(route('account.debit-notes.approve', debitNote.id))}
                                        className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700"
                                    >
                                        <CheckCircle className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Approve')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}

                        {auth.user?.permissions?.includes('view-debit-notes') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => router.get(route('account.debit-notes.show', debitNote.id))}
                                        className="h-8 w-8 p-0 text-green-600 hover:text-green-700"
                                    >
                                        <Eye className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('View')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}

                        {debitNote.status === 'draft' && auth.user?.permissions?.includes('delete-debit-notes') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openDeleteDialog(debitNote.id)}
                                        className="h-8 w-8 p-0 text-red-600 hover:text-red-700"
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
                {label: t('Accounting'), url: route('account.index')},
                {label: t('Debit Notes')}
            ]}
            pageTitle={t('Manage Debit Notes')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>
                        {pageButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                    </TooltipProvider>
                </div>
            }
        >
            <Head title={t('Debit Notes')} />

            <Card className="shadow-sm">
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50">
                    <div className="flex flex-col gap-3 sm:gap-4">
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                            <div className="flex-1 min-w-0">
                                <SearchInput
                                    value={filters.search || ''}
                                    onChange={(value) => setFilters({...filters, search: value})}
                                    onSearch={handleFilter}
                                    placeholder={t('Search by debit note number...')}
                                    className="w-full"
                                />
                            </div>
                            <div className="flex items-center gap-2 flex-shrink-0">
                                <ListGridToggle
                                    currentView={viewMode}
                                    routeName="account.debit-notes.index"
                                    filters={{...filters, per_page: perPage}}
                                />
                                <PerPageSelector
                                    routeName="account.debit-notes.index"
                                    filters={{...filters, view: viewMode}}
                                    className="w-28 sm:w-32"
                                />
                                <div className="relative">
                                    <FilterButton
                                        showFilters={showFilters}
                                        onToggle={() => setShowFilters(!showFilters)}
                                    />
                                    {(() => {
                                        const activeFilters = [filters.vendor_id, filters.status, filters.purchase_return_id].filter(Boolean).length;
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
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4">
                            {auth.user?.permissions?.includes('manage-users') && (
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 mb-2">{t('Vendor')}</label>
                                    <Select value={filters.vendor_id} onValueChange={(value) => setFilters({...filters, vendor_id: value})}>
                                        <SelectTrigger>
                                            <SelectValue placeholder={t('Filter by vendor')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {vendors.map((vendor) => (
                                                <SelectItem key={vendor.id} value={vendor.id.toString()}>
                                                    {vendor.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-2">{t('Status')}</label>
                                <Select value={filters.status} onValueChange={(value) => setFilters({...filters, status: value})}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by status')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="draft">{t('Draft')}</SelectItem>
                                        <SelectItem value="partial">{t('Partial')}</SelectItem>
                                        <SelectItem value="approved">{t('Approved')}</SelectItem>
                                        <SelectItem value="applied">{t('Applied')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-2">{t('Purchase Return')}</label>
                                <Select value={filters.purchase_return_id} onValueChange={(value) => setFilters({...filters, purchase_return_id: value})}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by purchase return')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {purchaseReturns.map((purchaseReturn) => (
                                            <SelectItem key={purchaseReturn.id} value={purchaseReturn.id.toString()}>
                                                {purchaseReturn.return_number}
                                            </SelectItem>
                                        ))}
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
                                    data={debitNotes.data}
                                    columns={tableColumns}
                                    onSort={handleSort}
                                    sortKey={sortField}
                                    sortDirection={sortDirection as 'asc' | 'desc'}
                                    className="rounded-none"
                                    emptyState={
                                        <NoRecordsFound
                                            icon={XCircle}
                                            title={t('No debit notes found')}
                                            description={t('Debit notes are automatically created from purchase returns.')}
                                            hasFilters={!!(filters.search || filters.vendor_id || filters.status || filters.purchase_return_id)}
                                            onClearFilters={clearFilters}
                                            className="h-auto"
                                        />
                                    }
                                />
                            </div>
                        </div>
                    ) : (
                        <div className="overflow-auto max-h-[70vh] p-6">
                            {debitNotes.data.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 2xl:grid-cols-5 gap-4">
                                    {debitNotes.data.map((debitNote) => (
                                        <Card key={debitNote.id} className="border border-gray-200 dark:border-gray-700 flex flex-col hover:shadow-md transition-shadow">
                                            {/* Card Header */}
                                            <div className="flex items-start justify-between p-4 pb-3 border-b border-gray-200 dark:border-gray-700">
                                                <div className="flex-1 min-w-0">
                                                    {auth.user?.permissions?.includes('view-debit-notes') ? (
                                                        <h3 className="font-semibold text-sm text-blue-600 hover:text-blue-700 cursor-pointer truncate" onClick={() => router.get(route('account.debit-notes.show', debitNote.id))}>{debitNote.debit_note_number}</h3>
                                                    ) : (
                                                        <h3 className="font-semibold text-sm text-gray-900 truncate">{debitNote.debit_note_number}</h3>
                                                    )}
                                                    <p className="text-xs text-gray-500 mt-0.5">{formatDate(debitNote.debit_note_date)}</p>
                                                </div>
                                                <span className={`ml-2 px-2 py-0.5 rounded-full text-sm flex-shrink-0 ${getStatusBadgeClasses(debitNote.status)}`}>
                                                    {t(debitNote.status.charAt(0).toUpperCase() + debitNote.status.slice(1))}
                                                </span>
                                            </div>

                                            {/* Card Body */}
                                            <div className="p-4 flex-1 space-y-3">
                                                {/* Vendor */}
                                                <div className="flex items-center gap-2">
                                                    <div className="w-7 h-7 rounded-full overflow-hidden bg-gray-100 border flex items-center justify-center flex-shrink-0">
                                                        {debitNote.vendor?.avatar ? (
                                                            <img src={getImagePath(debitNote.vendor.avatar)} alt="Avatar" className="w-full h-full object-cover" />
                                                        ) : (
                                                            <User className="w-3 h-3 text-gray-400" />
                                                        )}
                                                    </div>
                                                    <p className="text-sm text-gray-800 truncate font-medium">{debitNote.vendor?.name || '-'}</p>
                                                </div>

                                                {/* Purchase Return */}
                                                {debitNote.purchase_return && (
                                                    <div className="flex items-center justify-between">
                                                        <span className="text-xs text-gray-500">{t('Purchase Return')}</span>
                                                        {auth.user?.permissions?.includes('view-purchase-return-invoices') ? (
                                                            <span className="text-xs text-blue-600 cursor-pointer hover:underline truncate max-w-[120px]" onClick={() => router.get(route('purchase-returns.show', debitNote.purchase_return.id))}>{debitNote.purchase_return.return_number}</span>
                                                        ) : (
                                                            <span className="text-xs text-gray-700 truncate max-w-[120px]">{debitNote.purchase_return.return_number}</span>
                                                        )}
                                                    </div>
                                                )}

                                                {/* Amounts */}
                                                <div className="bg-gray-50 rounded-lg p-3 space-y-2">
                                                    <div className="grid grid-cols-2 gap-2 text-xs">
                                                        <div>
                                                            <p className="text-gray-500">{t('Total')}</p>
                                                            <p className="font-semibold text-gray-900">{formatCurrency(parseFloat(debitNote.total_amount.toString()))}</p>
                                                        </div>
                                                        <div className="text-right">
                                                            <p className="text-gray-500">{t('Applied')}</p>
                                                            <p className="font-semibold text-blue-600">{formatCurrency(parseFloat(debitNote.applied_amount.toString()))}</p>
                                                        </div>
                                                    </div>
                                                    <div className="h-1.5 bg-gray-200 rounded-full overflow-hidden">
                                                        <div
                                                            className="h-1.5 bg-blue-500 rounded-full transition-all"
                                                            style={{ width: debitNote.total_amount > 0 ? `${Math.min((parseFloat(debitNote.applied_amount.toString()) / parseFloat(debitNote.total_amount.toString())) * 100, 100)}%` : '0%' }}
                                                        />
                                                    </div>
                                                    <div className="flex justify-between items-center border-t pt-2">
                                                        <span className="text-xs font-semibold text-gray-700">{t('Balance')}</span>
                                                        <span className="text-sm font-bold text-green-600">{formatCurrency(parseFloat(debitNote.balance_amount.toString()))}</span>
                                                    </div>
                                                </div>

                                                {/* Reason */}
                                                {debitNote.reason && (
                                                    <div>
                                                        <p className="text-xs text-gray-500 mb-0.5">{t('Reason')}</p>
                                                        <p className="text-xs text-gray-800 line-clamp-2">{debitNote.reason}</p>
                                                    </div>
                                                )}

                                                {/* Approved By */}
                                                {debitNote.approved_by && (
                                                    <div className="flex items-center gap-2">
                                                        <div className="w-5 h-5 rounded-full overflow-hidden bg-gray-100 border flex items-center justify-center flex-shrink-0">
                                                            {debitNote.approved_by.avatar ? (
                                                                <img src={getImagePath(debitNote.approved_by.avatar)} alt="Avatar" className="w-full h-full object-cover" />
                                                            ) : (
                                                                <User className="w-3 h-3 text-gray-400" />
                                                            )}
                                                        </div>
                                                        <span className="text-xs text-gray-500">{t('Approved by')}</span>
                                                        <span className="text-xs text-gray-800 truncate font-medium">{debitNote.approved_by.name}</span>
                                                    </div>
                                                )}
                                            </div>

                                            {/* Card Footer */}
                                            <div className="flex items-center justify-end p-2 border-t border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/50 gap-1">
                                                <TooltipProvider>
                                                    <DebitNoteActionButtons debitNote={debitNote} />
                                                    {debitNote.status === 'draft' && auth.user?.permissions?.includes('approve-debit-notes') && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => router.post(route('account.debit-notes.approve', debitNote.id))} className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700">
                                                                    <CheckCircle className="h-4 w-4" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('Approve')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {auth.user?.permissions?.includes('view-debit-notes') && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => router.get(route('account.debit-notes.show', debitNote.id))} className="h-8 w-8 p-0 text-green-600 hover:text-green-700">
                                                                    <Eye className="h-4 w-4" />
                                                                </Button>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('View')}</p></TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                    {debitNote.status === 'draft' && auth.user?.permissions?.includes('delete-debit-notes') && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(debitNote.id)} className="h-8 w-8 p-0 text-destructive hover:text-destructive">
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
                                    icon={XCircle}
                                    title={t('No debit notes found')}
                                    description={t('Debit notes are automatically created from purchase returns.')}
                                    hasFilters={!!(filters.search || filters.vendor_id || filters.status || filters.purchase_return_id)}
                                    onClearFilters={clearFilters}
                                />
                            )}
                        </div>
                    )}
                </CardContent>

                <CardContent className="px-2 sm:px-4 py-2 border-t bg-gray-50/30 overflow-x-auto">
                    <Pagination
                        data={{...debitNotes, ...debitNotes.meta}}
                        routeName="account.debit-notes.index"
                        filters={{...filters, per_page: perPage, view: viewMode}}
                    />
                </CardContent>
            </Card>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Debit Note')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
