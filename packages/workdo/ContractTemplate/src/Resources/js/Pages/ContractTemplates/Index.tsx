import { useState, useEffect } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from "@/components/ui/card";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit as EditIcon, Trash2, Eye, FileSignature, FileText, Copy, Replace, CheckCircle2, Archive, Folder, File, CheckCircle, MoreVertical, MoreHorizontal, RotateCcw } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import NoRecordsFound from '@/components/no-records-found';
import { formatDate, formatCurrency } from '@/utils/helpers';
import Create from './Create';
import Edit from './Edit';
import DuplicateModal from './components/DuplicateModal';
import { TemplateDocumentPreview } from './components/TemplateDocumentPreview';

const getContractStatusColor = (status: any) => {
    const statusValue = status?.toString().toLowerCase();
    switch (statusValue) {
        case 'pending':
        case 'draft':
            return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300';
        case 'accepted':
        case 'active':
            return 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300';
        case 'declined':
            return 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300';
        case 'closed':
        case 'archived':
            return 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-300';
        default:
            return 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300';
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
            return t('Draft');
    }
};


interface ContractTemplate {
    id: number;
    subject: string;
    template_number: string;
    contract_type: {
        id: number;
        name: string;
    };
    user: {
        id: number;
        name: string;
    };
    value: number;
    start_date: string;
    end_date: string;
    status: string;
    created_at: string;
    updated_at: string;
}

interface ContractTemplateFilters {
    subject: string;
    type_id: string;
    status: string;
}

interface ContractTemplateModalState {
    isOpen: boolean;
    mode: string;
    data: ContractTemplate | null;
}

