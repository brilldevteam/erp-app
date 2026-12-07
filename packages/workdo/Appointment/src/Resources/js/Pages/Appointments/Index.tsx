import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { usePageButtons } from '@/hooks/usePageButtons';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit as EditIcon, Trash2, Eye, Calendar as CalendarIcon, Clock, Copy, Link, LayoutGrid } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import ViewAppointment from './View';
import NoRecordsFound from '@/components/no-records-found';
import { Appointment, AppointmentsIndexProps, AppointmentFilters, AppointmentModalState, DAY_MAP, parseWeekDays } from './types';

export default function Index() {
    const { t } = useTranslation();
    const { appointments, auth, allQuestions } = usePage<AppointmentsIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<AppointmentFilters>({
        appointment_name: urlParams.get('appointment_name') || '',
        appointment_type: urlParams.get('appointment_type') || '',
        enabled: urlParams.get('enabled') || '',
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [modalState, setModalState] = useState<AppointmentModalState>({
        isOpen: false,
        mode: '',
        data: null
    });

    const [showFilters, setShowFilters] = useState(false);
    const [copiedCode, setCopiedCode] = useState<string | null>(null);

    const pageButtons = usePageButtons('videoHubBtn', { addonModule: 'Appointment', fallbackName: 'Appointment' });
    const googleDriveBtn = usePageButtons('googleDriveBtn', { module: 'Appointments', settingKey: 'GoogleDrive Appointments' });
    const oneDriveBtn = usePageButtons('oneDriveBtn', { module: 'Appointments', settingKey: 'OneDrive Appointments' });

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'appointment.appointments.destroy',
        defaultMessage: t('Are you sure you want to delete this appointment?')
    });

    const handleFilter = () => {
        router.get(route('appointment.appointments.index'), { ...filters, per_page: perPage, sort: sortField, direction: sortDirection }, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('appointment.appointments.index'), { ...filters, per_page: perPage, sort: field, direction }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({
            appointment_name: '',
            appointment_type: '',
            enabled: ''
        });
        router.get(route('appointment.appointments.index'), { per_page: perPage });
    };

    const copyAppointmentLink = async (encryptedId: string) => {
        const userSlug = auth.user?.slug || 'default';
        const link = route('appointment.public.book', { userSlug, encryptedId });
        const fullUrl = link.startsWith('http') ? link : window.location.origin + link;
        try {
            await navigator.clipboard.writeText(fullUrl);
            setCopiedCode(encryptedId);
            setTimeout(() => setCopiedCode(null), 2000);
        } catch { }
    };

    const openModal = (mode: 'view', data: Appointment) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });

    const tableColumns = [
        {
            key: 'appointment_name',
            header: t('Appointment Name'),
            sortable: true
        },
        {
            key: 'week_day',
            header: t('Available Days'),
            sortable: false,
            render: (value: any) => {
                const days = parseWeekDays(value);
                if (!days.length) return <span className="text-muted-foreground text-xs">—</span>;
                return (
                    <div className="flex flex-wrap gap-1">
                        {days.slice(0, 3).map((d: string) => (
                            <span key={d} className="px-2 py-0.5 rounded-full text-xs font-medium bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300">
                                {t(DAY_MAP[d] ?? d).slice(0, 3)}
                            </span>
                        ))}
                        {days.length > 3 && <span className="text-xs text-muted-foreground">+{days.length - 3}</span>}
                    </div>
                );
            }
        },
        {
            key: 'duration',
            header: t('Duration'),
            sortable: false,
            render: (value: number) => (
                <span className="inline-flex items-center gap-1 text-sm">
                    <Clock className="h-3.5 w-3.5 text-muted-foreground" />
                    {value} {t('min')}
                </span>
            )
        },
        {
            key: 'appointment_type',
            header: t('Type'),
            sortable: false,
            render: (value: any) => (
                <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${value === '0' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'}`}>
                    {value === '0' ? t('Paid') : t('Free')}
                </span>
            )
        },
        ...(auth.user?.permissions?.includes('view-schedules') ? [{
            key: 'schedules_count',
            header: t('Schedules'),
            sortable: false,
            render: (value: number) => (
                <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${value > 0 ? 'bg-purple-100 text-purple-700 dark:bg-purple-900/40 dark:text-purple-300' : 'bg-muted text-muted-foreground'}`}>
                    {value ?? 0}
                </span>
            )
        }] : []),
        {
            key: 'enabled',
            header: t('Status'),
            sortable: false,
            render: (value: boolean) => (
                <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${value ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300' : 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300'}`}>
                    {value ? t('Active') : t('Inactive')}
                </span>
            )
        },
        ...(auth.user?.permissions?.some((p: string) => ['copy-appointment-link', 'view-schedules', 'view-appointments', 'edit-appointments', 'delete-appointments'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, appointment: Appointment) => (
                <div className="flex gap-1">
                    <TooltipProvider>
                        {auth.user?.permissions?.includes('copy-appointment-link') && appointment.enabled && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => copyAppointmentLink(appointment.encrypted_id)}
                                        className={`h-8 w-8 p-0 transition-colors ${copiedCode === appointment.encrypted_id ? 'text-green-600 bg-green-50' : 'text-purple-600 hover:text-purple-700'}`}
                                    >
                                        {copiedCode === appointment.encrypted_id ? <Copy className="h-4 w-4" /> : <Link className="h-4 w-4" />}
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{copiedCode === appointment.encrypted_id ? t('Copied!') : t('Copy Link')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('view-appointments-calendar') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => router.get(route('appointment.calendar.index'), { appointment_id: appointment.id })}
                                        className="h-8 w-8 p-0 text-orange-600 hover:text-orange-700"
                                    >
                                        <CalendarIcon className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('View Schedules')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('view-appointments') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openModal('view', appointment)}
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
                        {auth.user?.permissions?.includes('edit-appointments') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => router.visit(route('appointment.appointments.edit', appointment.id))}
                                        className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700"
                                    >
                                        <EditIcon className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Edit')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('delete-appointments') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openDeleteDialog(appointment.id)}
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

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Appointment'), url: route('appointment.index') },
                { label: t('Active Appointments'), url: route('appointment.appointments.active-forms') },
                { label: t('Appointments') },
            ]}
            pageTitle={t('Manage Appointments')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>
                        {pageButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {googleDriveBtn.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {oneDriveBtn.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {auth.user?.permissions?.includes('view-appointments') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" variant="outline" onClick={() => router.visit(route('appointment.appointments.active-forms'))}>
                                        <LayoutGrid className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Active Appointments')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('create-appointments') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => router.visit(route('appointment.appointments.create'))}>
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
            <Head title={t('Appointments')} />

            {/* Main Content Card */}
            <Card className="shadow-sm">
                {/* Search & Controls Header */}
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-muted/40">
                    <div className="flex flex-col gap-3 sm:gap-4">
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                            <div className="flex-1 min-w-0">
                                <SearchInput
                                    value={filters.appointment_name}
                                    onChange={(value) => setFilters({ ...filters, appointment_name: value })}
                                    onSearch={handleFilter}
                                    placeholder={t('Search Appointments...')}
                                    className="w-full"
                                />
                            </div>
                            <div className="flex items-center gap-2 flex-shrink-0">
                                <PerPageSelector
                                    routeName="appointment.appointments.index"
                                    filters={{ ...filters }}
                                    className="w-28 sm:w-32"
                                />
                                <div className="relative">
                                    <FilterButton
                                        showFilters={showFilters}
                                        onToggle={() => setShowFilters(!showFilters)}
                                    />
                                    {(() => {
                                        const activeFilters = [filters.appointment_type, filters.enabled].filter(f => f !== '' && f !== null && f !== undefined).length;
                                        return activeFilters > 0 && (
                                            <span className="absolute -top-2 -end-2 bg-primary text-primary-foreground text-xs rounded-full h-5 w-5 flex items-center justify-center font-medium">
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
                    <CardContent className="p-6 bg-muted/20 border-b">
                        <div className="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-4 gap-4">
                            <div>
                                <label className="block text-sm font-medium text-foreground mb-2">{t('Appointment Type')}</label>
                                <Select value={filters.appointment_type} onValueChange={(value) => setFilters({ ...filters, appointment_type: value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by Type')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="0">{t('Paid')}</SelectItem>
                                        <SelectItem value="1">{t('Free')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-foreground mb-2">{t('Status')}</label>
                                <Select value={filters.enabled} onValueChange={(value) => setFilters({ ...filters, enabled: value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by Status')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="1">{t('Active')}</SelectItem>
                                        <SelectItem value="0">{t('Inactive')}</SelectItem>
                                    </SelectContent>
                                </Select>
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
                    <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none w-full">
                        <div className="min-w-[800px]">
                            <DataTable
                                data={appointments?.data || []}
                                columns={tableColumns}
                                onSort={handleSort}
                                sortKey={sortField}
                                sortDirection={sortDirection as 'asc' | 'desc'}
                                className="rounded-none"
                                emptyState={
                                    <NoRecordsFound
                                        icon={CalendarIcon}
                                        title={t('No Appointments found')}
                                        description={t('Get started by creating your first Appointment.')}
                                        hasFilters={!!(filters.appointment_name || filters.appointment_type)}
                                        onClearFilters={clearFilters}
                                        createPermission="create-appointments"
                                        onCreateClick={() => router.visit(route('appointment.appointments.create'))}
                                        createButtonText={t('Create Appointment')}
                                        className="h-auto"
                                    />
                                }
                            />
                        </div>
                    </div>
                </CardContent>

                {/* Pagination Footer */}
                <CardContent className="px-4 py-2 border-t bg-muted/30">
                    <Pagination
                        data={appointments || { data: [], links: [], meta: {} }}
                        routeName="appointment.appointments.index"
                        filters={{ ...filters, per_page: perPage }}
                    />
                </CardContent>
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'view' && modalState.data && (
                    <ViewAppointment
                        appointment={modalState.data}
                        allQuestions={allQuestions}
                        onClose={closeModal}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Appointment')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
