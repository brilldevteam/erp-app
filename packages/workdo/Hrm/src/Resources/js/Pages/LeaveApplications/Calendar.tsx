import { useState, useMemo } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Dialog } from "@/components/ui/dialog";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Badge } from '@/components/ui/badge';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue
} from '@/components/ui/select';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger
} from "@/components/ui/tooltip";
import CalendarView from "@/components/calendar-view";
import {
    Plus,
    Eye,
    Play,
    CalendarDays,
    ListFilter,
    Users,
    AlertCircle,
    ArrowUpRight,
    Filter,
    X
} from "lucide-react";
import Create from './Create';
import EditLeaveApplication from './Edit';
import View from './View';
import StatusUpdate from './StatusUpdate';
import { formatDate } from '@/utils/helpers';
import { usePageButtons } from '@/hooks/usePageButtons';

interface CalendarLeaveEvent {
    id: number;
    title: string;
    startDate: string;
    endDate: string;
    time: string;
    color: string;
    borderColor: string;
    status: string;
    leaveType: string;
    leaveTypeColor: string;
    totalDays: number;
    reason: string;
    isPaid: boolean;
    employeeName: string;
    approvedBy: { id: number; name: string } | null;
    approvedAt: string | null;
    approverComment: string | null;
    createdAt: string;
    attachment: string | null;
    employeeId: number;
    leaveTypeId: number;
    isHalfDay: boolean;
    halfDayType: string | null;
}

interface CalendarStats {
    total: number;
    pending: number;
    approved: number;
    rejected: number;
    upcoming: number;
}

interface CalendarProps {
    leaveEvents: CalendarLeaveEvent[];
    employees: { id: number; name: string }[];
    leavetypes: { id: number; name: string; color: string }[];
    stats: CalendarStats;
    auth: {
        user: {
            permissions: string[];
        }
    };
}

