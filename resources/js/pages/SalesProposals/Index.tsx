import { useState, useMemo } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { differenceInDays } from 'date-fns';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { formatDate, formatCurrency, getImagePath } from '@/utils/helpers';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Avatar, AvatarImage, AvatarFallback } from "@/components/ui/avatar";
import {
    Plus, FileText, Eye, Trash2, RefreshCw, Edit as EditIcon, Download, Send, Check, X, Receipt,
    List, Columns3, FilePlus2, CheckCircle2, XCircle, AlertTriangle, Package, CreditCard, CalendarDays, Lightbulb, Clock
} from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { DataTable } from "@/components/ui/data-table";
import { SearchInput } from "@/components/ui/search-input";
import { PerPageSelector } from "@/components/ui/per-page-selector";
import { FilterButton } from '@/components/ui/filter-button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import NoRecordsFound from '@/components/no-records-found';
import { Pagination } from "@/components/ui/pagination";
import { ConfirmationDialog } from "@/components/ui/confirmation-dialog";
import { usePageButtons } from '@/hooks/usePageButtons';
import { cn } from '@/lib/utils';

interface SalesProposal {
    id: number;
    proposal_number: string;
    proposal_date: string;
    due_date: string;
    customer: { id: number; name: string; email: string; avatar?: string | null };
    subtotal: number;
    tax_amount: number;
    discount_amount: number;
    total_amount: number;
    payment_terms?: string | null;
    items?: { id: number }[];
    status: string;
    display_status: string;
    converted_to_invoice: boolean;
    invoice_id?: number;
    created_at: string;
    updated_at: string;
}

interface ProposalFilters {
    search: string;
    status: string;
    customer_id: string;
    date_range: string;
    date_from?: string;
    date_to?: string;
}

interface ProposalStats {
    total_count: number;
    total_value: number;
    overdue_count: number;
    draft_count: number;
    draft_value: number;
    sent_count: number;
    sent_value: number;
    accepted_count: number;
    accepted_value: number;
    accepted_active_count: number;
    rejected_count: number;
    rejected_value: number;
}

const STATUS_COLUMNS = [
    { key: 'draft', label: 'Draft', chip: 'bg-gray-100 dark:bg-gray-900 text-gray-700 dark:text-gray-200', dot: 'bg-gray-400 dark:bg-gray-500' },
    { key: 'sent', label: 'Sent', chip: 'bg-blue-100 dark:bg-blue-900 text-blue-700 dark:text-blue-200', dot: 'bg-blue-400 dark:bg-blue-500' },
    { key: 'accepted', label: 'Accepted', chip: 'bg-green-100 dark:bg-green-900 text-green-700 dark:text-green-200', dot: 'bg-green-400 dark:bg-green-500' },
    { key: 'rejected', label: 'Rejected', chip: 'bg-red-100 dark:bg-red-900 text-red-700 dark:text-red-200', dot: 'bg-red-400 dark:bg-red-500' },
] as const;