export default function Index() {
    const { t } = useTranslation();
    const { templates, auth, users, contractTypes, statistics } = usePage().props as any;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<ContractTemplateFilters>({
        subject: urlParams.get('subject') || '',
        type_id: urlParams.get('type_id') || '',
        status: urlParams.get('status') || '',
    });

    const [perPage] = useState(urlParams.get('per_page') || '9');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [modalState, setModalState] = useState<ContractTemplateModalState>({
        isOpen: false,
        mode: '',
        data: null
    });
    const [showActionModal, setShowActionModal] = useState(false);
    const [actionTemplate, setActionTemplate] = useState<ContractTemplate | null>(null);
    const [actionType, setActionType] = useState<'duplicate' | 'convert'>('duplicate');

    const [activeTab, setActiveTab] = useState<string>(urlParams.get('tab') || 'all');

    // Prevent horizontal scroll on mobile when dropdown opens
    useEffect(() => {
        const preventHorizontalScroll = () => {
            const body = document.body;
            const html = document.documentElement;

            // Check if any dropdown is open
            const hasOpenDropdown = document.querySelector('[data-state="open"][data-radix-dropdown-menu-content]');

            if (hasOpenDropdown) {
                // Temporarily prevent horizontal overflow
                body.style.overflowX = 'hidden';
                html.style.overflowX = 'hidden';
            } else {
                // Restore normal overflow
                body.style.overflowX = '';
                html.style.overflowX = '';
            }
        };

        // Use MutationObserver to detect dropdown state changes
        const observer = new MutationObserver(preventHorizontalScroll);
        observer.observe(document.body, {
            subtree: true,
            attributes: true,
            attributeFilter: ['data-state']
        });

        return () => {
            observer.disconnect();
            // Cleanup on unmount
            document.body.style.overflowX = '';
            document.documentElement.style.overflowX = '';
        };
    }, []);

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'contract-templates.destroy',
        defaultMessage: t('Are you sure you want to delete this contract template?')
    });

    const handleFilter = () => {
        router.get(route('contract-templates.index'), { ...filters, per_page: perPage, sort: sortField, direction: sortDirection, tab: activeTab }, {
            preserveState: true,
            replace: true
        });
    };

    const handleTabChange = (tab: string) => {
        setActiveTab(tab);
        const newFilters = { ...filters, status: tab === 'all' ? '' : tab };
        setFilters(newFilters);
        router.get(route('contract-templates.index'), { ...newFilters, per_page: perPage, sort: sortField, direction: sortDirection, tab }, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('contract-templates.index'), { ...filters, per_page: perPage, sort: field, direction, tab: activeTab }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({
            subject: '',
            type_id: '',
            status: '',
        });
        setActiveTab('all');
        router.get(route('contract-templates.index'), { per_page: perPage, tab: 'all' });
    };


    const openModal = (mode: 'add' | 'edit', data: ContractTemplate | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Contract'), url: route('contract.index') },
                { label: t('Contract Templates') }
            ]}
            pageTitle={t('Manage Contract Templates')}
            pageActions={
                <TooltipProvider>
                    {auth.user?.permissions?.includes('create-contract-templates') && (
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
                    )}
                </TooltipProvider>
            }
        >
            <Head title={t('Contract Templates')} />

            <Card className="shadow-sm dropdown-mobile-fix">
                {/* Search and Controls */}
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-white/5">
                    <div className="flex flex-col gap-3 sm:gap-4 xl:flex-row xl:items-center">
                        <div className="flex min-w-0 flex-1 flex-col gap-2 xl:flex-row xl:items-center xl:gap-3">
                            <div className="min-w-0 xl:flex-1">
                                <SearchInput
                                    value={filters.subject}
                                    onChange={(value) => setFilters({ ...filters, subject: value })}
                                    onSearch={handleFilter}
                                    placeholder={t('Search Contract Templates...')}
                                    className="w-full"
                                />
                            </div>
                            {/* Tab Navigation */}
                            <div className="flex min-w-0 items-center gap-1 overflow-x-auto pb-1 xl:pb-0">
                                <button
                                    onClick={() => handleTabChange('all')}
                                    className={`flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 transition-colors text-sm whitespace-nowrap ${activeTab === 'all' ? 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300 font-medium' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'}`}
                                >
                                    <Folder className="h-3.5 w-3.5" />
                                    {t('All')}
                                    <span className={`px-1.5 py-0.5 rounded-full text-xs font-semibold ${activeTab === 'all' ? 'bg-blue-600 text-white' : 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300'}`}>{statistics?.total_templates || 0}</span>
                                </button>
                                <button
                                    onClick={() => handleTabChange('draft')}
                                    className={`flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 transition-colors text-sm whitespace-nowrap ${activeTab === 'draft' ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300 font-medium' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'}`}
                                >
                                    <File className="h-3.5 w-3.5" />
                                    {t('Draft')}
                                    <span className={`px-1.5 py-0.5 rounded-full text-xs font-semibold ${activeTab === 'draft' ? 'bg-yellow-500 text-white' : 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300'}`}>{statistics?.draft_templates || 0}</span>
                                </button>
                                <button
                                    onClick={() => handleTabChange('active')}
                                    className={`flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 transition-colors text-sm whitespace-nowrap ${activeTab === 'active' ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300 font-medium' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'}`}
                                >
                                    <CheckCircle className="h-3.5 w-3.5" />
                                    {t('Active')}
                                    <span className={`px-1.5 py-0.5 rounded-full text-xs font-semibold ${activeTab === 'active' ? 'bg-green-600 text-white' : 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300'}`}>{statistics?.active_templates || 0}</span>
                                </button>
                                <button
                                    onClick={() => handleTabChange('archived')}
                                    className={`flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 transition-colors text-sm whitespace-nowrap ${activeTab === 'archived' ? 'bg-gray-200 text-gray-800 dark:bg-gray-700 dark:text-gray-300 font-medium' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'}`}
                                >
                                    <Archive className="h-3.5 w-3.5" />
                                    {t('Archived')}
                                    <span className={`px-1.5 py-0.5 rounded-full text-xs font-semibold ${activeTab === 'archived' ? 'bg-gray-600 text-white' : 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300'}`}>{statistics?.archived_templates || 0}</span>
                                </button>
                            </div>
                        </div>
                        <div className="flex flex-shrink-0 flex-wrap items-center gap-2">
                                <PerPageSelector
                                    routeName="contract-templates.index"
                                    filters={{ ...filters, tab: activeTab }}
                                    defaultValue="9"
                                    options={[
                                        { value: '9', label: t('9 per page') },
                                        { value: '18', label: t('18 per page') },
                                        { value: '27', label: t('27 per page') },
                                        { value: '36', label: t('36 per page') },
                                    ]}
                                />
                                <Select
                                    value={filters.type_id || 'all'}
                                    onValueChange={(value) => {
                                        const newFilters = { ...filters, type_id: value === 'all' ? '' : value };
                                        setFilters(newFilters);
                                        router.get(route('contract-templates.index'), { ...newFilters, per_page: perPage, sort: sortField, direction: sortDirection, tab: activeTab }, { preserveState: true, replace: true });
                                    }}
                                >
                                    <SelectTrigger className="h-9 w-full sm:w-48">
                                        <SelectValue placeholder={t('Filter by Type')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Types')}</SelectItem>
                                        {contractTypes && typeof contractTypes === 'object' && Object.entries(contractTypes).map(([id, name]) => (
                                            <SelectItem key={id} value={id.toString()}>{String(name)}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {(filters.type_id ) && (
                                    <Tooltip delayDuration={0}>
                                        <TooltipTrigger asChild>
                                            <Button variant="outline" size="sm" className="h-9" onClick={clearFilters}>
                                                <RotateCcw className="h-4 w-4" />
                                            </Button>
                                        </TooltipTrigger>
                                        <TooltipContent>
                                            <p>{t('Reset Filters')}</p>
                                        </TooltipContent>
                                    </Tooltip>
                                )}
                            </div>
                    </div>
                </CardContent>


                {/* Grid Content */}
                <CardContent className="p-3 sm:p-4 md:p-5 lg:p-6">
                        {templates?.data?.length > 0 ? (
                            <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-3 sm:gap-4">
                                {templates?.data?.map((template: ContractTemplate) => (
                                    <div key={template.id} className="w-full min-w-0">
                                        <Card className="group hover:shadow-lg transition-all duration-200 bg-white dark:bg-gray-800 h-full w-full">
                                            <div className="flex h-full min-w-0">
                                                {/* Left: Document Preview */}
                                                <div
                                                    className={`relative w-24 sm:w-28 xl:w-32 flex-shrink-0 ms-1.5 sm:ms-2 mt-1.5 sm:mt-2 mb-1.5 sm:mb-2 flex items-center justify-center group/thumbnail ${auth.user?.permissions?.includes('preview-contract-templates') ? 'cursor-pointer' : ''}`}
                                                    onClick={() => auth.user?.permissions?.includes('preview-contract-templates') && router.visit(route('contract-templates.preview', template.id))}
                                                >
                                                    <TemplateDocumentPreview
                                                        template={template}
                                                        t={t}
                                                        size="thumbnail"
                                                    />
                                                </div>

                                                {/* Right: Content */}
                                                <div className="flex-1 p-2 sm:p-2.5 xl:p-3 flex flex-col min-w-0">
                                                    {/* Status and Actions Row */}
                                                    <div className="flex items-center justify-between mb-1.5 sm:mb-2">
                                                        <span className={`inline-block px-1.5 sm:px-2 py-0.5 rounded-full text-xs font-medium ${getContractStatusColor(template.status)}`}>
                                                            {getContractStatusText(template.status, t)}
                                                        </span>
                                                        <DropdownMenu modal={false}>
                                                            <DropdownMenuTrigger asChild>
                                                                <Button variant="ghost" size="sm" className="h-6 w-6 p-0 hover:bg-gray-100 dark:hover:bg-gray-700 rounded flex-shrink-0">
                                                                    <MoreHorizontal className="h-4 w-4" />
                                                                </Button>
                                                            </DropdownMenuTrigger>
                                                            <DropdownMenuContent
                                                                align="end"
                                                                side="bottom"
                                                                sideOffset={4}
                                                                className="w-32 sm:w-36 md:w-40 z-[9999] min-w-0 max-w-[calc(100vw-32px)] sm:max-w-[85vw]"
                                                                avoidCollisions={true}
                                                                collisionPadding={16}
                                                                onOpenAutoFocus={(e) => e.preventDefault()}
                                                            >
                                                                {auth.user?.permissions?.includes('duplicate-contract-templates') && (
                                                                    <DropdownMenuItem onClick={() => {
                                                                        setActionTemplate(template);
                                                                        setActionType('duplicate');
                                                                        setShowActionModal(true);
                                                                    }}>
                                                                        <Copy className="h-4 w-4 me-2" />
                                                                        {t('Duplicate')}
                                                                    </DropdownMenuItem>
                                                                )}
                                                                {auth.user?.permissions?.includes('preview-contract-templates') && (
                                                                    <DropdownMenuItem onClick={() => router.visit(route('contract-templates.preview', template.id))}>
                                                                        <FileText className="h-4 w-4 me-2" />
                                                                        {t('Preview')}
                                                                    </DropdownMenuItem>
                                                                )}
                                                                {auth.user?.permissions?.includes('view-contract-templates') && (
                                                                    <DropdownMenuItem onClick={() => router.visit(route('contract-templates.show', template.id))}>
                                                                        <Eye className="h-4 w-4 me-2" />
                                                                        {t('View')}
                                                                    </DropdownMenuItem>
                                                                )}
                                                                {auth.user?.permissions?.includes('edit-contract-templates') && (
                                                                    <DropdownMenuItem onClick={() => openModal('edit', template)}>
                                                                        <EditIcon className="h-4 w-4 me-2" />
                                                                        {t('Edit')}
                                                                    </DropdownMenuItem>
                                                                )}
                                                                {auth.user?.permissions?.includes('delete-contract-templates') && (
                                                                    <DropdownMenuItem
                                                                        onClick={() => openDeleteDialog(template.id)}
                                                                        className="text-red-600"
                                                                    >
                                                                        <Trash2 className="h-4 w-4 me-2" />
                                                                        {t('Delete')}
                                                                    </DropdownMenuItem>
                                                                )}
                                                            </DropdownMenuContent>
                                                        </DropdownMenu>
                                                    </div>

                                                    <h3 className="font-semibold text-xs sm:text-sm text-gray-900 dark:text-gray-100 mb-1.5 sm:mb-2 line-clamp-2">{template.subject}</h3>

                                                    <div className="flex items-center gap-1 sm:gap-1.5 text-xs text-primary mb-1.5 sm:mb-2">
                                                        <FileSignature className="h-3 w-3 sm:h-3.5 sm:w-3.5" />
                                                        <span className="font-medium">{template.contract_type?.name || '-'}</span>
                                                    </div>

                                                    <p className="text-xs text-gray-500 dark:text-gray-400 mb-2 sm:mb-3">
                                                        {t('Updated')} {template.updated_at ? (() => {
                                                            const date = new Date(template.updated_at);
                                                            const now = new Date();
                                                            const diffTime = Math.abs(now.getTime() - date.getTime());
                                                            const diffDays = Math.floor(diffTime / (1000 * 60 * 60 * 24));
                                                            const diffHours = Math.floor(diffTime / (1000 * 60 * 60));
                                                            const diffMinutes = Math.floor(diffTime / (1000 * 60));

                                                            if (diffDays === 0) {
                                                                return diffHours === 0 ? diffMinutes === 0 ? t('just now') : `${diffMinutes} ${t('minutes ago')}` : `${diffHours} ${t('hours ago')}`;
                                                            } else if (diffDays === 1) {
                                                                return t('1 day ago');
                                                            } else if (diffDays < 7) {
                                                                return `${diffDays} ${t('days ago')}`;
                                                            } else if (diffDays < 30) {
                                                                const weeks = Math.floor(diffDays / 7);
                                                                return `${weeks} ${weeks === 1 ? t('week ago') : t('weeks ago')}`;
                                                            } else {
                                                                return formatDate(template.updated_at);
                                                            }
                                                        })() : '-'}
                                                    </p>

                                                    {auth.user?.permissions?.includes('convert-template-to-contract') && <Button
                                                        className="w-full bg-primary hover:bg-primary/90 text-white mt-auto h-9 text-sm font-medium rounded  dark:text-black"
                                                        onClick={() => {
                                                            setActionTemplate(template);
                                                            setActionType('convert');
                                                            setShowActionModal(true);
                                                        }}
                                                    >
                                                        {t('Convert to Contract')}
                                                    </Button>}
                                                </div>
                                            </div>
                                        </Card>
                                    </div>
                                ))}


                            </div>
                        ) : (
                            <div className="py-8 sm:py-10 md:py-12">
                                <NoRecordsFound
                                    icon={FileSignature}
                                    title={t('No Contract Templates found')}
                                    description={t('Get started by creating your first Contract Template.')}
                                    hasFilters={!!(filters.subject || filters.type_id || filters.status)}
                                    onClearFilters={clearFilters}
                                    createPermission="create-contract-templates"
                                    onCreateClick={() => openModal('add')}
                                    createButtonText={t('Create Contract Template')}
                                />
                            </div>
                        )}
                </CardContent>

                {/* Pagination */}
                <CardContent className="px-2 sm:px-4 py-2 border-t bg-gray-50/30 dark:bg-gray-800/30 overflow-x-auto">
                    <Pagination
                        data={templates || { data: [], links: [], meta: {} }}
                        routeName="contract-templates.index"
                        filters={{ ...filters, per_page: perPage, tab: activeTab }}
                    />
                </CardContent>
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <Edit
                        template={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Contract Template')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />

            {actionTemplate && (
                <DuplicateModal
                    template={actionTemplate}
                    contractTypes={contractTypes}
                    users={users}
                    actionType={actionType}
                    open={showActionModal}
                    onClose={() => {
                        setShowActionModal(false);
                        setActionTemplate(null);
                    }}
                />
            )}
        </AuthenticatedLayout>
    );
}