export default function LeaveCalendar() {
    const { t } = useTranslation();

    const {
        leaveEvents,
        employees,
        leavetypes,
        stats,
        auth
    } = usePage<CalendarProps>().props;

    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState({
        status: urlParams.get('status') || '',
        employee_id: urlParams.get('employee_id') || '',
        leave_type_id: urlParams.get('leave_type_id') || '',
    });

    const [modalState, setModalState] = useState<{
        isOpen: boolean;
        mode: string;
        data: any;
    }>({
        isOpen: false,
        mode: '',
        data: null
    });

    const [viewingItem, setViewingItem] = useState<any>(null);
    const [statusModalItem, setStatusModalItem] = useState<any>(null);
    const [showFilters, setShowFilters] = useState(false);

    useFlashMessages();

    const googleDriveButtons = usePageButtons(
        'googleDriveBtn',
        {
            module: 'Leave',
            settingKey: 'GoogleDrive Leave'
        }
    );

    const oneDriveButtons = usePageButtons(
        'oneDriveBtn',
        {
            module: 'Leave',
            settingKey: 'OneDrive Leave'
        }
    );

    const dropboxButtons = usePageButtons(
        'dropboxBtn',
        {
            module: 'Leave',
            settingKey: 'Dropbox Leave'
        }
    );

    const boxButtons = usePageButtons(
        'boxBtn',
        {
            module: 'Leave',
            settingKey: 'Box Leave'
        }
    );

    const {
        deleteState,
        openDeleteDialog,
        closeDeleteDialog,
        confirmDelete
    } = useDeleteHandler({
        routeName: 'hrm.leave-applications.destroy',
        defaultMessage: t(
            'Are you sure you want to delete this leave application?'
        )
    });

    const calendarEvents = useMemo(() => {
        return leaveEvents.map(event => {
            let statusColor = event.color;

            if (event.status === 'pending') {
                statusColor = '#fbbf24';
            } else if (event.status === 'approved') {
                statusColor = '#34d399';
            } else if (event.status === 'rejected') {
                statusColor = '#f87171';
            }

            return {
                id: event.id,
                title: event.title,
                startDate: event.startDate,
                endDate: event.endDate,
                time: event.time,
                color: statusColor,
                ...event
            };
        });
    }, [leaveEvents]);

    const upcomingLeaves = useMemo(() => {
        return leaveEvents
            .filter(
                l =>
                    l.status === 'approved' &&
                    l.startDate >=
                    new Date().toISOString().split('T')[0]
            )
            .sort((a, b) =>
                a.startDate.localeCompare(b.startDate)
            )
            .slice(0, 10);
    }, [leaveEvents]);

    const pendingLeaves = useMemo(() => {
        const today = new Date()
            .toISOString()
            .split('T')[0];

        return leaveEvents
            .filter(
                l =>
                    l.status === 'pending' &&
                    l.endDate >= today
            )
            .sort((a, b) =>
                a.startDate.localeCompare(b.startDate)
            )
            .slice(0, 10);
    }, [leaveEvents]);

    const handleFilter = () => {
        router.get(
            route('hrm.leave-applications.calendar'),
            { ...filters },
            {
                preserveState: true,
                replace: true
            }
        );
    };

    const clearFilters = () => {
        setFilters({
            status: '',
            employee_id: '',
            leave_type_id: ''
        });

        router.get(
            route('hrm.leave-applications.calendar'),
            {},
            {
                preserveState: true,
                replace: true
            }
        );
    };

    const openModal = (
        mode: 'add' | 'edit',
        data: any = null
    ) => {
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

    const handleEventClick = (event: any) => {
        const leaveApp = leaveEvents.find(
            l => l.id === event.id
        );

        if (leaveApp) {
            setViewingItem({
                id: leaveApp.id,
                start_date: leaveApp.startDate,
                end_date: leaveApp.endDate,
                total_days: leaveApp.totalDays,
                reason: leaveApp.reason,
                status: leaveApp.status,
                approver_comment:
                    leaveApp.approverComment,
                approved_at: leaveApp.approvedAt,
                attachment: leaveApp.attachment,
                created_at: leaveApp.createdAt,
                is_half_day: leaveApp.isHalfDay,
                half_day_type: leaveApp.halfDayType,
                employee: {
                    name: leaveApp.employeeName
                },
                leave_type: {
                    name: leaveApp.leaveType,
                    color: leaveApp.leaveTypeColor,
                    is_paid: leaveApp.isPaid
                },
                approved_by: leaveApp.approvedBy,
            });
        }
    };

    const mapToLeaveApplication = (
        item: CalendarLeaveEvent
    ): any => ({
        id: item.id,
        start_date: item.startDate,
        end_date: item.endDate,
        total_days: item.totalDays,
        reason: item.reason,
        status: item.status,
        approver_comment: item.approverComment,
        approved_at: item.approvedAt,
        attachment: item.attachment,
        created_at: item.createdAt,
        is_half_day: item.isHalfDay,
        half_day_type: item.halfDayType,
        employee_id: item.employeeId,
        leave_type_id: item.leaveTypeId,
        employee: {
            name: item.employeeName
        },
        leave_type: {
            name: item.leaveType,
            color: item.leaveTypeColor,
            is_paid: item.isPaid
        },
        approved_by: item.approvedBy,
    });

    const activeFilterCount = [
        filters.status,
        filters.employee_id,
        filters.leave_type_id
    ].filter(Boolean).length;

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {
                    label: t('HRM'),
                    url: route('hrm.index')
                },
                {
                    label: t('Leave Management')
                },
                {
                    label: t('Leave Application')
                },
                {
                    label: t('Leave Calendar')
                }
            ]}
            pageTitle={t('Leave Calendar')}
            pageActions={
                <div className="w-full min-w-0 sm:w-auto">
                    <div className="flex min-w-0 flex-wrap items-center justify-end gap-2 rtl:flex-row-reverse rtl:justify-start">
                        <TooltipProvider>
                            {googleDriveButtons.map((button) => (
                                <div
                                    key={button.id}
                                    className="shrink-0"
                                >
                                    {button.component}
                                </div>
                            ))}

                            {oneDriveButtons.map((button) => (
                                <div
                                    key={button.id}
                                    className="shrink-0"
                                >
                                    {button.component}
                                </div>
                            ))}

                            {dropboxButtons.map((button) => (
                                <div
                                    key={button.id}
                                    className="shrink-0"
                                >
                                    {button.component}
                                </div>
                            ))}

                            {boxButtons.map((button) => (
                                <div
                                    key={button.id}
                                    className="shrink-0"
                                >
                                    {button.component}
                                </div>
                            ))}

                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="h-9 w-9 shrink-0 p-0"
                                        onClick={() =>
                                            router.get(
                                                route(
                                                    'hrm.leave-applications.index'
                                                )
                                            )
                                        }
                                    >
                                        <ListFilter className="h-4 w-4" />

                                        <span className="sr-only">
                                            {t('List View')}
                                        </span>
                                    </Button>
                                </TooltipTrigger>

                                <TooltipContent>
                                    <p>{t('List View')}</p>
                                </TooltipContent>
                            </Tooltip>

                            {auth.user?.permissions?.includes(
                                'create-leave-applications'
                            ) && (
                                    <Tooltip delayDuration={0}>
                                        <TooltipTrigger asChild>
                                            <Button
                                                size="sm"
                                                className="h-9 w-9 shrink-0 p-0"
                                                onClick={() =>
                                                    openModal('add')
                                                }
                                            >
                                                <Plus className="h-4 w-4" />

                                                <span className="sr-only">
                                                    {t('Create')}
                                                </span>
                                            </Button>
                                        </TooltipTrigger>

                                        <TooltipContent>
                                            <p>{t('Create')}</p>
                                        </TooltipContent>
                                    </Tooltip>
                                )}
                        </TooltipProvider>
                    </div>
                </div>
            }
        >
            <Head title={t('Leave Calendar')} />

            <div className="min-w-0 space-y-4 sm:space-y-6">

                {/* Main Content */}
                <div className="grid min-w-0 grid-cols-1 gap-4 sm:gap-6 xl:grid-cols-12">

                    {/* Main Calendar */}
                    <div className="min-w-0 xl:col-span-8">
                        <Card className="min-w-0 overflow-hidden">
                            <CardHeader className="p-4 sm:p-5">

                                <div className="flex min-w-0 flex-col gap-3 sm:flex-row sm:items-center sm:justify-between rtl:sm:flex-row-reverse">

                                    {/* Calendar Title */}
                                    <CardTitle className="flex min-w-0 items-center gap-2 text-base font-semibold sm:text-lg rtl:flex-row-reverse">
                                        <CalendarDays className="h-5 w-5 shrink-0" />

                                        <span className="min-w-0 truncate">
                                            {t('Monthly Leave Overview')}
                                        </span>
                                    </CardTitle>

                                    {/* Filter Button */}
                                    <div className="flex w-full sm:w-auto sm:shrink-0 rtl:justify-start sm:rtl:justify-start">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="h-9 w-full sm:w-auto"
                                            onClick={() =>
                                                setShowFilters(
                                                    !showFilters
                                                )
                                            }
                                        >
                                            <Filter className="h-4 w-4 shrink-0 ltr:mr-1 rtl:ml-1" />

                                            <span>
                                                {t('Filters')}
                                            </span>

                                            {activeFilterCount > 0 && (
                                                <span className="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-primary text-xs text-primary-foreground ltr:ml-1 rtl:mr-1">
                                                    {activeFilterCount}
                                                </span>
                                            )}
                                        </Button>
                                    </div>
                                </div>

                                {/* Filters */}
                                {showFilters && (
                                    <div className="mt-4 border-t border-gray-200 pt-4 dark:border-gray-700">

                                        <div className="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">

                                            {/* Employee */}
                                            <div className="min-w-0">
                                                <label className="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300 ltr:text-left rtl:text-right">
                                                    {t('Employee')}
                                                </label>

                                                <Select
                                                    value={
                                                        filters.employee_id
                                                    }
                                                    onValueChange={(value) =>
                                                        setFilters({
                                                            ...filters,
                                                            employee_id:
                                                                value
                                                        })
                                                    }
                                                >
                                                    <SelectTrigger className="h-9 w-full min-w-0">
                                                        <SelectValue
                                                            placeholder={t(
                                                                'All Employees'
                                                            )}
                                                        />
                                                    </SelectTrigger>

                                                    <SelectContent
                                                        searchable={true}
                                                    >
                                                        {employees?.map(
                                                            (emp) => (
                                                                <SelectItem
                                                                    key={
                                                                        emp.id
                                                                    }
                                                                    value={emp.id.toString()}
                                                                >
                                                                    {emp.name}
                                                                </SelectItem>
                                                            )
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            </div>

                                            {/* Status */}
                                            <div className="min-w-0">
                                                <label className="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300 ltr:text-left rtl:text-right">
                                                    {t('Status')}
                                                </label>

                                                <Select
                                                    value={
                                                        filters.status
                                                    }
                                                    onValueChange={(value) =>
                                                        setFilters({
                                                            ...filters,
                                                            status: value
                                                        })
                                                    }
                                                >
                                                    <SelectTrigger className="h-9 w-full min-w-0">
                                                        <SelectValue
                                                            placeholder={t(
                                                                'All Status'
                                                            )}
                                                        />
                                                    </SelectTrigger>

                                                    <SelectContent>
                                                        <SelectItem value="pending">
                                                            {t('Pending')}
                                                        </SelectItem>

                                                        <SelectItem value="approved">
                                                            {t('Approved')}
                                                        </SelectItem>

                                                        <SelectItem value="rejected">
                                                            {t('Rejected')}
                                                        </SelectItem>
                                                    </SelectContent>
                                                </Select>
                                            </div>

                                            {/* Leave Type */}
                                            <div className="min-w-0">
                                                <label className="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300 ltr:text-left rtl:text-right">
                                                    {t('Leave Type')}
                                                </label>

                                                <Select
                                                    value={
                                                        filters.leave_type_id
                                                    }
                                                    onValueChange={(value) =>
                                                        setFilters({
                                                            ...filters,
                                                            leave_type_id:
                                                                value
                                                        })
                                                    }
                                                >
                                                    <SelectTrigger className="h-9 w-full min-w-0">
                                                        <SelectValue
                                                            placeholder={t(
                                                                'All Types'
                                                            )}
                                                        />
                                                    </SelectTrigger>

                                                    <SelectContent
                                                        searchable={true}
                                                    >
                                                        {leavetypes?.map(
                                                            (lt) => (
                                                                <SelectItem
                                                                    key={
                                                                        lt.id
                                                                    }
                                                                    value={lt.id.toString()}
                                                                >
                                                                    {lt.name}
                                                                </SelectItem>
                                                            )
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            </div>

                                            {/* Filter Actions */}
                                            <div className="flex min-w-0 items-end gap-2 sm:col-span-2 xl:col-span-1 rtl:flex-row-reverse">

                                                <Button
                                                    onClick={
                                                        handleFilter
                                                    }
                                                    size="sm"
                                                    className="h-9 flex-1 sm:flex-none"
                                                >
                                                    {t('Apply')}
                                                </Button>

                                                <Button
                                                    variant="outline"
                                                    onClick={
                                                        clearFilters
                                                    }
                                                    size="sm"
                                                    className="h-9 flex-1 sm:flex-none"
                                                >
                                                    <X className="h-4 w-4 ltr:mr-1 rtl:ml-1" />

                                                    {t('Clear')}
                                                </Button>

                                            </div>
                                        </div>
                                    </div>
                                )}
                            </CardHeader>

                            {/* Calendar */}
                            <CardContent className="min-w-0 overflow-hidden p-2 sm:p-4">
                                <div
                                    className="min-w-0 w-full overflow-x-auto rtl:text-right"
                                    dir="auto"
                                >
                                    <div className="min-w-[620px]">
                                        <CalendarView
                                            events={calendarEvents}
                                            onEventClick={
                                                handleEventClick
                                            }
                                        />
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </div>

                    {/* Sidebar */}
                    <div className="min-w-0 space-y-4 sm:space-y-6 xl:col-span-4">

                        {/* Status Legend */}
                        <Card className="min-w-0 overflow-hidden">
                            <CardHeader className="p-4 sm:p-5">
                                <CardTitle className="flex min-w-0 items-center gap-2 text-base font-semibold sm:text-lg rtl:flex-row-reverse">
                                    <Users className="h-5 w-5 shrink-0" />

                                    <span className="min-w-0 truncate">
                                        {t('Status Legend')}
                                    </span>
                                </CardTitle>
                            </CardHeader>

                            <CardContent className="min-w-0 p-4 pt-0 sm:p-5 sm:pt-0">
                                <div className="grid grid-cols-1 gap-3 text-sm min-[400px]:grid-cols-3 min-[400px]:gap-2">

                                    <div className="flex min-w-0 items-center gap-2 rtl:flex-row-reverse">
                                        <span
                                            className="h-3 w-3 shrink-0 rounded-full"
                                            style={{
                                                backgroundColor:
                                                    '#fbbf24'
                                            }}
                                        />

                                        <span className="truncate">
                                            {t('Pending')}
                                        </span>
                                    </div>

                                    <div className="flex min-w-0 items-center gap-2 rtl:flex-row-reverse">
                                        <span
                                            className="h-3 w-3 shrink-0 rounded-full"
                                            style={{
                                                backgroundColor:
                                                    '#34d399'
                                            }}
                                        />

                                        <span className="truncate">
                                            {t('Approved')}
                                        </span>
                                    </div>

                                    <div className="flex min-w-0 items-center gap-2 rtl:flex-row-reverse">
                                        <span
                                            className="h-3 w-3 shrink-0 rounded-full"
                                            style={{
                                                backgroundColor:
                                                    '#f87171'
                                            }}
                                        />

                                        <span className="truncate">
                                            {t('Rejected')}
                                        </span>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Pending Approvals */}
                        <Card className="min-w-0 overflow-hidden">
                            <CardHeader className="p-4 sm:p-5">
                                <CardTitle className="flex min-w-0 items-center gap-2 text-base font-semibold sm:text-lg rtl:flex-row-reverse">
                                    <AlertCircle className="h-5 w-5 shrink-0 text-yellow-600 dark:text-yellow-400" />

                                    <span className="min-w-0 truncate">
                                        {t('Pending Approvals')}
                                    </span>
                                </CardTitle>
                            </CardHeader>

                            <CardContent className="min-w-0 p-4 pt-0 sm:p-5 sm:pt-0">
                                <div className="h-72 overflow-y-auto pr-1 scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800 sm:h-80">
                                    <div className="space-y-3">

                                        {pendingLeaves.length === 0 ? (
                                            <div className="flex h-40 items-center justify-center text-gray-500 dark:text-gray-400">
                                                <div className="text-center">
                                                    <AlertCircle className="mx-auto mb-2 h-10 w-10 text-gray-300 dark:text-gray-600 sm:h-12 sm:w-12" />

                                                    <p className="text-sm">
                                                        {t(
                                                            'No pending leaves'
                                                        )}
                                                    </p>
                                                </div>
                                            </div>
                                        ) : (
                                            pendingLeaves.map(
                                                (leave) => (
                                                    <div
                                                        key={leave.id}
                                                        className="flex min-w-0 items-start gap-2 rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-slate-800 rtl:flex-row-reverse"
                                                    >
                                                        <div className="min-w-0 flex-1 ltr:text-left rtl:text-right">
                                                            <p className="truncate text-sm font-medium text-gray-900 dark:text-gray-100">
                                                                {
                                                                    leave.employeeName
                                                                }
                                                            </p>

                                                            <p className="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400">
                                                                {
                                                                    leave.leaveType
                                                                }
                                                                {' • '}
                                                                {
                                                                    leave.totalDays
                                                                }{' '}
                                                                {t(
                                                                    'days'
                                                                )}
                                                            </p>

                                                            <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                                                {formatDate(
                                                                    leave.startDate
                                                                )}
                                                                {' - '}
                                                                {formatDate(
                                                                    leave.endDate
                                                                )}
                                                            </p>
                                                        </div>

                                                        <div className="flex shrink-0 items-center gap-1 rtl:flex-row-reverse">
                                                            <TooltipProvider>

                                                                {auth.user?.permissions?.includes(
                                                                    'manage-leave-status'
                                                                ) && (
                                                                        <Tooltip
                                                                            delayDuration={
                                                                                0
                                                                            }
                                                                        >
                                                                            <TooltipTrigger
                                                                                asChild
                                                                            >
                                                                                <Button
                                                                                    variant="ghost"
                                                                                    size="sm"
                                                                                    className="h-8 w-8 shrink-0 p-0 text-purple-600 hover:text-purple-700 dark:text-purple-400 dark:hover:text-purple-300"
                                                                                    onClick={() =>
                                                                                        setStatusModalItem(
                                                                                            mapToLeaveApplication(
                                                                                                leave
                                                                                            )
                                                                                        )
                                                                                    }
                                                                                >
                                                                                    <Play className="h-3.5 w-3.5" />
                                                                                </Button>
                                                                            </TooltipTrigger>

                                                                            <TooltipContent>
                                                                                <p>
                                                                                    {t(
                                                                                        'Manage Status'
                                                                                    )}
                                                                                </p>
                                                                            </TooltipContent>
                                                                        </Tooltip>
                                                                    )}

                                                                {auth.user?.permissions?.includes(
                                                                    'view-leave-applications'
                                                                ) && (
                                                                        <Tooltip
                                                                            delayDuration={
                                                                                0
                                                                            }
                                                                        >
                                                                            <TooltipTrigger
                                                                                asChild
                                                                            >
                                                                                <Button
                                                                                    variant="ghost"
                                                                                    size="sm"
                                                                                    className="h-8 w-8 shrink-0 p-0 text-green-600 hover:text-green-700 dark:text-green-400 dark:hover:text-green-300"
                                                                                    onClick={() =>
                                                                                        setViewingItem(
                                                                                            mapToLeaveApplication(
                                                                                                leave
                                                                                            )
                                                                                        )
                                                                                    }
                                                                                >
                                                                                    <Eye className="h-3.5 w-3.5" />
                                                                                </Button>
                                                                            </TooltipTrigger>

                                                                            <TooltipContent>
                                                                                <p>
                                                                                    {t(
                                                                                        'View'
                                                                                    )}
                                                                                </p>
                                                                            </TooltipContent>
                                                                        </Tooltip>
                                                                    )}

                                                            </TooltipProvider>
                                                        </div>
                                                    </div>
                                                )
                                            )
                                        )}

                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Upcoming Leaves */}
                        <Card className="min-w-0 overflow-hidden">
                            <CardHeader className="p-4 sm:p-5">
                                <CardTitle className="flex min-w-0 items-center gap-2 text-base font-semibold sm:text-lg rtl:flex-row-reverse">

                                    <ArrowUpRight className="h-5 w-5 shrink-0 text-green-600 dark:text-green-400" />

                                    <span className="min-w-0 flex-1 truncate">
                                        {t('Upcoming Leaves')}
                                    </span>

                                    {stats.upcoming > 0 && (
                                        <Badge
                                            variant="secondary"
                                            className="shrink-0 bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200"
                                        >
                                            {stats.upcoming}
                                        </Badge>
                                    )}

                                </CardTitle>
                            </CardHeader>

                            <CardContent className="min-w-0 p-4 pt-0 sm:p-5 sm:pt-0">
                                <div className="h-72 overflow-y-auto pr-1 scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800 sm:h-80">
                                    <div className="space-y-3">

                                        {upcomingLeaves.length === 0 ? (
                                            <div className="flex h-40 items-center justify-center text-gray-500 dark:text-gray-400">
                                                <div className="text-center">
                                                    <ArrowUpRight className="mx-auto mb-2 h-10 w-10 text-gray-300 dark:text-gray-600 sm:h-12 sm:w-12" />

                                                    <p className="text-sm">
                                                        {t(
                                                            'No upcoming leaves'
                                                        )}
                                                    </p>
                                                </div>
                                            </div>
                                        ) : (
                                            upcomingLeaves.map(
                                                (leave) => (
                                                    <div
                                                        key={leave.id}
                                                        className="flex min-w-0 items-start gap-2 rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-slate-800 rtl:flex-row-reverse"
                                                    >
                                                        <div className="min-w-0 flex-1 ltr:text-left rtl:text-right">
                                                            <p className="truncate text-sm font-medium text-gray-900 dark:text-gray-100">
                                                                {
                                                                    leave.employeeName
                                                                }
                                                            </p>

                                                            <p className="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400">
                                                                {
                                                                    leave.leaveType
                                                                }
                                                                {' • '}
                                                                {
                                                                    leave.totalDays
                                                                }{' '}
                                                                {t(
                                                                    'days'
                                                                )}
                                                            </p>

                                                            <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                                                {formatDate(
                                                                    leave.startDate
                                                                )}
                                                                {' - '}
                                                                {formatDate(
                                                                    leave.endDate
                                                                )}
                                                            </p>
                                                        </div>

                                                        <div className="shrink-0">
                                                            <TooltipProvider>
                                                                {auth.user?.permissions?.includes(
                                                                    'view-leave-applications'
                                                                ) && (
                                                                        <Tooltip
                                                                            delayDuration={
                                                                                0
                                                                            }
                                                                        >
                                                                            <TooltipTrigger
                                                                                asChild
                                                                            >
                                                                                <Button
                                                                                    variant="ghost"
                                                                                    size="sm"
                                                                                    className="h-8 w-8 shrink-0 p-0 text-green-600 hover:text-green-700 dark:text-green-400 dark:hover:text-green-300"
                                                                                    onClick={() =>
                                                                                        setViewingItem(
                                                                                            mapToLeaveApplication(
                                                                                                leave
                                                                                            )
                                                                                        )
                                                                                    }
                                                                                >
                                                                                    <Eye className="h-3.5 w-3.5" />
                                                                                </Button>
                                                                            </TooltipTrigger>

                                                                            <TooltipContent>
                                                                                <p>
                                                                                    {t(
                                                                                        'View'
                                                                                    )}
                                                                                </p>
                                                                            </TooltipContent>
                                                                        </Tooltip>
                                                                    )}
                                                            </TooltipProvider>
                                                        </div>
                                                    </div>
                                                )
                                            )
                                        )}

                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>

            {/* Modals */}

            <Dialog
                open={modalState.isOpen}
                onOpenChange={closeModal}
            >
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}

                {modalState.mode === 'edit' &&
                    modalState.data && (
                        <EditLeaveApplication
                            leaveapplication={modalState.data}
                            onSuccess={closeModal}
                        />
                    )}
            </Dialog>

            <Dialog
                open={!!viewingItem}
                onOpenChange={() =>
                    setViewingItem(null)
                }
            >
                {viewingItem && (
                    <View leaveapplication={viewingItem} />
                )}
            </Dialog>

            <Dialog
                open={!!statusModalItem}
                onOpenChange={() =>
                    setStatusModalItem(null)
                }
            >
                {statusModalItem && (
                    <StatusUpdate
                        leaveapplication={statusModalItem}
                        onSuccess={() =>
                            setStatusModalItem(null)
                        }
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t(
                    'Delete Leave Application'
                )}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}