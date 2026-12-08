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
import { Plus, Edit as EditIcon, Trash2, Eye, FileText, Package, Receipt, Download, Send, Check, X, RefreshCw, Copy, FilePlus2, CheckCircle2, XCircle, CalendarDays, Clock3, Lightbulb, Clock, ArrowRight, StickyNote } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { ListGridToggle } from '@/components/ui/list-grid-toggle';
import { formatCurrency, formatDate, getImagePath } from '@/utils/helpers';
import { getStatusBadgeClasses, isRetainerOverdue } from './utils';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import NoRecordsFound from '@/components/no-records-found';
import { cn } from '@/lib/utils';
import { Retainer, RetainerFilters } from './types';

interface RetainerStats {
    total_count: number;
    total_value: number;
    draft_count: number;
    draft_value: number;
    sent_count: number;
    sent_value: number;
    accepted_count: number;
    accepted_value: number;
    paid_count: number;
    paid_value: number;
    overdue_count: number;
}

interface RetainerIndexProps {
    retainers: {
        data: Retainer[];
        links: any[];
        meta: any;
    };
    customers: Array<{ id: number; name: string; email: string }>;
    auth: any;
    stats?: RetainerStats;
    [key: string]: any;
}

export default function Index() {
    const { t } = useTranslation();
    const { retainers, customers, auth, stats } = usePage<RetainerIndexProps>().props;
    const urlParams = useMemo(() => new URLSearchParams(window.location.search), []);

    const [filters, setFilters] = useState<RetainerFilters>({
        search: urlParams.get('search') || '',
        customer_id: urlParams.get('customer_id') || '',
        status: urlParams.get('status') || '',
        date_range: urlParams.get('date_range') || ''
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [viewMode, setViewMode] = useState<'list' | 'grid'>(urlParams.get('view') as 'list' | 'grid' || 'grid');
    const [showFilters, setShowFilters] = useState(false);

    useFlashMessages();

    // signature
    const SignatureButtons = ({ retainer }: { retainer: Retainer }) => {
        const signatureButtons = usePageButtons('signatureBtn', { invoice: retainer });

        return (
            <>
                {signatureButtons.map((button: any) => (
                    <div key={button.id}>{button.component}</div>
                ))}
            </>
        );
    };

    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Retainers', settingKey: 'GoogleDrive Retainers' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Retainers', settingKey: 'OneDrive Retainers' });
    const dropboxBtn = usePageButtons('dropboxBtn', { module: 'Retainers', settingKey: 'Dropbox Retainers' });
    const boxBtn = usePageButtons('boxBtn', { module: 'Retainers', settingKey: 'Box Retainers' });

    const pageButtons = usePageButtons('retainerBtn', 'Retainer data');

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'retainers.destroy',
        defaultMessage: t('Are you sure you want to delete this retainer?')
    });

    const [duplicateState, setDuplicateState] = useState({ isOpen: false, retainerId: null as number | null });

    const openDuplicateDialog = (retainerId: number) => {
        setDuplicateState({ isOpen: true, retainerId });
    };

    const closeDuplicateDialog = () => {
        setDuplicateState({ isOpen: false, retainerId: null });
    };

    const confirmDuplicate = () => {
        if (duplicateState.retainerId) {
            router.post(route('retainers.duplicate', duplicateState.retainerId));
        }
        closeDuplicateDialog();
    };

    const [convertState, setConvertState] = useState({ isOpen: false, retainerId: null as number | null });

    const openConvertDialog = (retainerId: number) => {
        setConvertState({ isOpen: true, retainerId });
    };

    const closeConvertDialog = () => {
        setConvertState({ isOpen: false, retainerId: null });
    };

    const confirmConvert = () => {
        if (convertState.retainerId) {
            router.post(route('retainers.convert-to-invoice', convertState.retainerId));
        }
        closeConvertDialog();
    };

    const filterByStatus = (status: string) => {
        setFilters({ ...filters, status });
        router.get(route('retainers.index'), { ...filters, status, per_page: perPage, view: viewMode }, {
            preserveState: true,
            replace: true
        });
    };

    const showAllRetainers = () => {
        setFilters({ search: '', customer_id: '', status: '', date_range: '' });
        router.get(route('retainers.index'), { per_page: perPage, view: viewMode });
    };

    const handleFilter = () => {
        router.get(route('retainers.index'), { ...filters, per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode }, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('retainers.index'), { ...filters, per_page: perPage, sort: field, direction, view: viewMode }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({ search: '', customer_id: '', status: '', date_range: '' });
        router.get(route('retainers.index'), { per_page: perPage, view: viewMode });
    };

    // Statistics Cards
    const statCards = [
        { key: '', label: t('Total Retainers'), value: stats?.total_count ?? 0, sub: formatCurrency(stats?.total_value ?? 0), icon: FileText, iconClass: 'text-primary bg-primary/10 dark:bg-primary/20' },
        { key: 'draft', label: t('Draft'), value: stats?.draft_count ?? 0, sub: formatCurrency(stats?.draft_value ?? 0), icon: FilePlus2, iconClass: 'text-gray-600 bg-gray-100 dark:text-gray-400 dark:bg-gray-700' },
        { key: 'sent', label: t('Sent'), value: stats?.sent_count ?? 0, sub: formatCurrency(stats?.sent_value ?? 0), icon: Send, iconClass: 'text-blue-600 bg-blue-100 dark:text-blue-400 dark:bg-blue-900/40' },
        { key: 'accepted', label: t('Accepted'), value: stats?.accepted_count ?? 0, sub: formatCurrency(stats?.accepted_value ?? 0), icon: CheckCircle2, iconClass: 'text-green-600 bg-green-100 dark:text-green-400 dark:bg-green-900/40' },
        { key: 'paid', label: t('Paid'), value: stats?.paid_count ?? 0, sub: formatCurrency(stats?.paid_value ?? 0), icon: CheckCircle2, iconClass: 'text-green-700 bg-green-200 dark:text-green-300 dark:bg-green-900/50' },
        { key: 'overdue', label: t('Overdue'), value: stats?.overdue_count ?? 0, sub: t('Past due date'), icon: XCircle, iconClass: 'text-orange-600 bg-orange-100 dark:text-orange-400 dark:bg-orange-900/40' },
    ];

    const tableColumns = [
        {
            key: 'retainer_number',
            header: t('Retainer Number'),
            sortable: true,
            render: (value: string, retainer: Retainer) =>
                auth.user?.permissions?.includes('view-retainer') ? (
                    <span className="text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300 cursor-pointer" onClick={() => router.get(route('retainers.show', retainer.id))}>{value}</span>
                ) : (
                    <span>{value}</span>
                )
        },
        {
            key: 'customer',
            header: t('Customer'),
            render: (value: any) => value?.name || '-'
        },
        {
            key: 'retainer_date',
            header: t('Retainer Date'),
            sortable: true,
            render: (value: string) => formatDate(value)
        },
        {
            key: 'due_date',
            header: t('Due Date'),
            sortable: true,
            render: (value: string, retainer: Retainer) => {
                const now = new Date();
                const due = new Date(value);
                const diffDays = Math.ceil((due.getTime() - now.getTime()) / (1000 * 60 * 60 * 24));
                const isOverdue = isRetainerOverdue(retainer);
                const isDueSoon = ['sent', 'accepted', 'partial'].includes(retainer.status) && !isOverdue && diffDays >= 0 && diffDays <= 7;
                return (
                    <div>
                        <span className={isOverdue ? 'text-red-600 dark:text-red-300 font-medium' : isDueSoon ? 'text-yellow-600 dark:text-yellow-300 font-medium' : ''}>
                            {formatDate(value)}
                        </span>
                        {isOverdue && <div className="text-xs text-red-600 dark:text-red-300 font-medium mt-1">{t('Overdue')}</div>}
                        {isDueSoon && <div className="text-xs text-yellow-600 dark:text-yellow-300 font-medium mt-1">{t('Due Soon')}</div>}
                    </div>
                );
            }
        },
        {
            key: 'subtotal',
            header: t('Subtotal'),
            sortable: true,
            render: (value: number) => formatCurrency(value)
        },
        {
            key: 'tax_amount',
            header: t('Tax'),
            sortable: true,
            render: (value: number) => formatCurrency(value)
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
                <span className={getStatusBadgeClasses(value)}>
                    {t(value.charAt(0).toUpperCase() + value.slice(1))}
                </span>
            )
        },
        ...(auth.user?.permissions?.some((p: string) => ['view-retainer', 'edit-retainer', 'delete-retainer', 'sent-retainer', 'print-retainer', 'accept-retainer', 'reject-retainer', 'convert-to-invoice-retainer'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, retainer: Retainer) => (
                <div className="flex gap-1">
                    <TooltipProvider>
                        <SignatureButtons retainer={retainer} />
                        {auth.user?.permissions?.includes('print-retainer') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => {
                                            const isRTL = typeof document !== 'undefined' && (document.documentElement.dir === 'rtl' || document.body.classList.contains('rtl'));
                                            window.open(route('retainers.print', retainer.id) + '?download=pdf' + (isRTL ? '&direction=rtl' : ''), '_blank');
                                        }}
                                        className="h-8 w-8 p-0 text-orange-600 dark:text-orange-300 hover:text-orange-700"
                                    >
                                        <Download className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Download PDF')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}

                        {retainer.status === 'draft' && auth.user?.permissions?.includes('sent-retainer') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => router.post(route('retainers.sent', retainer.id))}
                                        className="h-8 w-8 p-0 text-purple-600 dark:text-purple-300 hover:text-purple-700 dark:hover:text-purple-300"
                                    >
                                        <Send className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Send Retainer')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {retainer.status === 'sent' && auth.user?.permissions?.includes('accept-retainer') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => router.post(route('retainers.accept', retainer.id))}
                                        className="h-8 w-8 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300"
                                    >
                                        <Check className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Accept')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {retainer.status === 'sent' && auth.user?.permissions?.includes('reject-retainer') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => router.post(route('retainers.reject', retainer.id))}
                                        className="h-8 w-8 p-0 text-red-600 dark:text-red-300 hover:text-red-700 dark:hover:text-red-300"
                                    >
                                        <X className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Reject')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}

                        {retainer.converted_to_invoice ? (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => router.get(route('sales-invoices.show', retainer.invoice_id))}
                                        className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300"
                                    >
                                        <Receipt className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('View Sales Invoice')}</p></TooltipContent>
                            </Tooltip>
                        ) : (
                            auth.user?.permissions?.includes('convert-to-invoice-retainer') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <span>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={(retainer.status === 'partial' || retainer.status === 'paid') && retainer.paid_amount > 0 ? () => openConvertDialog(retainer.id) : undefined}
                                                disabled={!((retainer.status === 'partial' || retainer.status === 'paid') && retainer.paid_amount > 0)}
                                                className={`h-8 w-8 p-0 ${(retainer.status === 'partial' || retainer.status === 'paid') && retainer.paid_amount > 0 ? 'text-indigo-600 dark:text-indigo-300 hover:text-indigo-700 dark:hover:text-indigo-300' : 'text-gray-400 cursor-not-allowed'}`}
                                            >
                                                <RefreshCw className="h-4 w-4" />
                                            </Button>
                                        </span>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{(retainer.status === 'partial' || retainer.status === 'paid') && retainer.paid_amount > 0 ? t('Convert to Invoice') : t('Only partial or paid retainers can be converted to invoice.')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            )
                        )}

                        {auth.user?.permissions?.includes('duplicate-retainer') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openDuplicateDialog(retainer.id)}
                                        className="h-8 w-8 p-0 text-gray-600 dark:text-slate-300 hover:text-gray-700 dark:hover:text-slate-300"
                                    >
                                        <Copy className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Duplicate')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}

                        {auth.user?.permissions?.includes('view-retainer') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => router.get(route('retainers.show', retainer.id))}
                                        className="h-8 w-8 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300"
                                    >
                                        <Eye className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('View')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}

                        {retainer.status === 'draft' && auth.user?.permissions?.includes('edit-retainer') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => router.visit(route('retainers.edit', retainer.id))}
                                        className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300"
                                    >
                                        <EditIcon className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Edit')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}

                        {retainer.status === 'draft' && auth.user?.permissions?.includes('delete-retainer') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openDeleteDialog(retainer.id)}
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
            )
        }] : [])
    ];

    const canSeeActions = auth.user?.permissions?.some((p: string) => ['view-retainer', 'edit-retainer', 'delete-retainer', 'sent-retainer', 'print-retainer', 'accept-retainer', 'reject-retainer', 'convert-to-invoice-retainer'].includes(p));

    const renderGridActions = (retainer: Retainer) => (
        <TooltipProvider>
            <SignatureButtons retainer={retainer} />
            {auth.user?.permissions?.includes('print-retainer') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => {
                                const isRTL = typeof document !== 'undefined' && (document.documentElement.dir === 'rtl' || document.body.classList.contains('rtl'));
                                window.open(route('retainers.print', retainer.id) + '?download=pdf' + (isRTL ? '&direction=rtl' : ''), '_blank');
                            }}
                            className="h-7 w-7 p-0 text-orange-600 dark:text-orange-300 hover:text-orange-700"
                        >
                            <Download className="h-3.5 w-3.5" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Download PDF')}</p></TooltipContent>
                </Tooltip>
            )}
            {retainer.status === 'draft' && auth.user?.permissions?.includes('sent-retainer') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => router.post(route('retainers.sent', retainer.id))} className="h-7 w-7 p-0 text-purple-600 dark:text-purple-300 hover:text-purple-700">
                            <Send className="h-3.5 w-3.5" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Send Retainer')}</p></TooltipContent>
                </Tooltip>
            )}
            {retainer.status === 'sent' && auth.user?.permissions?.includes('accept-retainer') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => router.post(route('retainers.accept', retainer.id))} className="h-7 w-7 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                            <Check className="h-3.5 w-3.5" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Accept')}</p></TooltipContent>
                </Tooltip>
            )}
            {retainer.status === 'sent' && auth.user?.permissions?.includes('reject-retainer') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => router.post(route('retainers.reject', retainer.id))} className="h-7 w-7 p-0 text-red-600 dark:text-red-300 hover:text-red-700">
                            <X className="h-3.5 w-3.5" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Reject')}</p></TooltipContent>
                </Tooltip>
            )}
            {retainer.converted_to_invoice ? (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => router.get(route('sales-invoices.show', retainer.invoice_id))} className="h-7 w-7 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                            <Receipt className="h-3.5 w-3.5" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('View Sales Invoice')}</p></TooltipContent>
                </Tooltip>
            ) : (
                auth.user?.permissions?.includes('convert-to-invoice-retainer') && (
                    <Tooltip delayDuration={0}>
                        <TooltipTrigger asChild>
                            <span>
                                <Button
                                    variant="ghost" size="sm"
                                    onClick={(retainer.status === 'partial' || retainer.status === 'paid') && retainer.paid_amount > 0 ? () => openConvertDialog(retainer.id) : undefined}
                                    disabled={!((retainer.status === 'partial' || retainer.status === 'paid') && retainer.paid_amount > 0)}
                                    className={`h-7 w-7 p-0 ${(retainer.status === 'partial' || retainer.status === 'paid') && retainer.paid_amount > 0 ? 'text-indigo-600 hover:text-indigo-700' : 'text-gray-400 cursor-not-allowed'}`}
                                >
                                    <RefreshCw className="h-3.5 w-3.5" />
                                </Button>
                            </span>
                        </TooltipTrigger>
                        <TooltipContent><p>{(retainer.status === 'partial' || retainer.status === 'paid') && retainer.paid_amount > 0 ? t('Convert to Invoice') : t('Only partial or paid retainers can be converted to invoice.')}</p></TooltipContent>
                    </Tooltip>
                )
            )}
            {auth.user?.permissions?.includes('duplicate-retainer') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => openDuplicateDialog(retainer.id)} className="h-7 w-7 p-0 text-gray-600 dark:text-gray-400 hover:text-gray-700">
                            <Copy className="h-3.5 w-3.5" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Duplicate')}</p></TooltipContent>
                </Tooltip>
            )}
            {auth.user?.permissions?.includes('view-retainer') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => router.get(route('retainers.show', retainer.id))} className="h-7 w-7 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                            <Eye className="h-3.5 w-3.5" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('View')}</p></TooltipContent>
                </Tooltip>
            )}
            {retainer.status === 'draft' && auth.user?.permissions?.includes('edit-retainer') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => router.visit(route('retainers.edit', retainer.id))} className="h-7 w-7 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                            <EditIcon className="h-3.5 w-3.5" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                </Tooltip>
            )}
            {retainer.status === 'draft' && auth.user?.permissions?.includes('delete-retainer') && (
                <Tooltip delayDuration={0}>
                    <TooltipTrigger asChild>
                        <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(retainer.id)} className="h-7 w-7 p-0 text-destructive hover:text-destructive">
                            <Trash2 className="h-3.5 w-3.5" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                </Tooltip>
            )}
        </TooltipProvider>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Retainer') },
                { label: t(' Retainers') }
            ]}
            pageTitle={t('Manage Retainers')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>
                        {googleDriveButtons.map((button: any) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {oneDriveButtons.map((button: any) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {dropboxBtn.map((button: any) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {boxBtn.map((button: any) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {auth.user?.permissions?.includes('create-retainer') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => router.visit(route('retainers.create'))}>
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Create')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {pageButtons.map((button: any) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                    </TooltipProvider>
                </div>
            }
        >
            <Head title={t('Retainers')} />

            {/* Statistics Cards */}
            <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-3 2xl:grid-cols-6 gap-3 mb-4">
                {statCards.map((card) => {
                    const Icon = card.icon;
                    const isActive = card.key !== '' && filters.status === card.key;
                    return (
                        <button
                            key={card.label}
                            type="button"
                            onClick={() => card.key ? filterByStatus(card.key) : showAllRetainers()}
                            className={[
                                'group text-left rounded-lg border bg-white dark:bg-gray-800 p-3 transition-shadow hover:shadow-md',
                                isActive ? 'border-primary ring-1 ring-primary' : 'border-gray-200 dark:border-gray-700'
                            ].join(' ')}
                        >
                            <div className="flex items-center justify-between">
                                <span className={[
                                    'relative h-8 w-8 rounded-md flex items-center justify-center transition-transform duration-200 group-hover:scale-110',
                                    card.iconClass
                                ].join(' ')}>
                                    {card.key === 'overdue' && card.value > 0 && (
                                        <span className="absolute inset-0 rounded-md bg-orange-400/40 animate-ping" />
                                    )}
                                    <Icon className={[
                                        'h-4 w-4 relative',
                                        card.key === 'overdue' && card.value > 0 && 'animate-pulse'
                                    ].filter(Boolean).join(' ')} />
                                </span>
                                <span className="text-xl font-bold text-gray-900 dark:text-gray-100">{card.value}</span>
                            </div>
                            <p className="text-xs font-medium text-gray-600 dark:text-gray-300 mt-2">{card.label}</p>
                            <p className="text-xs text-gray-400 dark:text-gray-500 truncate">{card.sub}</p>
                        </button>
                    );
                })}
            </div>

            <Card className="shadow-sm">
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-gray-800/50">
                    <div className="flex flex-col gap-3 sm:gap-4">
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                            <div className="flex-1 min-w-0">
                                <SearchInput
                                    value={filters.search || ''}
                                    onChange={(value: any) => setFilters({ ...filters, search: value })}
                                    onSearch={handleFilter}
                                    placeholder={t('Search by retainer number or customer...')}
                                    className="w-full"
                                />
                            </div>
                            <div className="flex items-center gap-2 flex-shrink-0">
                                <ListGridToggle
                                    currentView={viewMode}
                                    routeName="retainers.index"
                                    filters={{ ...filters, per_page: perPage }}
                                />
                                <PerPageSelector
                                    routeName="retainers.index"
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
                    <CardContent className="p-3 sm:p-4 lg:p-6 bg-blue-50/30 dark:bg-blue-950/20 border-b">
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                            {auth.user?.permissions?.includes('manage-users') && (
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Customer')}</label>
                                    <Select value={filters.customer_id} onValueChange={(value: any) => setFilters({ ...filters, customer_id: value })}>
                                        <SelectTrigger>
                                            <SelectValue placeholder={t('Filter by customer')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {customers.map((customer: any) => (
                                                <SelectItem key={customer.id} value={customer.id.toString()}>
                                                    {customer.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Status')}</label>
                                <Select value={filters.status || 'all'} onValueChange={(value: any) => setFilters({ ...filters, status: value === 'all' ? '' : value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by status')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All')}</SelectItem>
                                        <SelectItem value="draft">{t('Draft')}</SelectItem>
                                        <SelectItem value="sent">{t('Sent')}</SelectItem>
                                        <SelectItem value="accepted">{t('Accepted')}</SelectItem>
                                        <SelectItem value="rejected">{t('Rejected')}</SelectItem>
                                        <SelectItem value="overdue">{t('Overdue')}</SelectItem>
                                        <SelectItem value="partial">{t('Partial')}</SelectItem>
                                        <SelectItem value="paid">{t('Paid')}</SelectItem>
                                        <SelectItem value="converted">{t('Converted')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Date Range')}</label>
                                <DateRangePicker
                                    value={filters.date_range}
                                    onChange={(value: any) => setFilters({ ...filters, date_range: value })}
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
                    {viewMode === 'list' ? (
                        <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none w-full">
                            <div className="min-w-[800px]">
                                <DataTable
                                    data={retainers.data}
                                    columns={tableColumns}
                                    onSort={handleSort}
                                    sortKey={sortField}
                                    sortDirection={sortDirection as 'asc' | 'desc'}
                                    className="rounded-none"
                                    emptyState={
                                        <NoRecordsFound
                                            icon={Receipt}
                                            title={t('No retainers found')}
                                            description={t('Get started by creating your first retainer.')}
                                            hasFilters={!!(filters.search || filters.customer_id || filters.status)}
                                            onClearFilters={clearFilters}
                                            createPermission="create-retainer"
                                            onCreateClick={() => router.visit(route('retainers.create'))}
                                            createButtonText={t('Create Retainer')}
                                            className="h-auto"
                                        />
                                    }
                                />
                            </div>
                        </div>
                    ) : (
                        <div className="overflow-auto max-h-[70vh] p-4">
                            {retainers.data.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-4">
                                    {retainers.data.map((retainer: Retainer) => {
                                        const initial = (retainer.customer?.name || '?').charAt(0).toUpperCase();
                                        const isOverdue = isRetainerOverdue(retainer);
                                        const daysSinceCreated = differenceInDays(new Date(), new Date(retainer.created_at));
                                        const daysSinceAccepted = differenceInDays(new Date(), new Date(retainer.updated_at));

                                        return (
                                            <Card key={retainer.id} className={cn(
                                                'group rounded-xl bg-white dark:bg-gray-900 transition-all duration-200 hover:shadow-md hover:-translate-y-0.5 flex flex-col overflow-hidden border border-gray-200 dark:border-gray-700 hover:border-gray-300 dark:hover:border-gray-600'
                                            )}>
                                                {/* Coloured top accent bar */}
                                                <div className={cn(
                                                    'h-[3px] w-full',
                                                    retainer.status === 'draft'     ? 'bg-gray-400 dark:bg-gray-500' :
                                                    retainer.status === 'sent'      ? 'bg-blue-400' :
                                                    retainer.status === 'accepted'  ? 'bg-green-400' :
                                                    retainer.status === 'rejected'  ? 'bg-red-400' :
                                                    retainer.status === 'partial'   ? 'bg-yellow-400' :
                                                    retainer.status === 'paid'      ? 'bg-green-500' :
                                                    retainer.status === 'converted' ? 'bg-purple-400' :
                                                                                      'bg-gray-300 dark:bg-gray-600'
                                                )} />

                                                {/* Card Header */}
                                                <div className="px-4 pt-3.5 pb-3">
                                                    {/* Row 1: retainer number + status */}
                                                    <div className="flex items-start justify-between gap-2 mb-3">
                                                        <div className="min-w-0">
                                                            {auth.user?.permissions?.includes('view-retainer') ? (
                                                                <h4
                                                                    className="font-semibold text-sm text-blue-600 hover:text-blue-700 dark:hover:text-blue-300 dark:text-blue-400 cursor-pointer truncate leading-snug"
                                                                    onClick={() => router.get(route('retainers.show', retainer.id))}
                                                                >
                                                                    {retainer.retainer_number}
                                                                </h4>
                                                            ) : (
                                                                <h4 className="font-semibold text-sm text-gray-900 dark:text-gray-100 truncate leading-snug">{retainer.retainer_number}</h4>
                                                            )}
                                                        </div>
                                                        <span className={cn(getStatusBadgeClasses(retainer.status), 'shrink-0')}>
                                                            {t(retainer.status.charAt(0).toUpperCase() + retainer.status.slice(1))}
                                                        </span>
                                                    </div>

                                                    {/* Row 2: customer avatar + name + total amount */}
                                                    <div className="flex items-center justify-between gap-2">
                                                        <div className="flex items-center gap-2 min-w-0">
                                                            <Avatar className="h-7 w-7 shrink-0 ring-2 ring-white dark:ring-gray-800 shadow-sm">
                                                                {(retainer.customer as any)?.avatar && (
                                                                    <AvatarImage src={getImagePath((retainer.customer as any).avatar)} alt={retainer.customer?.name} />
                                                                )}
                                                                <AvatarFallback className="bg-primary/10 text-primary text-[11px] font-bold">{initial}</AvatarFallback>
                                                            </Avatar>
                                                            <span className="text-xs font-medium text-gray-700 dark:text-gray-300 truncate">{retainer.customer?.name || '-'}</span>
                                                        </div>
                                                        <span className="text-base font-bold text-gray-900 dark:text-gray-100 shrink-0 tabular-nums">{formatCurrency(retainer.total_amount)}</span>
                                                    </div>

                                                    {/* Row 3: dates */}
                                                    <div className="flex items-center gap-1.5 mt-2.5 text-[11px]">
                                                        <CalendarDays className="h-3 w-3 text-gray-400 shrink-0" />
                                                        <span className="text-gray-500 dark:text-gray-400">{formatDate(retainer.retainer_date)}</span>
                                                        <ArrowRight className="h-3 w-3 text-gray-300 shrink-0" />
                                                        <span className={cn(isOverdue ? 'text-red-500 font-semibold' : 'text-gray-500 dark:text-gray-400')}>{formatDate(retainer.due_date)}</span>
                                                        {isOverdue && (
                                                            <span className="ml-0.5 bg-red-100 dark:bg-red-900/30 text-red-600 dark:text-red-400 px-1.5 py-0.5 rounded-full text-[10px] font-semibold">
                                                                {t('Overdue')}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>

                                                {/* Card Body */}
                                                <div className="px-4 pb-3 pt-2.5 space-y-2 flex-1 border-t border-gray-100 dark:border-gray-800">

                                                    {/* Tags row: items / notes / payment terms */}
                                                    <div className="flex items-center gap-1.5 flex-wrap">
                                                        {!!((retainer.items_count ?? retainer.items?.length ?? 0) > 0) && (
                                                            <span className="inline-flex items-center gap-1 text-[11px] text-gray-600 dark:text-gray-400 bg-gray-50 dark:bg-gray-950/30 border border-gray-200 dark:border-gray-800 px-2 py-0.5 rounded-full cursor-default">
                                                                <Package className="h-3 w-3" />
                                                                {retainer.items_count ?? retainer.items?.length}
                                                                {' '}{(retainer.items_count ?? retainer.items?.length ?? 0) === 1 ? t('item') : t('items')}
                                                            </span>
                                                        )}
                                                        {retainer.notes && (
                                                            <Tooltip delayDuration={0}>
                                                                <TooltipTrigger asChild>
                                                                    <span className="inline-flex items-center gap-1 text-[11px] text-gray-600 dark:text-gray-400 bg-gray-50 dark:bg-gray-950/30 border border-gray-200 dark:border-gray-800 px-2 py-0.5 rounded-full cursor-default">
                                                                        <StickyNote className="h-3 w-3" />{t('Notes')}
                                                                    </span>
                                                                </TooltipTrigger>
                                                                <TooltipContent side="top" className="max-w-[200px]">
                                                                    <p className="text-xs leading-5 line-clamp-4 break-words">{retainer.notes}</p>
                                                                </TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {retainer.payment_terms && (
                                                            <Tooltip delayDuration={0}>
                                                                <TooltipTrigger asChild>
                                                                    <span className="inline-flex items-center gap-1 text-[11px] text-gray-600 dark:text-gray-400 bg-gray-50 dark:bg-gray-950/30 border border-gray-200 dark:border-gray-800 px-2 py-0.5 rounded-full cursor-default truncate">
                                                                        <Clock3 className="h-3 w-3 shrink-0" />
                                                                        <span className="truncate">{retainer.payment_terms}</span>
                                                                    </span>
                                                                </TooltipTrigger>
                                                                <TooltipContent side="top" className="max-w-[220px]">
                                                                    <p className="text-xs leading-5 line-clamp-2 break-words">{retainer.payment_terms}</p>
                                                                </TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                    </div>

                                                    {/* Tax / Discount / Net row */}
                                                    <div className="flex items-center justify-between text-[11px] pt-0.5">
                                                        <span className="text-gray-500 dark:text-gray-500">
                                                            {t('Tax')} {formatCurrency(retainer.tax_amount)}
                                                            {retainer.discount_amount > 0 && ` · ${t('Disc')} ${formatCurrency(retainer.discount_amount)}`}
                                                        </span>
                                                        <span className="font-semibold text-gray-700 dark:text-gray-300">
                                                            {t('Net')} {formatCurrency(retainer.total_amount)}
                                                        </span>
                                                    </div>

                                                    {/* Draft nudge */}
                                                    {retainer.status === 'draft' && daysSinceCreated >= 3 && (
                                                        <div className="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900/50">
                                                            <span className="flex items-center gap-1.5 text-[11px] text-amber-700 dark:text-amber-400">
                                                                <Lightbulb className="h-3 w-3 shrink-0" />
                                                                {t('Drafted')} {daysSinceCreated}{t('d ago')} — {t('send it?')}
                                                            </span>
                                                            {auth.user?.permissions?.includes('sent-retainer') && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => router.post(route('retainers.sent', retainer.id))}
                                                                    className="text-[11px] font-semibold text-amber-700 dark:text-amber-400 hover:text-amber-900 dark:hover:text-amber-200 underline shrink-0"
                                                                >
                                                                    {t('Send now')}
                                                                </button>
                                                            )}
                                                        </div>
                                                    )}

                                                    {/* Convert nudge */}
                                                    {(retainer.status === 'partial' || retainer.status === 'paid') && retainer.paid_amount > 0 && !retainer.converted_to_invoice && daysSinceAccepted >= 2 && (
                                                        <div className="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-green-50 dark:bg-green-950/30 border border-green-200 dark:border-green-900/50">
                                                            <span className="flex items-center gap-1.5 text-[11px] text-green-700 dark:text-green-400">
                                                                <Clock className="h-3 w-3 shrink-0" />
                                                                {t('Accepted')} {daysSinceAccepted}{t('d ago')} — {t('convert to invoice?')}
                                                            </span>
                                                            {auth.user?.permissions?.includes('convert-to-invoice-retainer') && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => openConvertDialog(retainer.id)}
                                                                    className="text-[11px] font-semibold text-green-700 dark:text-green-400 hover:text-green-900 dark:hover:text-green-200 underline shrink-0"
                                                                >
                                                                    {t('Convert now')}
                                                                </button>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>

                                                {/* Actions footer */}
                                                {canSeeActions && (
                                                    <div className="flex items-center justify-end gap-0.5 px-3 pb-2 pt-1.5 border-t border-gray-100 dark:border-gray-800 mt-auto bg-gray-50/50 dark:bg-gray-800/30">
                                                        {renderGridActions(retainer)}
                                                    </div>
                                                )}
                                            </Card>
                                        );
                                    })}
                                </div>
                            ) : (
                                <NoRecordsFound
                                    icon={Receipt}
                                    title={t('No retainers found')}
                                    description={t('Get started by creating your first retainer.')}
                                    hasFilters={!!(filters.search || filters.customer_id || filters.status)}
                                    onClearFilters={clearFilters}
                                    createPermission="create-retainer"
                                    onCreateClick={() => router.visit(route('retainers.create'))}
                                    createButtonText={t('Create Retainer')}
                                    className="h-auto"
                                />
                            )}
                        </div>
                    )}
                </CardContent>

                <CardContent className="px-2 sm:px-4 py-2 border-t bg-gray-50/30 dark:bg-gray-800/30 overflow-x-auto">
                    <Pagination
                        data={{ ...retainers, ...retainers.meta }}
                        routeName="retainers.index"
                        filters={{ ...filters, per_page: perPage, view: viewMode }}
                    />
                </CardContent>
            </Card>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Retainer')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />

            <ConfirmationDialog
                open={convertState.isOpen}
                onOpenChange={closeConvertDialog}
                title={t('Convert to Invoice')}
                message={t('Are you sure you want to convert this retainer to invoice?')}
                confirmText={t('Convert')}
                onConfirm={confirmConvert}
            />

            <ConfirmationDialog
                open={duplicateState.isOpen}
                onOpenChange={closeDuplicateDialog}
                title={t('Duplicate Retainer')}
                message={t('Are you sure you want to duplicate this retainer?')}
                confirmText={t('Duplicate')}
                onConfirm={confirmDuplicate}
            />
        </AuthenticatedLayout>
    );
}