export default function Index() {
    const { t } = useTranslation();
    const { proposals, auth, customers, stats, boardData } = usePage<{
        proposals: { data: SalesProposal[]; [key: string]: any };
        auth: { user: { permissions: string[] } };
        customers: { id: number; name: string; email: string }[];
        stats: ProposalStats;
        boardData: Record<string, SalesProposal[]> | null;
    }>().props;

    const urlParams = useMemo(() => new URLSearchParams(window.location.search), []);

    const [filters, setFilters] = useState<ProposalFilters>({
        search: urlParams.get('search') || '',
        status: urlParams.get('status') || '',
        customer_id: urlParams.get('customer_id') || '',
        date_range: (() => {
            const fromDate = urlParams.get('date_from');
            const toDate = urlParams.get('date_to');
            return (fromDate && toDate) ? `${fromDate} - ${toDate}` : '';
        })()
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'desc');
    const [viewMode, setViewMode] = useState<'board' | 'list'>(urlParams.get('view') as 'board' | 'list' || 'board');
    const [showFilters, setShowFilters] = useState(false);
    const [convertState, setConvertState] = useState({ isOpen: false, proposalId: null as number | null });

    useFlashMessages();
    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Proposal', settingKey: 'GoogleDrive Proposal' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Proposal', settingKey: 'OneDrive Proposal' });
    const dropboxBtn = usePageButtons('dropboxBtn', { module: 'Proposal', settingKey: 'Dropbox Proposal' });
    const boxBtn = usePageButtons('boxBtn', { module: 'Proposal', settingKey: 'Box Proposal' });
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'sales-proposals.destroy',
        defaultMessage: 'Are you sure you want to delete this sales proposal?'
    });

    const getProposalStatusColor = (status: string) => {
        switch (status?.toLowerCase()) {
            case 'draft': return 'bg-gray-100 dark:bg-gray-900 text-gray-700 dark:text-gray-200';
            case 'sent': return 'bg-blue-100 dark:bg-blue-900 text-blue-700 dark:text-blue-200';
            case 'accepted': return 'bg-green-100 dark:bg-green-900 text-green-700 dark:text-green-200';
            case 'rejected': return 'bg-red-100 dark:bg-red-900 text-red-700 dark:text-red-200';
            case 'expired': return 'bg-orange-100 dark:bg-orange-900 text-orange-700 dark:text-orange-200';
            default: return 'bg-gray-100 dark:bg-gray-900 text-gray-700 dark:text-gray-200';
        }
    };

    const navigate = (params: Record<string, any>) => {
        router.get(route('sales-proposals.index'), params, {
            preserveState: false,
            replace: true
        });
    };

    const handleFilter = () => {
        const filterParams: Record<string, any> = { ...filters };

        if (filters.date_range) {
            const [fromDate, toDate] = filters.date_range.split(' - ');
            filterParams.date_from = fromDate;
            filterParams.date_to = toDate;
        }
        delete filterParams.date_range;

        navigate({ ...filterParams, per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        navigate({ ...filters, per_page: perPage, sort: field, direction, view: viewMode });
    };

    const clearFilters = () => {
        setFilters({ search: '', status: '', customer_id: '', date_range: '' });
        navigate({ per_page: perPage, view: viewMode });
    };

    const handleViewChange = (view: 'board' | 'list') => {
        setViewMode(view);
        if (view === 'board') {
            setFilters({ search: '', status: '', customer_id: '', date_range: '' });
            setShowFilters(false);
            navigate({});
        } else {
            navigate({ ...filters, per_page: perPage, view });
        }
    };

    const filterByStatus = (status: string) => {
        setFilters({ ...filters, status });
        setViewMode('list');
        navigate({ ...filters, status, per_page: perPage, view: 'list' });
    };

    const showAllProposals = () => {
        setFilters({ search: '', status: '', customer_id: '', date_range: '' });
        setViewMode('list');
        navigate({ per_page: perPage, view: 'list' });
    };

    const openConvertDialog = (proposalId: number) => {
        setConvertState({ isOpen: true, proposalId });
    };

    const closeConvertDialog = () => {
        setConvertState({ isOpen: false, proposalId: null });
    };

    const confirmConvert = () => {
        if (convertState.proposalId) {
            router.post(route('sales-proposals.convert-to-invoice', convertState.proposalId));
            closeConvertDialog();
        }
    };

    const canSeeActions = auth.user?.permissions?.some((p: string) => ['print-sales-proposals', 'sent-sales-proposals', 'accept-sales-proposals', 'reject-sales-proposals', 'view-sales-proposals', 'edit-sales-proposals', 'delete-sales-proposals', 'convert-sales-proposals'].includes(p));

    const renderActions = (item: SalesProposal) => (
        <TooltipProvider>
            {auth.user?.permissions?.includes('print-sales-proposals') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => window.open(route('sales-proposals.print', item.id) + '?download=pdf', '_blank')} className="h-8 w-8 p-0 text-orange-600 dark:text-orange-400 hover:text-orange-700 dark:hover:text-orange-300">
                            <Download className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Download PDF')}</p></TooltipContent>
                </Tooltip>
            )}

            {auth.user?.permissions?.includes('sent-sales-proposals') && item.status === 'draft' && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => router.post(route('sales-proposals.sent', item.id))} className="h-8 w-8 p-0 text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300">
                            <Send className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Send Proposal')}</p></TooltipContent>
                </Tooltip>
            )}

            {auth.user?.permissions?.includes('accept-sales-proposals') && item.status === 'sent' && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => router.post(route('sales-proposals.accept', item.id))} className="h-8 w-8 p-0 text-green-600 dark:text-green-400 hover:text-green-700 dark:hover:text-green-300">
                            <Check className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Accept Proposal')}</p></TooltipContent>
                </Tooltip>
            )}

            {auth.user?.permissions?.includes('reject-sales-proposals') && item.status === 'sent' && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => router.post(route('sales-proposals.reject', item.id))} className="h-8 w-8 p-0 text-red-600 dark:text-red-400 hover:text-red-700 dark:hover:text-red-300">
                            <X className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Reject Proposal')}</p></TooltipContent>
                </Tooltip>
            )}

            {item.converted_to_invoice ? (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => router.get(route('sales-invoices.show', item.invoice_id))} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300">
                            <Receipt className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('View Invoice')}</p></TooltipContent>
                </Tooltip>
            ) : (
                auth.user?.permissions?.includes('convert-sales-proposals') && item.status === 'accepted' && (
                    <Tooltip delayDuration={0}>
                        <TooltipTrigger asChild>
                            <Button variant="ghost" size="sm" onClick={() => openConvertDialog(item.id)} className="h-8 w-8 p-0 text-purple-600 dark:text-purple-400 hover:text-purple-700 dark:hover:text-purple-300">
                                <RefreshCw className="h-4 w-4" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent><p>{t('Convert to Invoice')}</p></TooltipContent>
                    </Tooltip>
                )
            )}

            {auth.user?.permissions?.includes('view-sales-proposals') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => router.get(route('sales-proposals.show', item.id))} className="h-8 w-8 p-0 text-green-600 dark:text-green-400 hover:text-green-700 dark:hover:text-green-300">
                            <Eye className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('View')}</p></TooltipContent>
                </Tooltip>
            )}

            {item.status === 'draft' && auth.user?.permissions?.includes('edit-sales-proposals') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => router.visit(route('sales-proposals.edit', item.id))} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300">
                            <EditIcon className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                </Tooltip>
            )}

            {item.status === 'draft' && auth.user?.permissions?.includes('delete-sales-proposals') && !item.converted_to_invoice && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(item.id)} className="h-8 w-8 p-0 text-destructive dark:text-red-400 hover:text-destructive dark:hover:text-red-300">
                            <Trash2 className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                </Tooltip>
            )}
        </TooltipProvider>
    );

    const tableColumns = [
        {
            key: 'proposal_number',
            header: t('Proposal Number'),
            sortable: true,
            render: (value: string, proposal: SalesProposal) =>
                auth.user?.permissions?.includes('view-sales-proposals') ? (
                    <span className="text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 cursor-pointer font-medium" onClick={() => router.get(route('sales-proposals.show', proposal.id))}>{value}</span>
                ) : (
                    <span className="font-medium text-gray-900 dark:text-gray-100">{value}</span>
                )
        },
        {
            key: 'customer.name',
            header: t('Customer'),
            sortable: true,
            render: (_: any, item: SalesProposal) => item.customer?.name || '-'
        },
        {
            key: 'proposal_date',
            header: t('Proposal Date'),
            sortable: true,
            render: (value: string) => formatDate(value)
        },
        {
            key: 'due_date',
            header: t('Due Date'),
            sortable: true,
            render: (value: string, proposal: SalesProposal) => {
                const isOverdue = proposal.display_status === 'overdue';
                return (
                    <div>
                        <span className={isOverdue ? 'text-red-600 dark:text-red-400 font-medium' : 'text-gray-900 dark:text-gray-100'}>
                            {formatDate(value)}
                        </span>
                        {isOverdue && (
                            <div className="text-xs text-red-600 dark:text-red-400 font-medium mt-1">
                                {t('Overdue')}
                            </div>
                        )}
                    </div>
                );
            }
        },
        {
            key: 'total_amount',
            header: t('Total Amount'),
            sortable: true,
            render: (value: number) => formatCurrency(value)
        },
        {
            key: 'status',
            header: t('Status'),
            sortable: true,
            render: (value: string) => (
                <span className={`px-2 py-1 rounded-full text-sm capitalize border ${getProposalStatusColor(value)} ${value?.toLowerCase() === 'draft' ? 'border-gray-200 dark:border-gray-600' : value?.toLowerCase() === 'sent' ? 'border-blue-200 dark:border-blue-700' : value?.toLowerCase() === 'accepted' ? 'border-green-200 dark:border-green-700' : value?.toLowerCase() === 'rejected' ? 'border-red-200 dark:border-red-700' : value?.toLowerCase() === 'expired' ? 'border-orange-200 dark:border-orange-700' : 'border-gray-200 dark:border-gray-600'}`}>
                    {value?.charAt(0).toUpperCase() + value?.slice(1)}
                </span>
            )
        },
        ...(canSeeActions ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, item: SalesProposal) => (
                <div className="flex gap-1">{renderActions(item)}</div>
            )
        }] : [])
    ];

    const statCards = [
        { key: '', label: t('Total Proposals'), value: stats?.total_count ?? 0, sub: formatCurrency(stats?.total_value ?? 0), icon: FileText, iconClass: 'text-primary bg-primary/10 dark:bg-primary/20' },
        { key: 'draft', label: t('Draft'), value: stats?.draft_count ?? 0, sub: formatCurrency(stats?.draft_value ?? 0), icon: FilePlus2, iconClass: 'text-gray-600 dark:text-gray-400 bg-gray-100 dark:bg-gray-800' },
        { key: 'sent', label: t('Sent'), value: stats?.sent_count ?? 0, sub: formatCurrency(stats?.sent_value ?? 0), icon: Send, iconClass: 'text-blue-600 dark:text-blue-400 bg-blue-100 dark:bg-blue-900/30' },
        { key: 'accepted', label: t('Accepted'), value: stats?.accepted_count ?? 0, sub: formatCurrency(stats?.accepted_value ?? 0), icon: CheckCircle2, iconClass: 'text-green-600 dark:text-green-400 bg-green-100 dark:bg-green-900/30' },
        { key: 'rejected', label: t('Rejected'), value: stats?.rejected_count ?? 0, sub: formatCurrency(stats?.rejected_value ?? 0), icon: XCircle, iconClass: 'text-red-600 dark:text-red-400 bg-red-100 dark:bg-red-900/30' },
        { key: 'expired', label: t('Overdue'), value: stats?.overdue_count ?? 0, sub: t('Past due date'), icon: AlertTriangle, iconClass: 'text-orange-600 dark:text-orange-400 bg-orange-100 dark:bg-orange-900/30' },
    ];

    const hasActiveFilters = !!(filters.search || filters.status || filters.customer_id || filters.date_range);

    return (
        <TooltipProvider>
            <AuthenticatedLayout
                breadcrumbs={[
                    {label: t('Sales Proposals')}
                ]}
                pageTitle={t('Manage Proposal')}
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
                        {auth.user?.permissions?.includes('create-sales-proposals') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => router.visit(route('sales-proposals.create'))} className="dark:bg-primary dark:hover:bg-primary/90">
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Create')}</p></TooltipContent>
                            </Tooltip>
                        )}
                    </div>
                }
        >
            <Head title="Sales Proposals" />

            <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6 gap-3 mb-4">
                {statCards.map((card) => {
                    const Icon = card.icon;
                    const isActive = card.key !== '' && filters.status === card.key;
                    return (
                        <button
                            key={card.label}
                            type="button"
                            onClick={() => card.key ? filterByStatus(card.key) : showAllProposals()}
                            className={cn(
                                'group text-left rounded-lg border bg-white dark:bg-gray-900 p-3 transition-shadow hover:shadow-md dark:border-gray-700',
                                isActive ? 'border-primary dark:border-primary ring-1 ring-primary' : 'border-gray-200 dark:border-gray-700'
                            )}
                        >
                            <div className="flex items-center justify-between">
                                <span className={cn(
                                    'relative h-8 w-8 rounded-md flex items-center justify-center transition-transform duration-200 group-hover:scale-110',
                                    card.iconClass
                                )}>
                                    {card.key === 'expired' && card.value > 0 && (
                                        <span className="absolute inset-0 rounded-md bg-orange-400/40 animate-ping" />
                                    )}
                                    <Icon className={cn('h-4 w-4 relative', card.key === 'expired' && card.value > 0 && 'animate-pulse')} />
                                </span>
                                <span className="text-xl font-bold text-gray-900 dark:text-white">{card.value}</span>
                            </div>
                            <p className="text-xs font-medium text-gray-600 dark:text-gray-300 mt-2">{card.label}</p>
                            <p className="text-xs text-gray-400 dark:text-gray-500 truncate">{card.sub}</p>
                        </button>
                    );
                })}
            </div>

            <Card className="border-gray-200 dark:border-gray-700 dark:bg-gray-900 shadow-sm">
                <CardContent className="p-6 border-b bg-gray-50/50 dark:bg-gray-800/50">
                    <div className="flex items-center justify-between gap-4">
                        <div className="flex-1 max-w-md dark:text-gray-300">
                            <SearchInput
                                value={filters.search}
                                onChange={(value) => setFilters({...filters, search: value})}
                                onSearch={handleFilter}
                                placeholder={t('Search proposals...')}
                            />
                        </div>
                        <div className="flex items-center gap-3">
                            <div className="flex flex-row items-center border border-gray-200 dark:border-gray-700 rounded-md">
                                <Button
                                    variant={viewMode === 'board' ? 'default' : 'ghost'}
                                    size="sm"
                                    onClick={() => handleViewChange('board')}
                                    className="rounded-r-none dark:hover:bg-gray-800"
                                >
                                    <Columns3 className="h-4 w-4" />
                                </Button>
                                <Button
                                    variant={viewMode === 'list' ? 'default' : 'ghost'}
                                    size="sm"
                                    onClick={() => handleViewChange('list')}
                                    className="rounded-l-none dark:hover:bg-gray-800"
                                >
                                    <List className="h-4 w-4" />
                                </Button>
                            </div>
                            {viewMode === 'list' && (
                                <>
                                    <PerPageSelector
                                        routeName="sales-proposals.index"
                                        filters={{...filters, view: viewMode}}
                                    />
                                    <div className="relative">
                                        <FilterButton
                                            showFilters={showFilters}
                                            onToggle={() => setShowFilters(!showFilters)}
                                        />
                                        {(() => {
                                            const activeFilters = [filters.customer_id, filters.date_range, filters.status].filter(Boolean).length;
                                            return activeFilters > 0 ? (
                                                <span className="absolute -top-2 -right-2 bg-primary text-white text-xs rounded-full h-5 w-5 flex items-center justify-center">
                                                    {activeFilters}
                                                </span>
                                            ) : null;
                                        })()}
                                    </div>
                                </>
                            )}
                        </div>
                    </div>
                </CardContent>

                {viewMode === 'list' && showFilters && (
                    <CardContent className="p-6 bg-blue-50/30 dark:bg-blue-900/20 border-b dark:border-gray-700">
                        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Customer')}</label>
                                <Select value={filters.customer_id} onValueChange={(value) => setFilters({...filters, customer_id: value})}>
                                    <SelectTrigger className="dark:bg-gray-800 dark:border-gray-700 dark:text-gray-200">
                                        <SelectValue placeholder={t('All Customers')} />
                                    </SelectTrigger>
                                    <SelectContent className="dark:bg-gray-800 dark:border-gray-700">
                                        {customers?.map((customer) => (
                                            <SelectItem key={customer.id} value={customer.id.toString()} className="dark:text-gray-200 dark:hover:bg-gray-700">
                                                {customer.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Date Range')}</label>
                                <DateRangePicker
                                    value={filters.date_range}
                                    onChange={(value) => setFilters({...filters, date_range: value})}
                                    placeholder={t('Select date range')}
                                />
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Status')}</label>
                                <Select value={filters.status} onValueChange={(value) => setFilters({...filters, status: value})}>
                                    <SelectTrigger className="dark:bg-gray-800 dark:border-gray-700 dark:text-gray-200">
                                        <SelectValue placeholder={t('All Status')} />
                                    </SelectTrigger>
                                    <SelectContent className="dark:bg-gray-800 dark:border-gray-700">
                                        <SelectItem value="draft" className="dark:text-gray-200 dark:hover:bg-gray-700">{t('Draft')}</SelectItem>
                                        <SelectItem value="sent" className="dark:text-gray-200 dark:hover:bg-gray-700">{t('Sent')}</SelectItem>
                                        <SelectItem value="accepted" className="dark:text-gray-200 dark:hover:bg-gray-700">{t('Accepted')}</SelectItem>
                                        <SelectItem value="rejected" className="dark:text-gray-200 dark:hover:bg-gray-700">{t('Rejected')}</SelectItem>
                                        <SelectItem value="expired" className="dark:text-gray-200 dark:hover:bg-gray-700">{t('Expired')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="flex items-end gap-2">
                                <Button onClick={handleFilter} size="sm" className="dark:bg-primary dark:hover:bg-primary/90">{t('Apply')}</Button>
                                <Button variant="outline" onClick={clearFilters} size="sm" className="dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">{t('Clear')}</Button>
                            </div>
                        </div>
                    </CardContent>
                )}

                <CardContent className="p-0">
                    {viewMode === 'list' ? (
                        <div className="overflow-x-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-700 dark:scrollbar-track-gray-800 max-h-[70vh] rounded-none w-full">
                            <div className="min-w-full">
                                <DataTable
                                    data={proposals?.data || []}
                                    columns={tableColumns}
                                    onSort={handleSort}
                                    sortKey={sortField}
                                    sortDirection={sortDirection as 'asc' | 'desc'}
                                    className="rounded-none dark:bg-gray-900"
                                    emptyState={
                                        <NoRecordsFound
                                            icon={FileText}
                                            title="No sales proposals found"
                                            description="Get started by creating your first sales proposal."
                                            hasFilters={hasActiveFilters}
                                            onClearFilters={clearFilters}
                                            createPermission="create-sales-proposals"
                                            onCreateClick={() => router.visit(route('sales-proposals.create'))}
                                            createButtonText="Create Sales Proposal"
                                            className="h-auto"
                                        />
                                    }
                                />
                            </div>
                        </div>
                    ) : (
                        <div className="p-4">
                            {(stats?.total_count ?? 0) > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-4">
                                    {STATUS_COLUMNS.map((column) => {
                                        const items = boardData?.[column.key] || [];
                                        const statKey = column.key === 'accepted' ? 'accepted_active_count' : `${column.key}_count`;
                                        const totalForColumn = (stats as any)?.[statKey] ?? items.length;
                                        const hasMore = totalForColumn > items.length;
                                        return (
                                            <div key={column.key} className="bg-gray-50/60 dark:bg-gray-800/40 border border-gray-200 dark:border-gray-700 rounded-lg">
                                                <div className="flex items-center justify-between px-3 py-2.5 border-b border-gray-200 dark:border-gray-700">
                                                    <div className="flex items-center gap-2">
                                                        <span className={cn('h-2 w-2 rounded-full', column.dot)} />
                                                        <h3 className="text-sm font-semibold text-gray-800 dark:text-gray-200">{t(column.label)}</h3>
                                                                        <span className={cn('text-xs px-1.5 py-0.5 rounded-full font-medium border', column.chip, column.key === 'draft' ? 'border-gray-200 dark:border-gray-600' : column.key === 'sent' ? 'border-blue-200 dark:border-blue-700' : column.key === 'accepted' ? 'border-green-200 dark:border-green-700' : 'border-red-200 dark:border-red-700')}>
                                                            {totalForColumn}
                                                        </span>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        onClick={() => filterByStatus(column.key)}
                                                        className="text-xs text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 font-medium transition-colors"
                                                    >
                                                        {t('View all')}
                                                    </button>
                                                </div>
                                                {hasMore && (
                                                    <p className="text-xs text-gray-400 dark:text-gray-500 px-3 pt-2">
                                                        {t('Showing latest')} {items.length} {t('of')} {totalForColumn}
                                                    </p>
                                                )}
                                                <div className="space-y-2 p-2 min-h-[100px] max-h-[calc(100vh-380px)] overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-700 dark:scrollbar-track-gray-800">
                                                    {items.map((proposal) => {
                                                        const initial = (proposal.customer?.name || '?').charAt(0).toUpperCase();
                                                        return (
                                                            <Card key={proposal.id} className="border border-gray-200 dark:border-gray-700 rounded-lg bg-white dark:bg-gray-800 hover:shadow-md hover:border-gray-300 dark:hover:border-gray-600 transition-all">
                                                                <div className="p-3">
                                                                    <div className="flex items-start justify-between gap-2">
                                                                        {auth.user?.permissions?.includes('view-sales-proposals') ? (
                                                                            <h4 className="font-semibold text-sm text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 cursor-pointer truncate transition-colors" onClick={() => router.get(route('sales-proposals.show', proposal.id))}>
                                                                                {proposal.proposal_number}
                                                                            </h4>
                                                                        ) : (
                                                                            <h4 className="font-semibold text-sm text-gray-900 dark:text-gray-100 truncate">{proposal.proposal_number}</h4>
                                                                        )}
                                                                        <span className="text-sm font-bold text-gray-900 dark:text-gray-100 shrink-0">{formatCurrency(proposal.total_amount)}</span>
                                                                    </div>

                                                                    <div className="flex items-center gap-1.5 mt-2.5">
                                                                        <Avatar className="h-5 w-5 shrink-0">
                                                                            {proposal.customer?.avatar && (
                                                                                <AvatarImage src={getImagePath(proposal.customer.avatar)} alt={proposal.customer.name} />
                                                                            )}
                                                                            <AvatarFallback className="bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 text-[10px] font-semibold">
                                                                                {initial}
                                                                            </AvatarFallback>
                                                                        </Avatar>
                                                                        <span className="text-xs text-gray-600 dark:text-gray-400 truncate" title={proposal.customer?.email || ''}>{proposal.customer?.name || '-'}</span>
                                                                    </div>

                                                                    <div className="flex items-center gap-3 flex-wrap mt-2 text-[11px] text-gray-500 dark:text-gray-400">
                                                                        <span className="flex items-center gap-1">
                                                                            <CalendarDays className="h-3 w-3" /> {formatDate(proposal.proposal_date)}
                                                                        </span>
                                                                        {!!proposal.items?.length && (
                                                                            <span className="flex items-center gap-1">
                                                                                <Package className="h-3 w-3" /> {proposal.items.length} {proposal.items.length === 1 ? t('item') : t('items')}
                                                                            </span>
                                                                        )}
                                                                        {proposal.payment_terms && (
                                                                            <span className="flex items-center gap-1 truncate">
                                                                                <CreditCard className="h-3 w-3" /> {proposal.payment_terms}
                                                                            </span>
                                                                        )}
                                                                    </div>

                                                                    <div className="flex items-center justify-between mt-2">
                                                                        <span className="text-xs text-gray-400 dark:text-gray-500">{t('Due')} {formatDate(proposal.due_date)}</span>
                                                                        <div className="flex items-center gap-1">
                                                                            {proposal.display_status === 'overdue' && (
                                                                                <span className="flex items-center gap-1 text-[10px] font-medium text-red-600 dark:text-red-400">
                                                                                    <AlertTriangle className="h-3 w-3" /> {t('Overdue')}
                                                                                </span>
                                                                            )}
                                                                            {proposal.converted_to_invoice && (
                                                                                <span className="text-[10px] px-1.5 py-0.5 rounded-full bg-purple-100 dark:bg-purple-900 text-purple-700 dark:text-purple-200 font-medium border border-purple-200 dark:border-purple-700">
                                                                                    {t('Invoiced')}
                                                                                </span>
                                                                            )}
                                                                        </div>
                                                                    </div>

                                                                    {proposal.status === 'draft' && (() => {
                                                                        const daysSinceCreated = differenceInDays(new Date(), new Date(proposal.created_at));
                                                                        if (daysSinceCreated < 3) return null;
                                                                        return (
                                                                            <div className="flex items-center justify-between gap-2 mt-2.5 px-2 py-1.5 rounded-md bg-amber-50 dark:bg-amber-900/30 border border-amber-200 dark:border-amber-700">
                                                                                <span className="flex items-center gap-1 text-[11px] text-amber-700 dark:text-amber-300">
                                                                                    <Lightbulb className="h-3 w-3 shrink-0" />
                                                                                    {t('Drafted')} {daysSinceCreated}{t('d ago')} — {t('send it?')}
                                                                                </span>
                                                                                {auth.user?.permissions?.includes('sent-sales-proposals') && (
                                                                                    <button
                                                                                        type="button"
                                                                                        onClick={() => router.post(route('sales-proposals.sent', proposal.id))}
                                                                                        className="text-[11px] font-semibold text-amber-700 dark:text-amber-300 hover:text-amber-900 dark:hover:text-amber-200 underline shrink-0 transition-colors"
                                                                                    >
                                                                                        {t('Send now')}
                                                                                    </button>
                                                                                )}
                                                                            </div>
                                                                        );
                                                                    })()}

                                                                    {proposal.status === 'accepted' && !proposal.converted_to_invoice && (() => {
                                                                        const daysSinceAccepted = differenceInDays(new Date(), new Date(proposal.updated_at));
                                                                        if (daysSinceAccepted < 2) return null;
                                                                        return (
                                                                            <div className="flex items-center justify-between gap-2 mt-2.5 px-2 py-1.5 rounded-md bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-700">
                                                                                <span className="flex items-center gap-1 text-[11px] text-green-700 dark:text-green-300">
                                                                                    <Clock className="h-3 w-3 shrink-0" />
                                                                                    {t('Accepted')} {daysSinceAccepted}{t('d ago')} — {t('convert to invoice?')}
                                                                                </span>
                                                                                {auth.user?.permissions?.includes('convert-sales-proposals') && (
                                                                                    <button
                                                                                        type="button"
                                                                                        onClick={() => openConvertDialog(proposal.id)}
                                                                                        className="text-[11px] font-semibold text-green-700 dark:text-green-300 hover:text-green-900 dark:hover:text-green-200 underline shrink-0 transition-colors"
                                                                                    >
                                                                                        {t('Convert now')}
                                                                                    </button>
                                                                                )}
                                                                            </div>
                                                                        );
                                                                    })()}

                                                                    {canSeeActions && (
                                                                        <div className="flex items-center justify-end gap-0.5 mt-2.5 pt-2.5 border-t border-gray-100 dark:border-gray-700">
                                                                            {renderActions(proposal)}
                                                                        </div>
                                                                    )}
                                                                </div>
                                                            </Card>
                                                        );
                                                    })}

                                                    {items.length === 0 && (
                                                        <div className="text-center py-8 text-gray-400 dark:text-gray-500 border border-dashed dark:border-gray-700 rounded-lg">
                                                            <p className="text-xs">{t('No proposals')}</p>
                                                        </div>
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            ) : (
                                <NoRecordsFound
                                    icon={FileText}
                                    title="No sales proposals found"
                                    description="Get started by creating your first sales proposal."
                                    hasFilters={hasActiveFilters}
                                    onClearFilters={clearFilters}
                                    createPermission="create-sales-proposals"
                                    onCreateClick={() => router.visit(route('sales-proposals.create'))}
                                    createButtonText="Create Sales Proposal"
                                />
                            )}
                        </div>
                    )}
                </CardContent>

                {viewMode === 'list' && (
                    <CardContent className="px-4 py-2 border-t bg-gray-50/30 dark:bg-gray-800/30 dark:border-gray-700">
                        <Pagination
                            data={{...proposals, ...proposals.meta}}
                            routeName="sales-proposals.index"
                            filters={{...filters, per_page: perPage, view: viewMode}}
                        />
                    </CardContent>
                )}
            </Card>

                <ConfirmationDialog
                    open={deleteState.isOpen}
                    onOpenChange={closeDeleteDialog}
                    title={t('Delete Proposal')}
                    message={deleteState.message}
                    confirmText={t('Delete')}
                    onConfirm={confirmDelete}
                    variant="destructive"
                />

                <ConfirmationDialog
                    open={convertState.isOpen}
                    onOpenChange={closeConvertDialog}
                    title={t('Convert to Invoice')}
                    message={t('Are you sure you want to convert this proposal to an invoice?')}
                    confirmText={t('Convert')}
                    onConfirm={confirmConvert}
                />

            </AuthenticatedLayout>
        </TooltipProvider>
    );
}
