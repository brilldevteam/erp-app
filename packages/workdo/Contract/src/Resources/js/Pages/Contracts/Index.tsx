import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { usePageButtons } from '@/hooks/usePageButtons';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from "@/components/ui/card";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit as EditIcon, Trash2, Eye, FileSignature, FileText, ChevronDown, MoreVertical, Clock, CheckCircle2, XCircle, FolderClosed, AlarmClock, Info } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import Create from './Create';
import EditContract from './Edit';
import DuplicateButton from './components/DuplicateButton';
import NoRecordsFound from '@/components/no-records-found';
import { Contract, ContractsIndexProps, ContractFilters, ContractModalState } from './types';
import { formatDate, formatCurrency, getImagePath } from '@/utils/helpers';

const getContractStatusColor = (status: any) => {
    const statusValue = status?.toString().toLowerCase();
    switch (statusValue) {
        case 'pending':
        case 'draft':
            return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/40 dark:text-yellow-300';
        case 'accepted':
        case 'active':
            return 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300';
        case 'declined':
            return 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300';
        case 'closed':
            return 'bg-slate-100 text-slate-800 dark:bg-slate-700 dark:text-slate-300';
        case 'archived':
            return 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300';
        default:
            return 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300';
    }
};

const getContractStatusText = (status: any, t: (key: string) => string) => {
    const statusValue = status?.toString().toLowerCase();
    switch (statusValue) {
        case 'pending':
            return t('Pending');
        case 'accepted':
            return t('Accepted');
        case 'declined':
            return t('Declined');
        case 'closed':
            return t('Closed');
        case 'draft':
            return t('Draft');
        case 'active':
            return t('Active');
        case 'archived':
            return t('Archived');
        default:
            return t('Pending');
    }
};

