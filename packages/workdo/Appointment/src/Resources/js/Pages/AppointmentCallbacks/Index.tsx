import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Dialog } from '@/components/ui/dialog';
import View from './View';
import { Trash2, CalendarDays, Eye } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { ListGridToggle } from '@/components/ui/list-grid-toggle';
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import NoRecordsFound from '@/components/no-records-found';
import { formatDate, formatTime } from '@/utils/helpers';
import { AppointmentCallback, CallbacksIndexProps } from './types';
import { SCHEDULE_STATUS_CONFIG } from '../../components/scheduleStatus';

export default function Index() {
    const { t } = useTranslation();
    const { callbacks, appointmentForms, users, auth } = usePage<CallbacksIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const perPage = urlParams.get('per_page') || '10';
    const sortField = urlParams.get('sort') || '';
    const sortDirection = urlParams.get('direction') || 'asc';
    const viewMode = (urlParams.get('view') as 'list' | 'grid') || 'list';

    const [filters, setFilters] = useState({
        name: urlParams.get('name') || '',
        status: urlParams.get('status') || '',
        appointment_id: urlParams.get('appointment_id') || '',
        date_range: (() => {
            const from = urlParams.get('date_from');
            const to = urlParams.get('date_to');
            return from && to ? `${from} - ${to}` : '';
        })(),
    });

    const [showFilters, setShowFilters] = useState(
        !!(urlParams.get('status') || urlParams.get('date_from') || urlParams.get('date_to') || urlParams.get('appointment_id'))
    );
    const [selectedCallback, setSelectedCallback] = useState<AppointmentCallback | null>(null);
    const [showDetailModal, setShowDetailModal] = useState(false);

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'appointment.callbacks.destroy',
        defaultMessage: t('Are you sure you want to delete this callback?'),
    });

    const buildParams = (extra: Record<string, string> = {}) => {
        const params: Record<string, string> = {
            name: filters.name,
            status: filters.status,
            appointment_id: filters.appointment_id,
            per_page: perPage,
            sort: sortField,
            direction: sortDirection,
            view: viewMode,
        };
        if (filters.date_range) {
            const parts = filters.date_range.split(' - ');
            const from = parts[0]?.trim();
            const to = parts[1]?.trim();
            if (from) params.date_from = from;
            if (to) params.date_to = to;
        }
        return { ...params, ...extra };
    };

    const navigate = (extra: Record<string, string> = {}) => {
        router.get(route('appointment.callbacks.index'), buildParams(extra), { preserveState: true, replace: true });
    };

    const handleSort = (field: string) => {
        const dir = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        navigate({ sort: field, direction: dir });
    };

    const clearFilters = () => {
        setFilters({ name: '', status: '', appointment_id: '', date_range: '' });
        router.get(route('appointment.callbacks.index'), { per_page: perPage, view: viewMode, sort: sortField, direction: sortDirection });
    };

    const getStatusBadge = (status: string) => {
        const cfg = SCHEDULE_STATUS_CONFIG[status] ?? { label: status, cls: 'bg-muted text-muted-foreground' };
        return (
            <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium ${cfg.cls}`}>
                {t(cfg.label)}
            </span>
        );
    };

    const openView = (callback: AppointmentCallback) => {
        setSelectedCallback(callback);
        setShowDetailModal(true);
    };

    const canView = !!auth.user?.permissions?.includes('view-appointment-callbacks');
    const canDelete = !!auth.user?.permissions?.includes('delete-appointment-callbacks');
    const hasActions = canView || canDelete;
    const activeFilterCount = [filters.status, filters.appointment_id, filters.date_range].filter(Boolean).length;
    const hasFilters = !!(filters.name || filters.status || filters.appointment_id || filters.date_range);

    const tableColumns = [
        {
            key: 'unique_code',
            header: t('Unique Code'),
            sortable: false,
            render: (value: string, cb: AppointmentCallback) =>
                canView ? (
                    <span className="font-mono text-xs text-blue-600 dark:text-blue-400 cursor-pointer" onClick={() => openView(cb)}>
                        {value || '-'}
                    </span>
                ) : (
                    <span className="font-mono text-xs text-muted-foreground">{value || '-'}</span>
                ),
        },
        {
            key: 'schedule.name',
            header: t('Customer'),
            sortable: false,
            render: (_: any, cb: AppointmentCallback) => (
                <div>
                    <p className="text-sm font-medium">{cb.schedule?.name || '-'}</p>
                    <p className="text-xs text-muted-foreground">{cb.schedule?.email}</p>
                    {cb.schedule?.phone && <p className="text-xs text-muted-foreground">{cb.schedule.phone}</p>}
                </div>
            ),
        },
        {
            key: 'appointment.appointment_name',
            header: t('Appointment'),
            sortable: false,
            render: (_: any, cb: AppointmentCallback) => (
                <span className="text-sm">{cb.appointment?.appointment_name || '-'}</span>
            ),
        },
        {
            key: 'date',
            header: t('Date & Time'),
            sortable: true,
            render: (_: any, cb: AppointmentCallback) => (
                <div>
                    <div className="text-sm">
                        {formatDate(cb.date)}
                    </div>
                    <div className="text-xs text-muted-foreground mt-0.5">
                        {formatTime(cb.start_time)} - {formatTime(cb.end_time)}
                    </div>
                </div>
            ),
        },
        {
            key: 'status',
            header: t('Status'),
            sortable: false,
            render: (value: string) => getStatusBadge(value)
        },
        ...(hasActions ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, cb: AppointmentCallback) => (
                <div className="flex gap-1">
                    <TooltipProvider>
                        {canView && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openView(cb)}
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
                        {canDelete && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openDeleteDialog(cb.id)}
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
            ),
        }] : []),
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Appointment'), url: route('appointment.index') },
                { label: t('Appointment Callbacks') },
            ]}
            pageTitle={t('Manage Appointment Callbacks')}
        >
            <Head title={t('Appointment Callbacks')} />

            <Card className="shadow-sm">
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-muted/40">
                    <div className="flex flex-col gap-3 sm:gap-4">
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                            <div className="flex-1 min-w-0">
                                <SearchInput
                                    value={filters.name}
                                    onChange={(v) => setFilters({ ...filters, name: v })}
                                    onSearch={() => navigate()}
                                    placeholder={t('Search Callbacks...')}
                                    className="w-full"
                                />
                            </div>
                            <div className="flex items-center gap-2 flex-shrink-0">
                                <ListGridToggle
                                    currentView={viewMode}
                                    routeName="appointment.callbacks.index"
                                    filters={buildParams()}
                                />
                                <PerPageSelector
                                    routeName="appointment.callbacks.index"
                                    filters={buildParams()}
                                    className="w-28 sm:w-32"
                                />
                                <div className="relative">
                                    <FilterButton
                                        showFilters={showFilters}
                                        onToggle={() => setShowFilters(!showFilters)}
                                    />
                                    {activeFilterCount > 0 && (
                                        <span className="absolute -top-2 -end-2 bg-primary text-primary-foreground text-xs rounded-full h-5 w-5 flex items-center justify-center font-medium">
                                            {activeFilterCount}
                                        </span>
                                    )}
                                </div>
                            </div>
                        </div>
                    </div>
                </CardContent>

                {showFilters && (
                    <CardContent className="p-6 bg-muted/20 border-b">
                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div>
                                <label className="block text-sm font-medium text-foreground mb-2">{t('Status')}</label>
                                <Select value={filters.status || 'all'} onValueChange={(v) => setFilters({ ...filters, status: v === 'all' ? '' : v })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('All Statuses')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Statuses')}</SelectItem>
                                        <SelectItem value="pending">{t('Pending')}</SelectItem>
                                        <SelectItem value="approved">{t('Approved')}</SelectItem>
                                        <SelectItem value="reject">{t('Rejected')}</SelectItem>
                                        <SelectItem value="complete">{t('Complete')}</SelectItem>
                                        <SelectItem value="cancel">{t('Cancel')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-foreground mb-2">{t('Appointment')}</label>
                                <Select value={filters.appointment_id || 'all'} onValueChange={(v) => setFilters({ ...filters, appointment_id: v === 'all' ? '' : v })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('All Appointments')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">{t('All Appointments')}</SelectItem>
                                        {appointmentForms?.map((a) => (
                                            <SelectItem key={a.id} value={String(a.id)}>{a.appointment_name}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-foreground mb-2">{t('Callback Date')}</label>
                                <DateRangePicker
                                    value={filters.date_range}
                                    onChange={(v) => setFilters({ ...filters, date_range: v })}
                                    placeholder={t('Select date range')}
                                />
                            </div>
                            <div className="flex items-end gap-2">
                                <Button onClick={() => navigate()} size="sm">{t('Apply')}</Button>
                                <Button variant="outline" onClick={clearFilters} size="sm">{t('Clear')}</Button>
                            </div>
                        </div>
                    </CardContent>
                )}

                <CardContent className="p-0">
                    {viewMode === 'list' ? (
                        <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none w-full">
                            <div className="min-w-[800px]">
                                <DataTable
                                    data={callbacks?.data || []}
                                    columns={tableColumns}
                                    onSort={handleSort}
                                    sortKey={sortField}
                                    sortDirection={sortDirection as 'asc' | 'desc'}
                                    className="rounded-none"
                                    emptyState={
                                        <NoRecordsFound
                                            icon={CalendarDays}
                                            title={t('No Callbacks found')}
                                            description={t('No callbacks match your current filters.')}
                                            hasFilters={hasFilters}
                                            onClearFilters={clearFilters}
                                            className="h-auto"
                                        />
                                    }
                                />
                            </div>
                        </div>
                    ) : (
                        <div className="overflow-auto max-h-[70vh] p-4">
                            {callbacks?.data?.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-3">
                                    {callbacks.data.map((callback: AppointmentCallback) => (
                                        <Card key={callback.id} className="overflow-hidden hover:shadow-md transition-shadow flex flex-col">
                                            <div className={`h-1 w-full ${callback.status === 'approved' ? 'bg-green-500' :
                                                callback.status === 'pending' ? 'bg-amber-400' :
                                                    callback.status === 'reject' ? 'bg-red-500' :
                                                        callback.status === 'complete' ? 'bg-blue-500' :
                                                            'bg-muted-foreground/40'
                                                }`} />

                                            <div className="px-3 pt-2.5 pb-2 flex items-start justify-between gap-2 border-b">
                                                <div className="min-w-0 flex-1 order-first rtl:order-last">
                                                    <p className="text-sm font-semibold truncate">{callback.schedule?.name || '-'}</p>
                                                    {canView ? (
                                                        <span className="text-xs font-mono text-blue-600 dark:text-blue-400 cursor-pointer" onClick={() => openView(callback)}>
                                                            {callback.unique_code}
                                                        </span>
                                                    ) : (
                                                        <span className="text-xs font-mono text-muted-foreground">
                                                            {callback.unique_code}
                                                        </span>
                                                    )}
                                                </div>
                                                <div className="order-first rtl:order-last">
                                                    {getStatusBadge(callback.status)}
                                                </div>
                                            </div>

                                            <div className="px-3 py-2 flex flex-col gap-2 flex-1">
                                                <div className="min-w-0">
                                                    <p className="text-xs text-muted-foreground mb-0.5">{t('Appointment')}</p>
                                                    <p className="text-sm font-medium text-foreground truncate">{callback.appointment?.appointment_name || '-'}</p>
                                                </div>
                                                <div className="grid grid-cols-2 gap-2">
                                                    <div className="min-w-0">
                                                        <p className="text-xs text-muted-foreground mb-0.5">{t('Email')}</p>
                                                        <p className="text-xs font-medium text-foreground truncate">{callback.schedule?.email || '-'}</p>
                                                    </div>
                                                    {callback.schedule?.phone && (
                                                        <div className="min-w-0">
                                                            <p className="text-xs text-muted-foreground mb-0.5">{t('Phone')}</p>
                                                            <p className="text-xs font-medium text-foreground">{callback.schedule?.phone}</p>
                                                        </div>
                                                    )}
                                                </div>
                                                <div className="grid grid-cols-2 gap-2">
                                                    <div>
                                                        <p className="text-xs text-muted-foreground mb-0.5">{t('Date')}</p>
                                                        <p className="text-xs font-medium text-foreground">{formatDate(callback.date)}</p>
                                                    </div>
                                                    <div>
                                                        <p className="text-xs text-muted-foreground mb-0.5">{t('Time')}</p>
                                                        <p className="text-xs font-medium text-foreground">{formatTime(callback.start_time)} - {formatTime(callback.end_time)}</p>
                                                    </div>
                                                </div>
                                            </div>

                                            {hasActions && (
                                                <div className="px-3 py-1.5 border-t bg-muted/40 flex justify-end gap-1">
                                                    <TooltipProvider>
                                                        {canView && (
                                                            <Tooltip delayDuration={0}>
                                                                <TooltipTrigger asChild>
                                                                    <Button
                                                                        variant="ghost"
                                                                        size="sm"
                                                                        onClick={() => openView(callback)}
                                                                        className="h-7 w-7 p-0 text-green-600 hover:text-green-700"
                                                                    >
                                                                        <Eye className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent>
                                                                    <p>{t('View')}</p>
                                                                </TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {canDelete && (
                                                            <Tooltip delayDuration={0}>
                                                                <TooltipTrigger asChild>
                                                                    <Button
                                                                        variant="ghost"
                                                                        size="sm"
                                                                        onClick={() => openDeleteDialog(callback.id)}
                                                                        className="h-7 w-7 p-0 text-destructive hover:text-destructive"
                                                                    >
                                                                        <Trash2 className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent>
                                                                    <p>{t('Delete')}</p>
                                                                </TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                    </TooltipProvider>
                                                </div>
                                            )}
                                        </Card>
                                    ))}
                                </div>
                            ) : (
                                <NoRecordsFound
                                    icon={CalendarDays}
                                    title={t('No Callbacks found')}
                                    description={t('No callbacks match your current filters.')}
                                    hasFilters={hasFilters}
                                    onClearFilters={clearFilters}
                                    className="h-auto"
                                />
                            )}
                        </div>
                    )}
                </CardContent>

                <CardContent className="px-4 py-2 border-t bg-muted/30">
                    <Pagination
                        data={callbacks || { data: [], links: [], meta: {} }}
                        routeName="appointment.callbacks.index"
                        filters={buildParams()}
                    />
                </CardContent>
            </Card>

            <Dialog open={showDetailModal} onOpenChange={setShowDetailModal}>
                {selectedCallback && (
                    <View
                        callback={selectedCallback}
                        users={users}
                        auth={auth}
                        onClose={() => setShowDetailModal(false)}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Callback')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
