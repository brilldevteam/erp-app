import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { PerPageSelector } from '@/components/ui/per-page-selector';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit as EditIcon, Trash2, Eye, Ticket } from 'lucide-react';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { ListGridToggle } from '@/components/ui/list-grid-toggle';
import Create from './create';
import Edit from './edit';
import NoRecordsFound from '@/components/no-records-found';
import { HelpdeskTicketsIndexProps, HelpdeskTicketFilters, HelpdeskTicketModalState } from './types';

export default function Index() {
    const { t } = useTranslation();
    const { tickets, categories, companies, auth } = usePage<HelpdeskTicketsIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<HelpdeskTicketFilters>({
        title: urlParams.get('title') || '',
        status: urlParams.get('status') || '',
        priority: urlParams.get('priority') || '',
        category_id: urlParams.get('category_id') || '',
        company_id: urlParams.get('company_id') || ''
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [viewMode, setViewMode] = useState<'list' | 'grid'>(urlParams.get('view') as 'list' | 'grid' || 'list');
    const [modalState, setModalState] = useState<HelpdeskTicketModalState>({
        isOpen: false,
        mode: '',
        data: null
    });
    const [showFilters, setShowFilters] = useState(false);

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'helpdesk-tickets.destroy',
        defaultMessage: t('Are you sure you want to delete this ticket?')
    });

    const handleFilter = () => {
        router.get(route('helpdesk-tickets.index'), {...filters, per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode}, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('helpdesk-tickets.index'), {...filters, per_page: perPage, sort: field, direction, view: viewMode}, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({ title: '', status: '', priority: '', category_id: '', company_id: '' });
        router.get(route('helpdesk-tickets.index'), {per_page: perPage, view: viewMode});
    };

    const openModal = (mode: 'add' | 'edit', data: any = null) => {
        setModalState({
            isOpen: true,
            mode,
            data
        });
    };

    const closeModal = () => {
        setModalState({
            isOpen: false,
            mode: '',
            data: null
        });
    };

    const getStatusBadge = (status: string) => {
        const colors = {
            open: 'bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300',
            in_progress: 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300',
            waiting_customer: 'bg-cyan-100 dark:bg-cyan-950/40 text-cyan-800 dark:text-cyan-300',
            waiting_internal: 'bg-purple-100 dark:bg-purple-950/40 text-purple-800 dark:text-purple-300',
            resolved: 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300',
            closed: 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100'
        };
        return (
            <span className={`px-2 py-1 rounded-full text-sm ${colors[status as keyof typeof colors]}`}>
                {t(status.replace('_', ' ').charAt(0).toUpperCase() + status.replace('_', ' ').slice(1))}
            </span>
        );
    };

    const getPriorityBadge = (priority: string) => {
        const colors = {
            low: 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300',
            medium: 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300',
            high: 'bg-orange-100 dark:bg-orange-950/40 text-orange-800 dark:text-orange-300',
            urgent: 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300'
        };
        return (
            <span className={`px-2 py-1 rounded-full text-sm ${colors[priority as keyof typeof colors]}`}>
                {t(priority.charAt(0).toUpperCase() + priority.slice(1))}
            </span>
        );
    };

    const tableColumns = [
        {
            key: 'ticket_id',
            header: t('Ticket ID'),
            sortable: true,
            render: (value: string, ticket: any) =>
                auth.user?.permissions?.includes('view-helpdesk-tickets') ? (
                    <span className="text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300 cursor-pointer" onClick={() => router.get(route('helpdesk-tickets.show', ticket.id))}>#{value}</span>
                ) : (
                    `#${value}`
                )
        },
        {
            key: 'title',
            header: t('Title'),
            sortable: true
        },
        {
            key: 'category',
            header: t('Category'),
            render: (_: any, ticket: any) => (
                ticket.category ? (
                    <div className="flex items-center gap-1.5">
                        {ticket.category.color && (
                            <span 
                                className="w-2 h-2 rounded-full flex-shrink-0" 
                                style={{ backgroundColor: ticket.category.color }}
                            />
                        )}
                        <span>{ticket.category.name}</span>
                    </div>
                ) : '-'
            )
        },
        {
            key: 'priority',
            header: t('Priority'),
            sortable: true,
            render: (value: string) => getPriorityBadge(value)
        },
        {
            key: 'status',
            header: t('Status'),
            sortable: true,
            render: (value: string) => getStatusBadge(value)
        },
        {
            key: 'creator',
            header: t('Requester'),
            render: (_: any, ticket: any) => ticket.requester?.name || t('Unknown (legacy ticket)')
        },
        ...(auth.user?.permissions?.some((p: string) => ['view-helpdesk-tickets', 'edit-helpdesk-tickets', 'delete-helpdesk-tickets'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, ticket: any) => (
                <div className="flex gap-1">
                    <TooltipProvider>
                        {auth.user?.permissions?.includes('view-helpdesk-tickets') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => router.get(route('helpdesk-tickets.show', ticket.id))} className="h-8 w-8 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                        <Eye className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('View')}</p></TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('edit-helpdesk-tickets') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openModal('edit', ticket)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                        <EditIcon className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('delete-helpdesk-tickets') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openDeleteDialog(ticket.id)}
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

    return (
        <AuthenticatedLayout
            breadcrumbs={[{label: t('Helpdesk')}, {label: t('All Tickets')}]}
            pageTitle={t('Manage Tickets')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>
                        {auth.user?.permissions?.includes('create-helpdesk-tickets') && (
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
                </div>
            }
        >
            <Head title={t('Support Tickets')} />

            {/* Main Content Card */}
            <Card className="shadow-sm">
                {/* Search & Controls Header */}
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-white/5">
                    <div className="flex flex-col gap-3 sm:gap-4">
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                            <div className="flex-1 min-w-0">
                                <SearchInput
                                    value={filters.title}
                                    onChange={(value) => setFilters({...filters, title: value})}
                                    onSearch={handleFilter}
                                    placeholder={t('Search tickets...')}
                                    className="w-full"
                                />
                            </div>
                            <div className="flex items-center gap-2 flex-shrink-0">
                                <ListGridToggle
                                    currentView={viewMode}
                                    routeName="helpdesk-tickets.index"
                                    filters={{...filters, per_page: perPage}}
                                />
                                <PerPageSelector
                                    routeName="helpdesk-tickets.index"
                                    filters={{...filters, view: viewMode}}
                                    className="w-28 sm:w-32"
                                />
                                <div className="relative">
                                    <FilterButton
                                        showFilters={showFilters}
                                        onToggle={() => setShowFilters(!showFilters)}
                                    />
                                    {(() => {
                                        const activeFilters = [filters.status, filters.priority, filters.category_id, filters.company_id].filter(Boolean).length;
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

                {/* Advanced Filters */}
                {showFilters && (
                    <CardContent className="p-3 sm:p-4 lg:p-6 bg-blue-50/30 dark:bg-blue-950/40 border-b">
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2">{t('Status')}</label>
                                <Select value={filters.status || undefined} onValueChange={(value) => setFilters({...filters, status: value || ''})}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by status')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="open">{t('Open')}</SelectItem>
                                        <SelectItem value="in_progress">{t('In Progress')}</SelectItem>
                                        <SelectItem value="waiting_customer">{t('Waiting on Customer')}</SelectItem>
                                        <SelectItem value="waiting_internal">{t('Waiting Internally')}</SelectItem>
                                        <SelectItem value="resolved">{t('Resolved')}</SelectItem>
                                        <SelectItem value="closed">{t('Closed')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2">{t('Priority')}</label>
                                <Select value={filters.priority || undefined} onValueChange={(value) => setFilters({...filters, priority: value || ''})}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by priority')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="low">{t('Low')}</SelectItem>
                                        <SelectItem value="medium">{t('Medium')}</SelectItem>
                                        <SelectItem value="high">{t('High')}</SelectItem>
                                        <SelectItem value="urgent">{t('Urgent')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2">{t('Category')}</label>
                                <Select value={filters.category_id || undefined} onValueChange={(value) => setFilters({...filters, category_id: value || ''})}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by category')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {categories?.map((category: any) => (
                                            <SelectItem key={category.id} value={category.id.toString()}>
                                                <div className="flex items-center gap-2">
                                                    {category.color && (
                                                        <span 
                                                            className="w-2 h-2 rounded-full flex-shrink-0" 
                                                            style={{ backgroundColor: category.color }}
                                                        />
                                                    )}
                                                    <span>{category.name}</span>
                                                </div>
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            {auth.user?.type === 'superadmin' && (
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-2">{t('User')}</label>
                                    <Select value={filters.company_id || undefined} onValueChange={(value) => setFilters({...filters, company_id: value || ''})}>
                                        <SelectTrigger>
                                            <SelectValue placeholder={t('Filter by User')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {companies?.map((company: any) => (
                                                <SelectItem key={company.id} value={company.id.toString()}>
                                                    {company.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}
                            <div className="flex flex-col sm:flex-row items-stretch sm:items-end gap-2">
                                <Button onClick={handleFilter} size="sm" className="w-full sm:w-auto">{t('Apply')}</Button>
                                <Button variant="outline" onClick={clearFilters} size="sm" className="w-full sm:w-auto">{t('Clear')}</Button>
                            </div>
                        </div>
                    </CardContent>
                )}

                {/* Table Content */}
                <CardContent className="p-0">
                    {viewMode === 'list' ? (
                        <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none w-full">
                            <div className="min-w-[800px]">
                            <DataTable
                                data={tickets.data}
                                columns={tableColumns}
                                onSort={handleSort}
                                sortKey={sortField}
                                sortDirection={sortDirection as 'asc' | 'desc'}
                                className="rounded-none"
                                emptyState={
                                    <NoRecordsFound
                                        icon={Ticket}
                                        title={t('No tickets found')}
                                        description={t('Get started by creating your first support ticket.')}
                                        hasFilters={!!(filters.title || filters.status || filters.priority || filters.category_id || filters.company_id)}
                                        onClearFilters={clearFilters}
                                        createPermission="create-helpdesk-tickets"
                                        onCreateClick={() => openModal('add')}
                                        createButtonText={t('Create Ticket')}
                                        className="h-auto"
                                    />
                                }
                            />
                            </div>
                        </div>
                    ) : (
                        <div className="overflow-auto max-h-[70vh] p-4">
                            {tickets.data.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5 gap-4">
                                    {tickets.data.map((ticket) => (
                                        <Card key={ticket.id} className="border border-gray-200 dark:border-white/10">
                                            <div className="p-4">
                                                <div className="flex items-center gap-3 mb-3">
                                                    <div className="p-2 bg-primary/10 dark:bg-primary/20 rounded-lg">
                                                        <Ticket className="h-5 w-5 text-primary" />
                                                    </div>
                                                    <div className="flex-1">
                                                        {auth.user?.permissions?.includes('view-helpdesk-tickets') ? (
                                                            <h3 className="text-base text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300 cursor-pointer" onClick={() => router.get(route('helpdesk-tickets.show', ticket.id))}>#{ticket.ticket_id}</h3>
                                                        ) : (
                                                            <h3 className="text-base text-gray-900 dark:text-slate-100">#{ticket.ticket_id}</h3>
                                                        )}
                                                    </div>
                                                </div>

                                                <div className="space-y-3 mb-3">
                                                    <div>
                                                        <p className="text-xs font-medium text-gray-600 dark:text-slate-300 mb-2">{t('Title')}</p>
                                                        <p className="text-xs text-gray-900 dark:text-slate-100 truncate" title={ticket.title}>{ticket.title}</p>
                                                    </div>

                                                    <div className="grid grid-cols-2 gap-2">
                                                        <div>
                                                            <p className="text-xs font-medium text-gray-600 dark:text-slate-300 mb-1">{t('Status')}</p>
                                                            <div className="text-xs">{getStatusBadge(ticket.status)}</div>
                                                        </div>
                                                        <div>
                                                            <p className="text-xs font-medium text-gray-600 dark:text-slate-300 mb-1">{t('Priority')}</p>
                                                            <div className="text-xs">{getPriorityBadge(ticket.priority)}</div>
                                                        </div>
                                                    </div>

                                                    <div className="grid grid-cols-2 gap-2">
                                                        <div>
                                                            <p className="text-xs font-medium text-gray-600 dark:text-slate-300 mb-1">{t('Category')}</p>
                                                            {ticket.category ? (
                                                                <div className="flex items-center gap-1.5">
                                                                    {ticket.category.color && (
                                                                        <span 
                                                                            className="w-2 h-2 rounded-full flex-shrink-0" 
                                                                            style={{ backgroundColor: ticket.category.color }}
                                                                        />
                                                                    )}
                                                                    <p className="text-xs text-gray-900 dark:text-slate-100 truncate">{ticket.category.name}</p>
                                                                </div>
                                                            ) : (
                                                                <p className="text-xs text-gray-900 dark:text-slate-100">-</p>
                                                            )}
                                                        </div>
                                                        <div>
                                                            <p className="text-xs font-medium text-gray-600 dark:text-slate-300 mb-1">{t('Requester')}</p>
                                                            <p className="text-xs text-gray-900 dark:text-slate-100 truncate">{ticket.requester?.name || t('Unknown (legacy ticket)')}</p>
                                                        </div>
                                                    </div>
                                                </div>

                                                <div className="flex items-center justify-end pt-3 border-t border-gray-200 dark:border-gray-700">
                                                    <div className="flex gap-1">
                                                        <TooltipProvider>
                                                            {auth.user?.permissions?.includes('view-helpdesk-tickets') && (
                                                                <Tooltip delayDuration={300}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button variant="ghost" size="sm" onClick={() => router.get(route('helpdesk-tickets.show', ticket.id))} className="h-8 w-8 p-0 text-green-600 dark:text-green-300">
                                                                            <Eye className="h-4 w-4" />
                                                                        </Button>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent>
                                                                        <p>{t('View')}</p>
                                                                    </TooltipContent>
                                                                </Tooltip>
                                                            )}
                                                            {auth.user?.permissions?.includes('edit-helpdesk-tickets') && (
                                                                <Tooltip delayDuration={300}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button variant="ghost" size="sm" onClick={() => openModal('edit', ticket)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300">
                                                                            <EditIcon className="h-4 w-4" />
                                                                        </Button>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent>
                                                                        <p>{t('Edit')}</p>
                                                                    </TooltipContent>
                                                                </Tooltip>
                                                            )}
                                                            {auth.user?.permissions?.includes('delete-helpdesk-tickets') && (
                                                                <Tooltip delayDuration={300}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button
                                                                            variant="ghost"
                                                                            size="sm"
                                                                            onClick={() => openDeleteDialog(ticket.id)}
                                                                            className="h-8 w-8 p-0 text-red-600 dark:text-red-300"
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
                                                </div>
                                            </div>
                                        </Card>
                                    ))}
                                </div>
                            ) : (
                                <NoRecordsFound
                                    icon={Ticket}
                                    title={t('No tickets found')}
                                    description={t('Get started by creating your first support ticket.')}
                                    hasFilters={!!(filters.title || filters.status || filters.priority || filters.category_id || filters.company_id)}
                                    onClearFilters={clearFilters}
                                    createPermission="create-helpdesk-tickets"
                                    onCreateClick={() => openModal('add')}
                                    createButtonText={t('Create Ticket')}
                                />
                            )}
                        </div>
                    )}
                </CardContent>

                {/* Pagination Footer */}
                <CardContent className="px-2 sm:px-4 py-2 border-t bg-gray-50/30 dark:bg-white/5 overflow-x-auto">
                    <Pagination
                        data={tickets}
                        routeName="helpdesk-tickets.index"
                        filters={{...filters, per_page: perPage, view: viewMode}}
                    />
                </CardContent>
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <Edit
                        ticket={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Ticket')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
