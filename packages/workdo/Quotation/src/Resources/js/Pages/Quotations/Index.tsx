import { useState, useMemo } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { differenceInDays } from 'date-fns';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { usePageButtons } from '@/hooks/usePageButtons';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { PerPageSelector } from '@/components/ui/per-page-selector';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { Avatar, AvatarImage, AvatarFallback } from "@/components/ui/avatar";
import { DataTable } from "@/components/ui/data-table";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import {
    Plus, Edit as EditIcon, Trash2, Eye, Receipt, Download, Send, Check, X, RefreshCw, Copy, PlusCircle,
    Columns3, List, FilePlus2, CheckCircle2, XCircle, AlertTriangle, Package, CreditCard, CalendarDays, Lightbulb, Clock
} from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { formatCurrency, formatDate, getImagePath } from '@/utils/helpers';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import NoRecordsFound from '@/components/no-records-found';
import { cn } from '@/lib/utils';
import { Quotation, QuotationFilters } from './types';

interface QuotationStats {
    total_count: number;
    total_value: number;
    overdue_count: number;
    draft_count: number;
    draft_value: number;
    sent_count: number;
    sent_value: number;
    accepted_count: number;
    accepted_value: number;
    rejected_count: number;
    rejected_value: number;
}

interface QuotationIndexProps {
    quotations: {
        data: Quotation[];
        links: any[];
        meta?: any;
        [key: string]: any;
    };
    customers: Array<{ id: number; name: string; email: string }>;
    auth: { user: { permissions: string[] } };
    stats: QuotationStats;
    boardData: Record<string, Quotation[]> | null;
    [key: string]: any;
}

const STATUS_COLUMNS = [
    { key: 'draft', label: 'Draft', chip: 'bg-gray-100 dark:bg-gray-900 text-gray-700 dark:text-gray-200', dot: 'bg-gray-400 dark:bg-gray-500' },
    { key: 'sent', label: 'Sent', chip: 'bg-blue-100 dark:bg-blue-900 text-blue-700 dark:text-blue-200', dot: 'bg-blue-400 dark:bg-blue-500' },
    { key: 'accepted', label: 'Accepted', chip: 'bg-green-100 dark:bg-green-900 text-green-700 dark:text-green-200', dot: 'bg-green-400 dark:bg-green-500' },
    { key: 'rejected', label: 'Rejected', chip: 'bg-red-100 dark:bg-red-900 text-red-700 dark:text-red-200', dot: 'bg-red-400 dark:bg-red-500' },
] as const;