export default function Index() {
    const { t } = useTranslation();
    const { contracts, auth, users, contracttypes } = usePage<ContractsIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<ContractFilters>({
        subject: urlParams.get('subject') || '',
        description: urlParams.get('description') || '',
        type_id: urlParams.get('type_id') || '',
        status: urlParams.get('status') || '',
        user_id: urlParams.get('user_id') || '',
        date_range: (() => {
            const fromDate = urlParams.get('date_from');
            const toDate = urlParams.get('date_to');
            return (fromDate && toDate) ? `${fromDate} - ${toDate}` : '';
        })()
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [modalState, setModalState] = useState<ContractModalState>({
        isOpen: false,
        mode: '',
        data: null
    });


    const [showFilters, setShowFilters] = useState(false);
    const [activeTab, setActiveTab] = useState(
        urlParams.get('expiring_soon') === '1' ? 'expiring_soon' : (urlParams.get('status') || 'total')
    );



    useFlashMessages();

    const pageButtons = usePageButtons('contractStackBtn', 'Contracts');
    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Contracts', settingKey: 'GoogleDrive Contracts' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Contracts', settingKey: 'OneDrive Contracts' });
    const dropboxButtons = usePageButtons('dropboxBtn', { module: 'Contracts', settingKey: 'Dropbox Contracts' });

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'contract.destroy',
        defaultMessage: t('Are you sure you want to delete this contract?')
    });

    // Filters as the backend reads them: the date range as two dates, plus the "expiring soon" card.
    const queryFilters = ({ date_range, ...rest }: ContractFilters, tab = activeTab) => {
        const [date_from = '', date_to = ''] = (date_range || '').split(' - ');
        const params: Record<string, string> = { ...rest, date_from, date_to };
        if (tab === 'expiring_soon') params.expiring_soon = '1';
        return params;
    };

    const handleFilter = () => {
        router.get(route('contract.index'), { ...queryFilters(filters), per_page: perPage, sort: sortField, direction: sortDirection }, {
            preserveState: false,
            replace: true
        });
    };

    const updateStatus = (contractId: number, newStatus: string) => {
        router.patch(route('contract.update-status', contractId), {
            status: newStatus
        }, {
            preserveScroll: true,
            onSuccess: () => {
                // Status updated successfully
            }
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('contract.index'), { ...queryFilters(filters), per_page: perPage, sort: field, direction }, {
            preserveState: false,
            replace: true
        });
    };

    const clearFilters = () => {
        setActiveTab('');
        setFilters({
            subject: '',
            description: '',
            type_id: '',
            status: '',
            user_id: '',
            date_range: '',
        });
        router.get(route('contract.index'), { per_page: perPage });
    };

    const openModal = (mode: 'add' | 'edit', data: Contract | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    const getProgressPercent = (start: string, end: string) => {
        if (!start || !end) return 0;
        const s = new Date(start).getTime();
        const e = new Date(end).getTime();
        const now = Date.now();
        if (now <= s) return 0;
        if (now >= e) return 100;
        return Math.round(((now - s) / (e - s)) * 100);
    };

    const getTotalDays = (start: string, end: string) => {
        if (!start || !end) return null;
        const diff = new Date(end).getTime() - new Date(start).getTime();
        return Math.round(diff / (1000 * 60 * 60 * 24));
    };

    const getProgressColor = (status: any) => {
        const s = status?.toString().toLowerCase();
        if (s === 'accepted' || s === 'active') return 'bg-green-500';
        if (s === 'pending' || s === 'draft') return 'bg-yellow-400';
        if (s === 'declined') return 'bg-red-500';
        if (s === 'closed') return 'bg-slate-400';
        return 'bg-blue-500';
    };

    const getUserInitial = (name: string) => name ? name.charAt(0).toUpperCase() : '?';

    const avatarColors = ['bg-yellow-400', 'bg-teal-500', 'bg-blue-500', 'bg-orange-400', 'bg-green-500', 'bg-purple-500', 'bg-pink-500', 'bg-red-400'];
    const getAvatarColor = (name: string) => {
        if (!name) return avatarColors[0];
        return avatarColors[name.charCodeAt(0) % avatarColors.length];
    };

    const tableColumns = [
        {
            key: 'contract_number',
            header: t('Contract'),
            sortable: false,
            render: (value: any, contract: Contract) => (
                <div className="flex items-center gap-3">
                    <div className="p-2 bg-primary/10 rounded-lg flex-shrink-0">
                        <FileSignature className="h-6 w-6 text-primary" />
                    </div>
                    <div>
                        <div className="flex items-center gap-2">
                            {auth.user?.permissions?.includes('view-contracts') ? (
                                <span className="text-primary hover:text-primary/80 dark:text-primary dark:hover:text-primary/80 cursor-pointer font-medium text-sm" onClick={() => router.get(route('contract.show', contract.id))}>{contract.contract_number || '-'}</span>
                            ) : (
                                <span className="font-medium text-sm dark:text-gray-100">{contract.contract_number || '-'}</span>
                            )}
                            {contract.renewals && contract.renewals.length > 0 && (
                                <span className="inline-block px-1.5 rounded text-[10px] font-semibold bg-primary text-white dark:bg-primary/80 dark:text-white">{t('Renewed')}</span>
                            )}
                        </div>
                        <p className="text-sm text-gray-700 dark:text-gray-300 capitalize">{contract.subject}</p>
                        <p className="text-xs text-gray-400 dark:text-gray-500 capitalize">{contract.contract_type?.name || '-'}</p>
                    </div>
                </div>
            )
        },
        {
            key: 'user.name',
            header: t('Assigned User'),
            sortable: false,
            render: (value: any, row: any) => (
                <div className="flex items-center gap-2">
                    <div className={`h-7 w-7 rounded-full flex items-center justify-center text-white text-xs font-semibold flex-shrink-0 overflow-hidden ${getAvatarColor(row.user?.name || '')}`}>
                        {row.user?.avatar
                            ? <img src={getImagePath(row.user.avatar)} alt={row.user.name} className="h-full w-full object-cover" />
                            : getUserInitial(row.user?.name || '')
                        }
                    </div>
                    <span className="text-sm capitalize">{row.user?.name || '-'}</span>
                </div>
            )
        },
        {
            key: 'status',
            header: t('Status'),
            sortable: false,
            render: (value: string, contract: Contract) => {
                const displayValue = getContractStatusText(value, t);
                const colorClass = getContractStatusColor(value);
                const dotColor = (() => {
                    const s = value?.toString().toLowerCase();
                    if (s === 'accepted' || s === 'active') return 'bg-green-500';
                    if (s === 'pending' || s === 'draft') return 'bg-yellow-400';
                    if (s === 'declined') return 'bg-red-500';
                    if (s === 'closed') return 'bg-slate-400';
                    return 'bg-blue-500';
                })();

                const badge = (
                    <span className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium ${colorClass}`}>
                        <span className={`h-1.5 w-1.5 rounded-full ${dotColor}`} />
                        {displayValue}
                        {auth.user?.permissions?.includes('edit-contracts') && <ChevronDown className="h-4 w-4 opacity-60" />}
                    </span>
                );

                if (auth.user?.permissions?.includes('edit-contracts')) {
                    return (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <button className="cursor-pointer">{badge}</button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent>
                                <DropdownMenuItem onClick={() => updateStatus(contract.id, 'pending')}>{t('Pending')}</DropdownMenuItem>
                                <DropdownMenuItem onClick={() => updateStatus(contract.id, 'accepted')}>{t('Accepted')}</DropdownMenuItem>
                                <DropdownMenuItem onClick={() => updateStatus(contract.id, 'declined')}>{t('Declined')}</DropdownMenuItem>
                                <DropdownMenuItem onClick={() => updateStatus(contract.id, 'closed')}>{t('Closed')}</DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    );
                }
                return badge;
            }
        },
        {
            key: 'start_date',
            header: t('Duration'),
            sortable: false,
            render: (value: string, contract: Contract) => {
                const progress = getProgressPercent(contract.start_date || '', contract.end_date || '');
                const totalDays = getTotalDays(contract.start_date || '', contract.end_date || '');
                const progressColor = getProgressColor(contract.status);
                return (
                    <div className="w-[220px]">
                        <div className="flex items-start justify-between gap-2 mb-2">
                            <div>
                                <p className="font-medium text-xs dark:text-gray-200">{contract.start_date ? formatDate(contract.start_date) : '-'}</p>
                                <p className="text-xs text-gray-400 dark:text-gray-500">{t('Start Date')}</p>
                            </div>
                            {totalDays !== null && (
                                <div className="text-center">
                                    <p className="font-medium text-xs dark:text-gray-200">{totalDays} {t('Days')}</p>
                                    <p className="text-xs text-gray-400 dark:text-gray-500">{t('Total Duration')}</p>
                                </div>
                            )}
                            <div className="text-right">
                                <p className="font-medium text-xs dark:text-gray-200">{contract.end_date ? formatDate(contract.end_date) : '-'}</p>
                                <p className="text-xs text-gray-400 dark:text-gray-500">{t('End Date')}</p>
                            </div>
                        </div>
                        <div className="flex items-center gap-2">
                            <div className="flex-1 h-1.5 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden">
                                <div className={`h-full rounded-full ${progressColor}`} style={{ width: `${progress}%` }} />
                            </div>
                            <span className="text-xs text-gray-500 dark:text-gray-400 flex-shrink-0">{progress}%</span>
                        </div>
                    </div>
                );
            }
        },
        {
            key: 'value',
            header: t('Value'),
            sortable: false,
            render: (value: number) => value ? formatCurrency(value) : '-'
        },
        ...(auth.user?.permissions?.some((p: string) => ['view-contracts', 'edit-contracts', 'delete-contracts', 'duplicate-contracts', 'preview-contracts'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, contract: Contract) => (
                <div className="flex items-center gap-1">
                    <TooltipProvider>
                        {usePageButtons('contractActionBtn', contract).map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        <DuplicateButton contract={contract} />
                        {auth.user?.permissions?.includes('preview-contracts') && (
                            <Tooltip >
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => router.get(route('contract.preview', contract.id))} className="h-8 w-8 p-0 text-purple-600 dark:text-purple-300 hover:text-purple-700 dark:hover:text-purple-300">
                                        <FileText className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Preview')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('view-contracts') && (
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => router.get(route('contract.show', contract.id))} className="h-8 w-8 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                        <Eye className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('View')}</p></TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('edit-contracts') && (
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openModal('edit', contract)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                        <EditIcon className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('delete-contracts') && (
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openDeleteDialog(contract.id)}
                                        className="h-8 w-8 p-0 text-destructive hover:text-destructive"
                                    >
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

    const { stats } = usePage<ContractsIndexProps>().props;

    const statCards = [
        { label: t('Total Contracts'), value: stats?.total ?? 0, filterKey: 'total', icon: FileSignature, iconClass: 'text-blue-500 bg-blue-50 dark:bg-blue-900/30', activeBorder: 'border-blue-500 ring-1 ring-blue-500' },
        { label: t('Pending'), value: stats?.pending ?? 0, filterKey: 'pending', icon: Clock, iconClass: 'text-yellow-500 bg-yellow-50 dark:bg-yellow-900/30', activeBorder: 'border-yellow-500 ring-1 ring-yellow-500' },
        { label: t('Accepted'), value: stats?.accepted ?? 0, filterKey: 'accepted', icon: CheckCircle2, iconClass: 'text-green-500 bg-green-50 dark:bg-green-900/30', activeBorder: 'border-green-500 ring-1 ring-green-500' },
        { label: t('Closed'), value: stats?.closed ?? 0, filterKey: 'closed', icon: FolderClosed, iconClass: 'text-slate-500 bg-slate-50 dark:bg-slate-700/50', activeBorder: 'border-slate-500 ring-1 ring-slate-500' },
        { label: t('Declined'), value: stats?.declined ?? 0, filterKey: 'declined', icon: XCircle, iconClass: 'text-red-500 bg-red-50 dark:bg-red-900/30', activeBorder: 'border-red-500 ring-1 ring-red-500' },
        { label: t('Expiring Soon'), value: stats?.expiring_soon   ?? 0, filterKey: 'expiring_soon', sub: t(' Within 30 days'), icon: AlarmClock, iconClass: 'text-orange-500 bg-orange-50 dark:bg-orange-900/30', activeBorder: 'border-orange-500 ring-1 ring-orange-500' },
    ];

    const handleCardFilter = (filterKey: string) => {
        setActiveTab(filterKey);
        const isExpiringSoon = filterKey === 'expiring_soon';
        const isTotal = filterKey === 'total';
        const newFilters = { ...filters, status: (isExpiringSoon || isTotal) ? '' : filterKey };
        setFilters(newFilters);
        const params = { ...queryFilters(newFilters, filterKey), per_page: perPage, sort: sortField, direction: sortDirection };
        router.get(route('contract.index'), params, {
            preserveState: false,
            replace: true
        });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Contract') }
            ]}
            pageTitle={t('Manage Contracts')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>
                        {googleDriveButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {oneDriveButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {dropboxButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {pageButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                         <TooltipProvider>
                        <Tooltip delayDuration={100}>
                            <TooltipTrigger asChild>
                                <Button variant="ghost" size="sm" className="h-9 w-9 p-0 text-blue-500 dark:text-blue-300 bg-blue-50 dark:bg-blue-950/40 hover:bg-blue-100 dark:hover:bg-blue-900/40 hover:text-blue-600 dark:hover:text-blue-300">
                                    <Info className="h-4 w-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent side="bottom" align="end" className="max-w-60 bg-blue-50 dark:bg-blue-950 border border-blue-200 dark:border-blue-800">
                                <div className="flex items-start gap-2 p-1">
                                    <Info className="h-4 w-4 text-blue-500 dark:text-blue-400 flex-shrink-0 mt-0.5" />
                                    <p className="text-xs text-blue-700 dark:text-blue-300 leading-relaxed">
                                        {t('The percentage(%) shows how much of the contract duration has been completed and updates automatically based on the Start Date and End Date.')}
                                    </p>
                                </div>
                            </TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                        {auth.user?.permissions?.includes('create-contracts') && (
                            <Tooltip >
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
            <Head title={t('Contracts')} />

            {/* Stat Cards */}
            <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-3 xl:grid-cols-6 gap-3 mb-4">
                {statCards.map((card) => {
                    const Icon = card.icon;
                    const isActive = activeTab === card.filterKey;
                    return (
                        <button
                            key={card.label}
                            type="button"
                            onClick={() => handleCardFilter(card.filterKey)}
                            className={`rounded-xl border bg-white dark:bg-gray-800 dark:border-gray-700 px-3 py-2 text-left transition-all hover:shadow-md flex items-center gap-3 ${
                                isActive ? `${card.activeBorder} border-transparent` : 'hover:border-gray-300 dark:hover:border-gray-500'
                            }`}
                        >
                            <span className={`h-10 w-10 rounded-xl flex items-center justify-center flex-shrink-0 ${card.iconClass}`}>
                                <Icon className="h-5 w-5" />
                            </span>
                            <div className="min-w-0">
                                <p className="text-xs font-medium text-gray-500 dark:text-gray-400 truncate">{card.label}</p>
                                <p><span className="text-md font-bold text-gray-900 dark:text-gray-100 leading-tight">{card.value}</span>
                                {card.sub && <span className="text-[10px] text-gray-500 dark:text-gray-400 truncate ml-1">{card.sub}</span>}</p>
                            </div>
                        </button>
                    );
                })}
            </div>

            {/* Main Content Card */}
            <Card className="shadow-sm">
                {/* Search & Controls Header */}
                <CardContent className="p-4 border-b bg-gray-50/50 dark:bg-gray-800/50">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex-1 min-w-[200px] max-w-md">
                            <SearchInput
                                value={filters.subject}
                                onChange={(value) => setFilters({ ...filters, subject: value })}
                                onSearch={handleFilter}
                                placeholder={t('Search Contract Number & Subject...')}
                            />
                        </div>
                        <div className="flex items-center gap-2 flex-shrink-0">
                            <PerPageSelector
                                routeName="contract.index"
                                filters={queryFilters(filters)}
                            />
                            <div className="relative">
                                <FilterButton
                                    showFilters={showFilters}
                                    onToggle={() => setShowFilters(!showFilters)}
                                />
                                {(() => {
                                    const activeFilters = [filters.type_id, filters.user_id, filters.date_range].filter(f => f !== '' && f !== null && f !== undefined).length;
                                    return activeFilters > 0 && (
                                        <span className="absolute -top-2 -right-2 bg-primary text-primary-foreground text-xs rounded-full h-5 w-5 flex items-center justify-center font-medium">
                                            {activeFilters}
                                        </span>
                                    );
                                })()}
                            </div>
                        </div>
                    </div>
                </CardContent>

                {/* Advanced Filters */}
                {showFilters && (
                    <CardContent className="p-6 bg-blue-50/30 dark:bg-blue-900/10 border-b">
                        <div className="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-5 gap-4">
                            {(auth.user?.permissions?.includes('manage-contract-types')) && (

                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Type')}</label>
                                    <Select value={filters.type_id} onValueChange={(value) => setFilters({ ...filters, type_id: value })}>
                                        <SelectTrigger>
                                            <SelectValue placeholder={t('Filter by Type')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {contracttypes?.map((item: any) => (
                                                <SelectItem key={item.id} value={item.id.toString()}>
                                                    {item.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('User')}</label>
                                <Select value={filters.user_id} onValueChange={(value) => setFilters({ ...filters, user_id: value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by User')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {users?.map((item: any) => (
                                            <SelectItem key={item.id} value={item.id.toString()}>
                                                {item.name}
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

                            <div className="flex items-end gap-2">
                                <Button onClick={handleFilter} size="sm">{t('Apply')}</Button>
                                <Button variant="outline" onClick={clearFilters} size="sm">{t('Clear')}</Button>
                            </div>
                        </div>
                    </CardContent>
                )}

                {/* Table Content */}
                <CardContent className="p-0">
                    <div className="overflow-auto max-h-[60vh] scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 w-full">
                        <table className="w-full min-w-[700px] text-sm">
                            <thead className="sticky top-0 z-10 bg-gray-100 dark:bg-gray-800">
                                <tr>
                                    {tableColumns.map((col) => (
                                        <th
                                            key={col.key}
                                            className={`px-4 py-3 text-left font-bold text-gray-700 dark:text-gray-200 whitespace-nowrap ${
                                                col.sortable ? 'cursor-pointer select-none' : ''
                                            }`}
                                            onClick={() => col.sortable && handleSort(col.key)}
                                        >
                                            <div className="flex items-center gap-1">
                                                {col.header}
                                                {col.sortable && (
                                                    sortField === col.key
                                                        ? <span>{sortDirection === 'asc' ? '↑' : '↓'}</span>
                                                        : <ChevronDown className="h-3 w-3 opacity-40" />
                                                )}
                                            </div>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                                {(contracts?.data || []).length > 0 ? (
                                    (contracts?.data || []).map((row, index) => (
                                        <tr key={(row as any).id || index} className="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition-colors">
                                            {tableColumns.map((col) => (
                                                <td key={col.key} className="px-4 py-3 align-middle">
                                                    {col.render
                                                        ? col.render((row as any)[col.key], row, index)
                                                        : (row as any)[col.key] || '-'
                                                    }
                                                </td>
                                            ))}
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td colSpan={tableColumns.length} className="h-24 text-center">
                                            <NoRecordsFound
                                                icon={FileSignature}
                                                title={t('No Contracts found')}
                                                description={t('Get started by creating your first Contract.')}
                                                hasFilters={!!(filters.subject || filters.description || filters.type_id || filters.status || filters.user_id || filters.date_range || activeTab === 'expiring_soon')}
                                                onClearFilters={clearFilters}
                                                createPermission="create-contracts"
                                                onCreateClick={() => openModal('add')}
                                                createButtonText={t('Create Contract')}
                                                className="h-auto"
                                            />
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </CardContent>

                {/* Pagination Footer */}
                <CardContent className="px-4 py-2 border-t bg-gray-50/30 dark:bg-gray-800/30">
                    <Pagination
                        data={contracts || { data: [], links: [], meta: {} }}
                        routeName="contract.index"
                        filters={{ ...queryFilters(filters), per_page: perPage }}
                    />
                </CardContent>
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <EditContract
                        contract={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Contract')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