export default function Index() {
    const { t } = useTranslation();
    const { quotations, customers, auth, stats, boardData } = usePage<QuotationIndexProps>().props;
    const urlParams = useMemo(() => new URLSearchParams(window.location.search), []);

    const [filters, setFilters] = useState<QuotationFilters>({
        search: urlParams.get('search') || '',
        customer_id: urlParams.get('customer_id') || '',
        status: urlParams.get('status') || '',
        date_range: urlParams.get('date_range') || ''
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'desc');
    const [viewMode, setViewMode] = useState<'board' | 'list'>(urlParams.get('view') as 'board' | 'list' || 'board');
    const [showFilters, setShowFilters] = useState(false);
    const [convertState, setConvertState] = useState<{ isOpen: boolean; quotationId: number | null }>({ isOpen: false, quotationId: null });
    const [duplicateState, setDuplicateState] = useState<{ isOpen: boolean; quotationId: number | null }>({ isOpen: false, quotationId: null });

    useFlashMessages();

    // Signature buttons
    const SignatureButtons = ({ quotation }: { quotation: Quotation }) => {
        const signatureButtons = usePageButtons('signatureBtn', { invoice: quotation });

        return (
            <>
                {signatureButtons.map((button) => (
                    <div key={button.id}>{button.component}</div>
                ))}
            </>
        );
    };

    const pageButtons = usePageButtons('quotationBtn', 'Quotation data');
    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Quotation', settingKey: 'GoogleDrive Quotation' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Quotation', settingKey: 'OneDrive Quotation' });
    const dropboxBtn = usePageButtons('dropboxBtn', { module: 'Quotation', settingKey: 'Dropbox Quotation' });
    const boxBtn = usePageButtons('boxBtn', { module: 'Quotation', settingKey: 'Box Quotation' });

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'quotations.destroy',
        defaultMessage: t('Are you sure you want to delete this quotation?')
    });

    const getQuotationStatusColor = (status: string) => {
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
        router.get(route('quotations.index'), params, {
            preserveState: false,
            replace: true
        });
    };

    const handleFilter = () => {
        navigate({ ...filters, per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        navigate({ ...filters, per_page: perPage, sort: field, direction, view: viewMode });
    };

    const clearFilters = () => {
        setFilters({ search: '', customer_id: '', status: '', date_range: '' });
        navigate({ per_page: perPage, view: viewMode });
    };

    const handleViewChange = (view: 'board' | 'list') => {
        setViewMode(view);
        if (view === 'board') {
            setFilters({ search: '', customer_id: '', status: '', date_range: '' });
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

    const showAllQuotations = () => {
        setFilters({ search: '', status: '', customer_id: '', date_range: '' });
        setViewMode('list');
        navigate({ per_page: perPage, view: 'list' });
    };

    const openDuplicateDialog = (quotationId: number) => {
        setDuplicateState({ isOpen: true, quotationId });
    };

    const closeDuplicateDialog = () => {
        setDuplicateState({ isOpen: false, quotationId: null });
    };

    const confirmDuplicate = () => {
        if (duplicateState.quotationId) {
            router.post(route('quotations.duplicate', duplicateState.quotationId));
        }
        closeDuplicateDialog();
    };

    const openConvertDialog = (quotationId: number) => {
        setConvertState({ isOpen: true, quotationId });
    };

    const closeConvertDialog = () => {
        setConvertState({ isOpen: false, quotationId: null });
    };

    const confirmConvert = () => {
        if (convertState.quotationId) {
            router.post(route('quotations.convert-to-invoice', convertState.quotationId));
        }
        closeConvertDialog();
    };

    const canSeeActions = auth.user?.permissions?.some((p: string) => [
        'print-quotations',
        'sent-quotations',
        'approve-quotations',
        'reject-quotations',
        'view-quotations',
        'edit-quotations',
        'delete-quotations',
        'convert-to-invoice-quotations',
        'duplicate-quotations',
        'create-quotations-revision'
    ].includes(p));

    const renderActions = (item: Quotation) => (
        <TooltipProvider>
            <SignatureButtons quotation={item} />
            {auth.user?.permissions?.includes('print-quotations') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => {
                                const isRTL = typeof document !== 'undefined' && (document.documentElement.dir === 'rtl' || document.body.classList.contains('rtl'));
                                window.open(route('quotations.print', item.id) + '?download=pdf' + (isRTL ? '&direction=rtl' : ''), '_blank');
                            }}
                            className="h-8 w-8 p-0 text-orange-600 dark:text-orange-400 hover:text-orange-700 dark:hover:text-orange-300"
                        >
                            <Download className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Download PDF')}</p></TooltipContent>
                </Tooltip>
            )}

            {auth.user?.permissions?.includes('sent-quotations') && item.status === 'draft' && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => router.post(route('quotations.sent', item.id))}
                            className="h-8 w-8 p-0 text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300"
                        >
                            <Send className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Sent Quotation')}</p></TooltipContent>
                </Tooltip>
            )}

            {auth.user?.permissions?.includes('approve-quotations') && item.status === 'sent' && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => router.post(route('quotations.approve', item.id))}
                            className="h-8 w-8 p-0 text-green-600 dark:text-green-400 hover:text-green-700 dark:hover:text-green-300"
                        >
                            <Check className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Approve')}</p></TooltipContent>
                </Tooltip>
            )}

            {auth.user?.permissions?.includes('reject-quotations') && item.status === 'sent' && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => router.post(route('quotations.reject', item.id))}
                            className="h-8 w-8 p-0 text-red-600 dark:text-red-400 hover:text-red-700 dark:hover:text-red-300"
                        >
                            <X className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Reject')}</p></TooltipContent>
                </Tooltip>
            )}

            {item.converted_to_invoice ? (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => router.get(route('sales-invoices.show', item.invoice_id))}
                            className="h-8 w-8 p-0 text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300"
                        >
                            <Receipt className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('View Sales Invoice')}</p></TooltipContent>
                </Tooltip>
            ) : (
                auth.user?.permissions?.includes('convert-to-invoice-quotations') && item.status === 'accepted' && (
                    <Tooltip delayDuration={0}>
                        <TooltipTrigger asChild>
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => openConvertDialog(item.id)}
                                className="h-8 w-8 p-0 text-purple-600 dark:text-purple-400 hover:text-purple-700 dark:hover:text-purple-300"
                            >
                                <RefreshCw className="h-4 w-4" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent><p>{t('Convert to Invoice')}</p></TooltipContent>
                    </Tooltip>
                )
            )}

            {auth.user?.permissions?.includes('duplicate-quotations') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => openDuplicateDialog(item.id)}
                            className="h-8 w-8 p-0 text-gray-600 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300"
                        >
                            <Copy className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Duplicate')}</p></TooltipContent>
                </Tooltip>
            )}

            {item.status !== 'draft' && auth.user?.permissions?.includes('create-quotations-revision') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => router.post(route('quotations.create-revision', item.id))}
                            className="h-8 w-8 p-0 text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300"
                        >
                            <PlusCircle className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Create Version')}</p></TooltipContent>
                </Tooltip>
            )}

            {auth.user?.permissions?.includes('view-quotations') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => router.get(route('quotations.show', item.id))}
                            className="h-8 w-8 p-0 text-green-600 dark:text-green-400 hover:text-green-700 dark:hover:text-green-300"
                        >
                            <Eye className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('View')}</p></TooltipContent>
                </Tooltip>
            )}

            {item.status === 'draft' && auth.user?.permissions?.includes('edit-quotations') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => router.visit(route('quotations.edit', item.id))}
                            className="h-8 w-8 p-0 text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300"
                        >
                            <EditIcon className="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                </Tooltip>
            )}

            {item.status === 'draft' && auth.user?.permissions?.includes('delete-quotations') && !item.converted_to_invoice && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => openDeleteDialog(item.id)}
                            className="h-8 w-8 p-0 text-destructive dark:text-red-400 hover:text-destructive dark:hover:text-red-300"
                        >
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
            key: 'quotation_number',
            header: t('Quotation Number'),
            sortable: true,
            render: (value: string, quotation: Quotation) =>
                auth.user?.permissions?.includes('view-quotations') ? (
                    <div className="flex items-center gap-1.5">
                        <span className="text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300 cursor-pointer font-medium" onClick={() => router.get(route('quotations.show', quotation.id))}>{value}</span>
                        {quotation.revision_number > 1 && (
                            <span className="text-xs bg-gray-100 dark:bg-gray-800 text-gray-800 dark:text-gray-200 px-2 py-0.5 rounded-full font-medium">
                                v{quotation.revision_number}
                            </span>
                        )}
                    </div>
                ) : (
                    <div className="flex items-center gap-1.5">
                        <span className="font-medium text-gray-900 dark:text-white">{value}</span>
                        {quotation.revision_number > 1 && (
                            <span className="text-xs bg-gray-100 dark:bg-gray-800 text-gray-800 dark:text-gray-200 px-2 py-0.5 rounded-full font-medium">
                                v{quotation.revision_number}
                            </span>
                        )}
                    </div>
                )
        },
        {
            key: 'customer.name',
            header: t('Customer'),
            sortable: true,
            render: (_: any, item: Quotation) => item.customer?.name || '-'
        },
        {
            key: 'quotation_date',
            header: t('Quotation Date'),
            sortable: true,
            render: (value: string) => formatDate(value)
        },
        {
            key: 'due_date',
            header: t('Due Date'),
            sortable: true,
            render: (value: string, quotation: Quotation) => {
                const isOverdue = quotation.display_status === 'expired' || (new Date(value) < new Date() && quotation.status !== 'accepted' && quotation.status !== 'rejected');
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
                <span className={`px-2 py-1 rounded-full text-sm capitalize border ${getQuotationStatusColor(value)} ${value?.toLowerCase() === 'draft' ? 'border-gray-200 dark:border-gray-600' : value?.toLowerCase() === 'sent' ? 'border-blue-200 dark:border-blue-700' : value?.toLowerCase() === 'accepted' ? 'border-green-200 dark:border-green-700' : value?.toLowerCase() === 'rejected' ? 'border-red-200 dark:border-red-700' : value?.toLowerCase() === 'expired' ? 'border-orange-200 dark:border-orange-700' : 'border-gray-200 dark:border-gray-600'}`}>
                    {value?.charAt(0).toUpperCase() + value?.slice(1)}
                </span>
            )
        },
        ...(canSeeActions ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, item: Quotation) => (
                <div className="flex gap-1">{renderActions(item)}</div>
            )
        }] : [])
    ];

    const statCards = [
        { key: '', label: t('Total Quotations'), value: stats?.total_count ?? 0, sub: formatCurrency(stats?.total_value ?? 0), icon: Receipt, iconClass: 'text-primary bg-primary/10 dark:bg-primary/20' },
        { key: 'draft', label: t('Draft'), value: stats?.draft_count ?? 0, sub: formatCurrency(stats?.draft_value ?? 0), icon: FilePlus2, iconClass: 'text-gray-600 dark:text-gray-200 bg-gray-100 dark:bg-gray-800' },
        { key: 'sent', label: t('Sent'), value: stats?.sent_count ?? 0, sub: formatCurrency(stats?.sent_value ?? 0), icon: Send, iconClass: 'text-blue-600 dark:text-blue-400 bg-blue-100 dark:bg-blue-900/40' },
        { key: 'accepted', label: t('Accepted'), value: stats?.accepted_count ?? 0, sub: formatCurrency(stats?.accepted_value ?? 0), icon: CheckCircle2, iconClass: 'text-green-600 dark:text-green-400 bg-green-100 dark:bg-green-900/40' },
        { key: 'rejected', label: t('Rejected'), value: stats?.rejected_count ?? 0, sub: formatCurrency(stats?.rejected_value ?? 0), icon: XCircle, iconClass: 'text-red-600 dark:text-red-400 bg-red-100 dark:bg-red-900/40' },
        { key: 'expired', label: t('Overdue'), value: stats?.overdue_count ?? 0, sub: t('Past due date'), icon: AlertTriangle, iconClass: 'text-orange-600 dark:text-orange-400 bg-orange-100 dark:bg-orange-900/40' },
    ];

    const hasActiveFilters = !!(filters.search || filters.status || filters.customer_id || filters.date_range);

    return (
        <TooltipProvider>
            <AuthenticatedLayout
                breadcrumbs={[
                    { label: t('Quotations') }
                ]}
                pageTitle={t('Manage Quotations')}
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
                        {auth.user?.permissions?.includes('create-quotations') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => router.visit(route('quotations.create'))} className="dark:bg-primary dark:hover:bg-primary/90">
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Create')}</p></TooltipContent>
                            </Tooltip>
                        )}
                        {pageButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                    </div>
                }
            >
                <Head title={t('Quotations')} />

                <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-3 2xl:grid-cols-6 gap-3 mb-4">
                    {statCards.map((card) => {
                        const Icon = card.icon;
                        const isActive = card.key === '' ? !filters.status : filters.status === card.key;
                        return (
                            <button
                                key={card.label}
                                type="button"
                                onClick={() => {
                                    if (card.key === '' || filters.status === card.key) {
                                        showAllQuotations();
                                    } else {
                                        filterByStatus(card.key);
                                    }
                                }}
                                className={cn(
                                    'group text-start rounded-lg border p-3 transition-all duration-200 cursor-pointer',
                                    isActive
                                        ? 'border-primary dark:border-primary ring-1 ring-primary bg-primary/5 dark:bg-primary/10 shadow-sm'
                                        : 'border-gray-200 dark:border-gray-800 bg-white dark:bg-black hover:border-gray-300 dark:hover:border-gray-700 hover:bg-gray-50/80 dark:hover:bg-gray-900/60 hover:shadow-md'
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
                                <p className="text-xs font-semibold text-gray-700 dark:text-gray-200 mt-2">{card.label}</p>
                                <p className="text-xs text-gray-500 dark:text-gray-300 font-medium truncate">{card.sub}</p>
                            </button>
                        );
                    })}
                </div>

                <Card className="border-gray-200 dark:border-gray-800 dark:bg-black shadow-sm">
                    <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-black dark:border-gray-800">
                        <div className="flex flex-col gap-3 sm:gap-4">
                            <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                                <div className="flex-1 min-w-0">
                                    <SearchInput
                                        value={filters.search || ''}
                                        onChange={(value) => setFilters({ ...filters, search: value })}
                                        onSearch={handleFilter}
                                        placeholder={t('Search by quotation number...')}
                                        className="w-full"
                                    />
                                </div>
                                <div className="flex items-center gap-2 flex-shrink-0">
                                    <div className="inline-flex items-center border border-input rounded-md bg-background">
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <Button
                                                    variant={viewMode === 'board' ? 'default' : 'ghost'}
                                                    size="sm"
                                                    onClick={() => handleViewChange('board')}
                                                    className={cn(
                                                        'ltr:rounded-r-none rtl:rounded-l-none ltr:border-r rtl:border-l border-input',
                                                        viewMode === 'board' ? 'hover:bg-primary/90' : 'hover:bg-gray-100 dark:hover:bg-gray-800'
                                                    )}
                                                >
                                                    <Columns3 className="h-4 w-4" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent><p>{t('Board View')}</p></TooltipContent>
                                        </Tooltip>
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <Button
                                                    variant={viewMode === 'list' ? 'default' : 'ghost'}
                                                    size="sm"
                                                    onClick={() => handleViewChange('list')}
                                                    className={cn(
                                                        'ltr:rounded-l-none rtl:rounded-r-none',
                                                        viewMode === 'list' ? 'hover:bg-primary/90' : 'hover:bg-gray-100 dark:hover:bg-gray-800'
                                                    )}
                                                >
                                                    <List className="h-4 w-4" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent><p>{t('List View')}</p></TooltipContent>
                                        </Tooltip>
                                    </div>
                                    {viewMode === 'list' && (
                                        <>
                                            <PerPageSelector
                                                routeName="quotations.index"
                                                filters={{ ...filters, view: viewMode }}
                                                className="w-28 sm:w-32"
                                            />
                                            <div className="relative">
                                                <FilterButton
                                                    showFilters={showFilters}
                                                    onToggle={() => setShowFilters(!showFilters)}
                                                />
                                                {(() => {
                                                    const activeFilters = [filters.customer_id, filters.status, filters.date_range].filter(Boolean).length;
                                                    return activeFilters > 0 ? (
                                                        <span className="absolute -top-2 -right-2 rtl:-right-auto rtl:-left-2 bg-primary text-primary-foreground text-xs rounded-full h-5 w-5 flex items-center justify-center font-medium">
                                                            {activeFilters}
                                                        </span>
                                                    ) : null;
                                                })()}
                                            </div>
                                        </>
                                    )}
                                </div>
                            </div>
                        </div>
                    </CardContent>

                    {viewMode === 'list' && showFilters && (
                        <CardContent className="p-3 sm:p-4 lg:p-6 bg-blue-50/30 dark:bg-gray-900/50 border-b dark:border-gray-800">
                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Customer')}</label>
                                    <Select value={filters.customer_id} onValueChange={(value) => setFilters({ ...filters, customer_id: value })}>
                                        <SelectTrigger className="dark:bg-gray-900 dark:border-gray-800 dark:text-gray-200">
                                            <SelectValue placeholder={t('All Customers')} />
                                        </SelectTrigger>
                                        <SelectContent className="dark:bg-gray-900 dark:border-gray-800">
                                            {customers?.map((customer) => (
                                                <SelectItem key={customer.id} value={customer.id.toString()} className="dark:text-gray-200 dark:hover:bg-gray-800">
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
                                        onChange={(value) => setFilters({ ...filters, date_range: value })}
                                        placeholder={t('Select date range')}
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Status')}</label>
                                    <Select value={filters.status} onValueChange={(value) => setFilters({ ...filters, status: value })}>
                                        <SelectTrigger className="dark:bg-gray-900 dark:border-gray-800 dark:text-gray-200">
                                            <SelectValue placeholder={t('All Status')} />
                                        </SelectTrigger>
                                        <SelectContent className="dark:bg-gray-900 dark:border-gray-800">
                                            <SelectItem value="draft" className="dark:text-gray-200 dark:hover:bg-gray-800">{t('Draft')}</SelectItem>
                                            <SelectItem value="sent" className="dark:text-gray-200 dark:hover:bg-gray-800">{t('Sent')}</SelectItem>
                                            <SelectItem value="accepted" className="dark:text-gray-200 dark:hover:bg-gray-800">{t('Accepted')}</SelectItem>
                                            <SelectItem value="rejected" className="dark:text-gray-200 dark:hover:bg-gray-800">{t('Rejected')}</SelectItem>
                                            <SelectItem value="expired" className="dark:text-gray-200 dark:hover:bg-gray-800">{t('Expired')}</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="flex items-end gap-2">
                                    <Button onClick={handleFilter} size="sm" className="dark:bg-primary dark:hover:bg-primary/90">{t('Apply')}</Button>
                                    <Button variant="outline" onClick={clearFilters} size="sm" className="dark:border-gray-800 dark:text-gray-300 dark:hover:bg-gray-800">{t('Clear')}</Button>
                                </div>
                            </div>
                        </CardContent>
                    )}

                    <CardContent className="p-0">
                        {viewMode === 'list' ? (
                            <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-700 dark:scrollbar-track-gray-900 max-h-[70vh] rounded-none w-full">
                                <div className="min-w-[1000px]">
                                    <DataTable
                                        data={quotations?.data || []}
                                        columns={tableColumns}
                                        onSort={handleSort}
                                        sortKey={sortField}
                                        sortDirection={sortDirection as 'asc' | 'desc'}
                                        className="rounded-none dark:bg-black"
                                        emptyState={
                                            <NoRecordsFound
                                                icon={Receipt}
                                                title={t('No quotations found')}
                                                description={t('Get started by creating your first quotation.')}
                                                hasFilters={hasActiveFilters}
                                                onClearFilters={clearFilters}
                                                createPermission="create-quotations"
                                                onCreateClick={() => router.visit(route('quotations.create'))}
                                                createButtonText={t('Create Quotation')}
                                                className="h-auto"
                                            />
                                        }
                                    />
                                </div>
                            </div>
                        ) : (
                            <div className="p-4">
                                {(stats?.total_count ?? 0) > 0 ? (
                                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-2 2xl:grid-cols-4 gap-4">
                                        {STATUS_COLUMNS.map((column) => {
                                            const items = boardData?.[column.key] || [];
                                            const statKey = column.key === 'accepted' ? 'accepted_count' : `${column.key}_count`;
                                            const totalForColumn = (stats as any)?.[statKey] ?? items.length;
                                            const hasMore = totalForColumn > items.length;
                                            return (
                                                <div key={column.key} className="bg-gray-50/60 dark:bg-gray-900/40 border border-gray-200 dark:border-gray-800 rounded-lg">
                                                    <div className="flex items-center justify-between px-3 py-2.5 border-b border-gray-200 dark:border-gray-800">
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
                                                            className="text-xs text-gray-600 dark:text-gray-400 hover:text-primary dark:hover:text-primary font-medium transition-colors cursor-pointer"
                                                        >
                                                            {t('View all')}
                                                        </button>
                                                    </div>
                                                    {hasMore && (
                                                        <p className="text-xs text-gray-500 dark:text-gray-400 font-medium px-3 pt-2">
                                                            {t('Showing latest')} {items.length} {t('of')} {totalForColumn}
                                                        </p>
                                                    )}
                                                    <div className="space-y-2 p-2 min-h-[100px] max-h-[calc(100vh-380px)] overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-700 dark:scrollbar-track-gray-900">
                                                        {items.map((quotation) => {
                                                            const initial = (quotation.customer?.name || '?').charAt(0).toUpperCase();
                                                            const isOverdue = quotation.display_status === 'expired' || (new Date(quotation.due_date) < new Date() && quotation.status !== 'accepted' && quotation.status !== 'rejected');
                                                            return (
                                                                <Card key={quotation.id} className="border border-gray-200 dark:border-gray-800 rounded-lg bg-white dark:bg-black hover:shadow-md hover:border-gray-300 dark:hover:border-gray-700 transition-all">
                                                                    <div className="p-3">
                                                                        <div className="flex items-start justify-between gap-2">
                                                                            <div className="flex items-center gap-1.5 min-w-0">
                                                                                {auth.user?.permissions?.includes('view-quotations') ? (
                                                                                    <h4 className="font-semibold text-sm text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300 cursor-pointer truncate transition-colors" onClick={() => router.get(route('quotations.show', quotation.id))}>
                                                                                        {quotation.quotation_number}
                                                                                    </h4>
                                                                                ) : (
                                                                                    <h4 className="font-semibold text-sm text-gray-900 dark:text-white truncate">{quotation.quotation_number}</h4>
                                                                                )}
                                                                                {quotation.revision_number > 1 && (
                                                                                    <span className="text-[10px] shrink-0 bg-gray-100 dark:bg-gray-800 text-gray-800 dark:text-gray-200 px-1.5 py-0.5 rounded-full font-medium">v{quotation.revision_number}</span>
                                                                                )}
                                                                            </div>
                                                                            <span className="text-sm font-bold text-gray-900 dark:text-white shrink-0">{formatCurrency(quotation.total_amount)}</span>
                                                                        </div>

                                                                        <div className="flex items-center gap-1.5 mt-2.5">
                                                                            <Avatar className="h-5 w-5 shrink-0">
                                                                                {(quotation.customer as any)?.avatar && (
                                                                                    <AvatarImage src={getImagePath((quotation.customer as any).avatar)} alt={quotation.customer?.name} />
                                                                                )}
                                                                                <AvatarFallback className="bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-200 text-[10px] font-semibold">
                                                                                    {initial}
                                                                                </AvatarFallback>
                                                                            </Avatar>
                                                                            <span className="text-xs text-gray-700 dark:text-gray-200 font-medium truncate" title={quotation.customer?.email || ''}>{quotation.customer?.name || '-'}</span>
                                                                        </div>

                                                                        <div className="flex items-center gap-3 flex-wrap mt-2 text-[11px] text-gray-600 dark:text-gray-300 font-medium">
                                                                            <span className="flex items-center gap-1">
                                                                                <CalendarDays className="h-3 w-3" /> {formatDate(quotation.quotation_date)}
                                                                            </span>
                                                                            {!!quotation.items?.length && (
                                                                                <span className="flex items-center gap-1">
                                                                                    <Package className="h-3 w-3" /> {quotation.items.length} {quotation.items.length === 1 ? t('item') : t('items')}
                                                                                </span>
                                                                            )}
                                                                            {quotation.payment_terms && (
                                                                                <span className="flex items-center gap-1 truncate">
                                                                                    <CreditCard className="h-3 w-3" /> {quotation.payment_terms}
                                                                                </span>
                                                                            )}
                                                                        </div>

                                                                        <div className="flex items-center justify-between mt-2">
                                                                            <span className="text-xs text-gray-600 dark:text-gray-300 font-medium">{t('Due')} {formatDate(quotation.due_date)}</span>
                                                                            <div className="flex items-center gap-1">
                                                                                {isOverdue && (
                                                                                    <span className="flex items-center gap-1 text-[10px] font-medium text-red-600 dark:text-red-400">
                                                                                        <AlertTriangle className="h-3 w-3" /> {t('Overdue')}
                                                                                    </span>
                                                                                )}
                                                                                {quotation.converted_to_invoice && (
                                                                                    <span className="text-[10px] px-1.5 py-0.5 rounded-full bg-purple-100 dark:bg-purple-900 text-purple-700 dark:text-purple-200 font-medium border border-purple-200 dark:border-purple-700">
                                                                                        {t('Invoiced')}
                                                                                    </span>
                                                                                )}
                                                                            </div>
                                                                        </div>

                                                                        {quotation.status === 'draft' && (() => {
                                                                            const daysSinceCreated = differenceInDays(new Date(), new Date(quotation.created_at));
                                                                            if (daysSinceCreated < 3) return null;
                                                                            return (
                                                                                <div className="flex items-center justify-between gap-2 mt-2.5 px-2 py-1.5 rounded-md bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60">
                                                                                    <span className="flex items-center gap-1 text-[11px] text-amber-700 dark:text-amber-300 font-medium">
                                                                                        <Lightbulb className="h-3 w-3 shrink-0" />
                                                                                        {t('Drafted')} {daysSinceCreated}{t('d ago')} — {t('send it?')}
                                                                                    </span>
                                                                                    {auth.user?.permissions?.includes('sent-quotations') && (
                                                                                        <button
                                                                                            type="button"
                                                                                            onClick={() => router.post(route('quotations.sent', quotation.id))}
                                                                                            className="text-[11px] font-semibold text-amber-700 dark:text-amber-300 hover:text-amber-900 dark:hover:text-amber-200 underline shrink-0 transition-colors"
                                                                                        >
                                                                                            {t('Send now')}
                                                                                        </button>
                                                                                    )}
                                                                                </div>
                                                                            );
                                                                        })()}

                                                                        {quotation.status === 'accepted' && !quotation.converted_to_invoice && (() => {
                                                                            const daysSinceAccepted = differenceInDays(new Date(), new Date(quotation.updated_at));
                                                                            if (daysSinceAccepted < 2) return null;
                                                                            return (
                                                                                <div className="flex items-center justify-between gap-2 mt-2.5 px-2 py-1.5 rounded-md bg-green-50 dark:bg-green-950/40 border border-green-200 dark:border-green-800/60">
                                                                                    <span className="flex items-center gap-1 text-[11px] text-green-700 dark:text-green-300 font-medium">
                                                                                        <Clock className="h-3 w-3 shrink-0" />
                                                                                        {t('Accepted')} {daysSinceAccepted}{t('d ago')} — {t('convert to invoice?')}
                                                                                    </span>
                                                                                    {auth.user?.permissions?.includes('convert-to-invoice-quotations') && (
                                                                                        <button
                                                                                            type="button"
                                                                                            onClick={() => openConvertDialog(quotation.id)}
                                                                                            className="text-[11px] font-semibold text-green-700 dark:text-green-300 hover:text-green-900 dark:hover:text-green-200 underline shrink-0 transition-colors"
                                                                                        >
                                                                                            {t('Convert now')}
                                                                                        </button>
                                                                                    )}
                                                                                </div>
                                                                            );
                                                                        })()}

                                                                        {canSeeActions && (
                                                                            <div className="flex items-center justify-end gap-0.5 mt-2.5 pt-2.5 border-t border-gray-100 dark:border-gray-800">
                                                                                {renderActions(quotation)}
                                                                            </div>
                                                                        )}
                                                                    </div>
                                                                </Card>
                                                            );
                                                        })}

                                                        {items.length === 0 && (
                                                            <div className="text-center py-8 text-gray-400 dark:text-gray-400 border border-dashed border-gray-300 dark:border-gray-800 rounded-lg">
                                                                <p className="text-xs">{t('No quotations')}</p>
                                                            </div>
                                                        )}
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                ) : (
                                    <NoRecordsFound
                                        icon={Receipt}
                                        title={t('No quotations found')}
                                        description={t('Get started by creating your first quotation.')}
                                        hasFilters={hasActiveFilters}
                                        onClearFilters={clearFilters}
                                        createPermission="create-quotations"
                                        onCreateClick={() => router.visit(route('quotations.create'))}
                                        createButtonText={t('Create Quotation')}
                                    />
                                )}
                            </div>
                        )}
                    </CardContent>

                    {viewMode === 'list' && (
                        <CardContent className="px-2 sm:px-4 py-2 border-t bg-gray-50/30 dark:bg-black dark:border-gray-800 overflow-x-auto">
                            <Pagination
                                data={{ ...quotations, ...quotations.meta }}
                                routeName="quotations.index"
                                filters={{ ...filters, per_page: perPage, view: viewMode }}
                            />
                        </CardContent>
                    )}
                </Card>

                <ConfirmationDialog
                    open={deleteState.isOpen}
                    onOpenChange={closeDeleteDialog}
                    title={t('Delete Quotation')}
                    message={deleteState.message}
                    confirmText={t('Delete')}
                    onConfirm={confirmDelete}
                    variant="destructive"
                />

                <ConfirmationDialog
                    open={convertState.isOpen}
                    onOpenChange={closeConvertDialog}
                    title={t('Convert to Invoice')}
                    message={t('Are you sure you want to convert this quotation to invoice?')}
                    confirmText={t('Convert')}
                    onConfirm={confirmConvert}
                />

                <ConfirmationDialog
                    open={duplicateState.isOpen}
                    onOpenChange={closeDuplicateDialog}
                    title={t('Duplicate Quotation')}
                    message={t('Are you sure you want to duplicate this quotation?')}
                    confirmText={t('Duplicate')}
                    onConfirm={confirmDuplicate}
                />
            </AuthenticatedLayout>
        </TooltipProvider>
    );
}