import { useState, useEffect } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from "@/components/ui/card";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Check, X, ChevronLeft, ChevronRight, Flag, Umbrella, Coffee, AlertCircle, Timer, User as UserIcon } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Dialog } from "@/components/ui/dialog";
import { SearchInput } from '@/components/ui/search-input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

import Create from './Create';
import Edit from './Edit';
import View from './Show';
import { Attendance, AttendancesIndexProps, AttendanceModalState } from './types';
import { formatDate, formatTime, getImagePath } from '@/utils/helpers';

export default function Index() {
    const { t } = useTranslation();
    const { attendances, auth, employees, shifts, leaves, holidays, workingDays } = usePage<AttendancesIndexProps>().props;
    const [currentMonth, setCurrentMonth] = useState(new Date());
    const [search, setSearch] = useState('');
    const [appliedSearch, setAppliedSearch] = useState('');
    const [modalState, setModalState] = useState<AttendanceModalState>({
        isOpen: false,
        mode: '',
        data: null
    });

    // Initialize currentMonth from URL query parameter
    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        const monthParam = params.get('month');
        
        if (monthParam) {
            try {
                const date = new Date(monthParam);
                if (!isNaN(date.getTime())) {
                    setCurrentMonth(date);
                }
            } catch (e) {
                // If parsing fails, keep default month
            }
        }
    }, []);

    // Calendar helpers
    const getDaysInMonth = (date: Date) => {
        const year = date.getFullYear();
        const month = date.getMonth();
        const daysInMonth = new Date(year, month + 1, 0).getDate();
        return Array.from({ length: daysInMonth }, (_, i) => i + 1);
    };

    const getMonthName = (date: Date) => {
        return date.toLocaleString('default', { month: 'long', year: 'numeric' }).toUpperCase();
    };

    const getDayName = (day: number) => {
        const date = new Date(currentMonth.getFullYear(), currentMonth.getMonth(), day);
        return date.toLocaleString('default', { weekday: 'short' }).toUpperCase();
    };

    const previousMonth = () => {
        const newMonth = new Date(currentMonth.getFullYear(), currentMonth.getMonth() - 1);
        setCurrentMonth(newMonth);
        router.get(route('hrm.attendances.index'), { 
            month: `${newMonth.getFullYear()}-${String(newMonth.getMonth() + 1).padStart(2, '0')}-01`
        }, {
            preserveState: true,
            replace: true
        });
    };

    const nextMonth = () => {
        const newMonth = new Date(currentMonth.getFullYear(), currentMonth.getMonth() + 1);
        setCurrentMonth(newMonth);
        router.get(route('hrm.attendances.index'), { 
            month: `${newMonth.getFullYear()}-${String(newMonth.getMonth() + 1).padStart(2, '0')}-01`
        }, {
            preserveState: true,
            replace: true
        });
    };

    const getLeaveForDay = (employeeId: number, day: number) => {
        const dateStr = `${currentMonth.getFullYear()}-${String(currentMonth.getMonth() + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        return leaves?.find((leave: any) => {
            return leave.employee_id === employeeId && 
                   leave.start_date <= dateStr && 
                   leave.end_date >= dateStr;
        });
    };

    const getHolidayForDay = (day: number) => {
        const dateStr = `${currentMonth.getFullYear()}-${String(currentMonth.getMonth() + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        return holidays?.find((holiday: any) => {
            return holiday.start_date <= dateStr && holiday.end_date >= dateStr;
        });
    };

    const isDayOff = (day: number) => {
        const date = new Date(currentMonth.getFullYear(), currentMonth.getMonth(), day);
        const dayOfWeek = date.getDay(); // 0 = Sunday, 1 = Monday, ..., 6 = Saturday
        // Convert workingDays strings to numbers for comparison
        const workingDaysNumbers = workingDays?.map((d: any) => parseInt(d)) || [];
        return workingDaysNumbers.length > 0 && !workingDaysNumbers.includes(dayOfWeek);
    };

    const getFilteredEmployees = () => {
        let filtered = employees || [];
        if (appliedSearch) {
            filtered = filtered.filter((emp: any) => {
                const name = emp.name || emp.user?.name || '';
                return name.toLowerCase().includes(appliedSearch.toLowerCase());
            });
        }
        return filtered;
    };

    const handleSearch = () => {
        setAppliedSearch(search);
    };

    const handleClearSearch = () => {
        setSearch('');
        setAppliedSearch('');
    };

    const getAttendanceForDay = (employeeId: number, day: number) => {
        const dateStr = `${currentMonth.getFullYear()}-${String(currentMonth.getMonth() + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        const today = new Date().toISOString().split('T')[0];
        
        // For future dates, return undefined (will show FUTURE)
        if (dateStr > today) {
            return undefined;
        }
        
        const attendance = attendances?.data?.find((att: any) => {
            const attDate = att.date ? att.date.split('T')[0] : '';
            return att.employee_id === employeeId && attDate === dateStr;
        });

        // If no attendance record exists for a past date, mark as absent
        if (!attendance) {
            return {
                id: null,
                employee_id: employeeId,
                date: dateStr,
                status: 'absent',
                clock_in: null,
                clock_out: null,
                total_hour: 0,
                break_hour: 0,
                overtime_hours: 0,
                overtime_amount: 0,
                is_late: false,
                is_early: false,
                is_pending: false,
                notes: null,
                user: null,
                shift: null,
            };
        }

        return attendance;
    };

    const getDisplayStatus = (attendance: any) => {
        if (!attendance) return '';
        return attendance.status;
    };

    const getAttendanceIcon = (attendance: any, leave: any, holiday: any, dayOff: boolean, day?: number) => {
        // Priority: Holiday > Half-day Leave > Full Leave > Day Off > Attendance
        let isFutureDate = false;
        if (day !== undefined) {
            const dateStr = `${currentMonth.getFullYear()}-${String(currentMonth.getMonth() + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
            const today = new Date().toISOString().split('T')[0];
            isFutureDate = dateStr > today;
        }

        if (holiday) {
            return <Umbrella className="h-4 w-4 text-yellow-600" />;
        }

        if (leave && leave.is_half_day) {
            // HALF DAY with no attendance record:
            // - Future date: can't be ABSENT yet, just show HALF DAY
            // - Current/past date: HALF DAY + ABSENT
            if (!attendance || attendance.id === null) {
                if (isFutureDate) {
                    return (
                        <div className="flex flex-col items-center">
                            <span className="text-yellow-600 font-bold text-sm">½</span>
                        </div>
                    );
                }
                return (
                    <div className="flex flex-col items-center gap-0.5">
                        <X className="h-4 w-4 text-red-600" />
                        <span className="text-yellow-600 font-bold text-sm">½</span>
                    </div>
                );
            }
            
            const overtime = attendance?.overtime_hours > 0;
            const isLate = attendance?.is_late;
            const isEarly = attendance?.is_early;
            
            if (isLate && isEarly) {
                return (
                    <div className="flex flex-col items-center gap-0.5">
                        <div className="flex items-center gap-0.5">
                            <Check className="h-4 w-4 text-green-600" />
                            <Timer className="h-3 w-3 text-red-600" />
                            <Timer className="h-3 w-3 text-green-600" />
                        </div>
                        <span className="text-yellow-600 font-bold text-sm">½</span>
                    </div>
                );
            }
            
            if (isLate && overtime) {
                return (
                    <div className="flex flex-col items-center gap-0.5">
                        <div className="flex items-center gap-0.5">
                            <Check className="h-4 w-4 text-yellow-600" />
                            <Timer className="h-3 w-3 text-red-600" />
                        </div>
                        <div className="flex items-center gap-0.5">
                            <span className="text-yellow-600 font-bold text-sm">½</span>
                            <span className="text-[10px] text-blue-500">O</span>
                        </div>
                    </div>
                );
            }
            
            if (isLate) {
                return (
                    <div className="flex flex-col items-center gap-0.5">
                        <div className="flex items-center gap-0.5">
                            <Check className="h-4 w-4 text-green-600" />
                            <Timer className="h-3 w-3 text-red-600" />
                        </div>
                        <span className="text-yellow-600 font-bold text-sm">½</span>
                    </div>
                );
            }
            
            if (isEarly) {
                return (
                    <div className="flex flex-col items-center gap-0.5">
                        <div className="flex items-center gap-0.5">
                            <Check className="h-4 w-4 text-green-600" />
                            <Timer className="h-3 w-3 text-green-600" />
                        </div>
                        <span className="text-yellow-600 font-bold text-sm">½</span>
                    </div>
                );
            }
            
            if (overtime) {
                return (
                    <div className="flex flex-col items-center gap-0.5">
                        <Check className="h-4 w-4 text-green-600" />
                        <div className="flex items-center gap-0.5">
                            <span className="text-yellow-600 font-bold text-sm">½</span>
                            <span className="text-[10px] text-blue-500">O</span>
                        </div>
                    </div>
                );
            }
            
            return (
                <div className="flex flex-col items-center">
                    <Check className="h-4 w-4 text-green-600" />
                    <span className="text-yellow-600 font-bold text-sm">½</span>
                </div>
            );
        }
        
        if (leave && !leave.is_half_day) {
            return <Flag className="h-4 w-4 text-red-600" />;
        }
        
        if (dayOff) {
            return <Coffee className="h-4 w-4 text-gray-600" />;
        }
        
        if (!attendance || attendance.id === null) {
            if (isFutureDate) {
                return <span className="text-gray-300">○</span>; // FUTURE
            }
            // Past/current date with no attendance = ABSENT
            return <X className="h-4 w-4 text-red-600" />; // ABSENT
        }
        
        // Check for pending (clock in but no clock out)
        if (attendance.is_pending) {
            return <AlertCircle className="h-4 w-4 text-orange-500" />;
        }
        
        const overtime = attendance.overtime_hours > 0;
        const isLate = attendance.is_late;
        const isEarly = attendance.is_early;
        
        // Show flags based on actual status and timing flags
        if (attendance.status === 'absent' && attendance.id !== null) {
            return (
                <div className="flex flex-col items-center">
                    <div className="flex items-center gap-0.5">
                        <X className="h-4 w-4 text-red-600" />
                    </div>
                </div>
            );
        }
        
        // For present status, show PRESENT with timing flags and overtime
        if (attendance.status === 'present' || (attendance.id && attendance.status !== 'absent')) {
            return (
                <div className="flex flex-col items-center">
                    <div className="flex items-center gap-0.5">
                        <Check className="h-4 w-4 text-green-600" />
                        {isLate && <Timer className="h-3 w-3 text-red-600" />}
                        {isEarly && <Timer className="h-3 w-3 text-green-600" />}
                    </div>
                    {overtime && <span className="text-[10px] text-blue-500">O</span>}
                </div>
            );
        }
        
        // Default ABSENT for no record
        return (
            <div className="flex flex-col items-center">
                <X className="h-4 w-4 text-red-600" />
            </div>
        );
    };



    const calculateMonthlyTotal = (employeeId: number) => {
        const days = getDaysInMonth(currentMonth);
        let total = 0;
        
        days.forEach(day => {
            const leave = getLeaveForDay(employeeId, day);
            const holiday = getHolidayForDay(day);
            const dayOff = isDayOff(day);
            
            // Skip holidays, day-offs, and full-day leaves
            if (holiday || dayOff || (leave && !leave.is_half_day)) {
                return;
            }
            
            // For half-day leaves, use the employee's actual clocked hours for the worked
            // half if an attendance record exists; otherwise fall back to a flat
            // half-shift estimate (e.g. leave approved but the half hasn't been worked yet).
            if (leave?.is_half_day) {
                const attendance = getAttendanceForDay(employeeId, day);
                if (attendance && attendance.id !== null && attendance.total_hour) {
                    total += parseFloat(attendance.total_hour);
                } else {
                    const employee = employees?.find((e: any) => e.id === employeeId);
                    const employeeShift = employee?.shift || shifts?.[0];
                    const shiftHours = employeeShift?.working_hours || 8;
                    total += shiftHours / 2;
                }
            } else {
                const attendance = getAttendanceForDay(employeeId, day);
                if (attendance?.total_hour) {
                    total += parseFloat(attendance.total_hour);
                }
            }
        });
        return total.toFixed(1);
    };



    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'hrm.attendances.destroy',
        defaultMessage: t('Are you sure you want to delete this attendance?')
    });

    const openModal = (mode: 'add' | 'edit' | 'view', data: Attendance | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
        // Reload data for the selected month
        router.get(route('hrm.attendances.index'), { 
            month: `${currentMonth.getFullYear()}-${String(currentMonth.getMonth() + 1).padStart(2, '0')}-01`
        }, {
            preserveState: false,
        });
    };


    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('HRM'), url: route('hrm.index') },
                { label: t('Attendances') }
            ]}
            pageTitle={t('Manage Attendances')}
            pageActions={
                <TooltipProvider>
                    {auth.user?.permissions?.includes('create-attendances') && (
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
            <Head title={t('Attendances')} />

            {/* Main Content Card */}
            <Card className="shadow-sm">
                {/* Calendar Content */}
                <CardContent className="p-0">
                    <div className="p-6">
                            {/* Search, Month & Year Dropdowns */}
                            <div className="flex flex-col gap-4 mb-4 md:flex-row md:items-center md:justify-between">
                                <div className="w-full md:max-w-sm">
                                    <SearchInput
                                        value={search}
                                        onChange={(value) => setSearch(value)}
                                        onSearch={handleSearch}
                                        placeholder={t('Search employee...')}
                                    />
                                </div>
                                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                                    <div className="flex-1 sm:flex-none sm:w-44">
                                        <Select
                                            value={currentMonth.getMonth().toString()}
                                            onValueChange={(value) => {
                                                const monthIndex = parseInt(value);
                                                const newMonth = new Date(currentMonth.getFullYear(), monthIndex);
                                                setCurrentMonth(newMonth);
                                                router.get(route('hrm.attendances.index'), {
                                                    month: `${newMonth.getFullYear()}-${String(newMonth.getMonth() + 1).padStart(2, '0')}-01`
                                                }, {
                                                    preserveState: true,
                                                    replace: true
                                                });
                                            }}
                                        >
                                            <SelectTrigger>
                                                <SelectValue placeholder={t('Select Month')} />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {Array.from({ length: 12 }, (_, i) => (
                                                    <SelectItem key={i} value={i.toString()}>
                                                        {new Date(2024, i, 1).toLocaleString('default', { month: 'long' })}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="flex-1 sm:flex-none sm:w-28">
                                        <Select
                                            value={currentMonth.getFullYear().toString()}
                                            onValueChange={(value) => {
                                                const year = parseInt(value);
                                                const newMonth = new Date(year, currentMonth.getMonth());
                                                setCurrentMonth(newMonth);
                                                router.get(route('hrm.attendances.index'), {
                                                    month: `${newMonth.getFullYear()}-${String(newMonth.getMonth() + 1).padStart(2, '0')}-01`
                                                }, {
                                                    preserveState: true,
                                                    replace: true
                                                });
                                            }}
                                        >
                                            <SelectTrigger>
                                                <SelectValue placeholder={t('Select Year')} />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {Array.from({ length: 11 }, (_, i) => {
                                                    const year = 2017 + i;
                                                    return (
                                                        <SelectItem key={year} value={year.toString()}>
                                                            {year}
                                                        </SelectItem>
                                                    );
                                                })}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                </div>
                            </div>

                            {/* Calendar Header */}
                            <div className="flex flex-col gap-3 mb-6 sm:flex-row sm:items-center sm:justify-between">
                                <h2 className="text-base sm:text-lg font-semibold text-green-600 truncate">
                                    {t('Attendance Report')}: {getMonthName(currentMonth)}
                                </h2>
                                <div className="flex items-center gap-2">
                                    <Button variant="outline" size="sm" onClick={previousMonth}>
                                        <ChevronLeft className="h-4 w-4" />
                                    </Button>
                                    <Button variant="outline" size="sm" onClick={nextMonth}>
                                        <ChevronRight className="h-4 w-4" />
                                    </Button>
                                </div>
                            </div>

                            {/* Legend */}
                            <div className="grid grid-cols-2 gap-2 mb-6 text-xs sm:grid-cols-3 md:grid-cols-4 lg:flex lg:flex-wrap lg:gap-4">
                                <div className="flex items-center gap-1">
                                    <Check className="h-3 w-3 text-green-600 flex-shrink-0" />
                                    <span className="text-gray-600 truncate">{t('Present')}</span>
                                </div>
                                <div className="flex items-center gap-1">
                                    <X className="h-3 w-3 text-red-600 flex-shrink-0" />
                                    <span className="text-gray-600 truncate">{t('Absent')}</span>
                                </div>
                                <div className="flex items-center gap-1">
                                    <span className="text-yellow-600 font-bold flex-shrink-0">½</span>
                                    <span className="text-gray-600 truncate">{t('Half Day')}</span>
                                </div>
                                <div className="flex items-center gap-1">
                                    <Flag className="h-3 w-3 text-red-600 flex-shrink-0" />
                                    <span className="text-gray-600 truncate">{t('On Leave')}</span>
                                </div>
                                <div className="flex items-center gap-1">
                                    <Umbrella className="h-3 w-3 text-yellow-600 flex-shrink-0" />
                                    <span className="text-gray-600 truncate">{t('Holiday')}</span>
                                </div>
                                <div className="flex items-center gap-1">
                                    <Coffee className="h-3 w-3 text-gray-600 flex-shrink-0" />
                                    <span className="text-gray-600 truncate">{t('Day Off')}</span>
                                </div>
                                <div className="flex items-center gap-1">
                                    <span className="text-gray-400 flex-shrink-0">○</span>
                                    <span className="text-gray-600 truncate">{t('Future')}</span>
                                </div>
                                <div className="flex items-center gap-1">
                                    <AlertCircle className="h-3 w-3 text-gray-400 flex-shrink-0" />
                                    <span className="text-gray-600 truncate">{t('Pending')}</span>
                                </div>
                                <div className="flex items-center gap-1">
                                    <Timer className="h-3 w-3 text-red-600 flex-shrink-0" />
                                    <span className="text-gray-600 truncate">{t('Late')}</span>
                                </div>
                                <div className="flex items-center gap-1">
                                    <Timer className="h-3 w-3 text-green-600 flex-shrink-0" />
                                    <span className="text-gray-600 truncate">{t('Early')}</span>
                                </div>
                                <div className="flex items-center gap-1">
                                    <Timer className="h-3 w-3 text-blue-600 flex-shrink-0" />
                                    <span className="text-gray-600 truncate">{t('Overtime')}</span>
                                </div>
                            </div>

                            {/* Calendar Grid - Fixed width with horizontal scroll */}
                            <div className="w-full overflow-auto border border-gray-200 dark:border-slate-700 rounded-lg max-h-[600px]">
                                <table className="border-collapse text-xs" style={{ minWidth: '100%' }}>
                                    <thead>
                                        <tr className="bg-gray-50 dark:bg-slate-700">
                                            <th className="border border-gray-200 dark:border-slate-600 p-2 text-left font-semibold text-gray-700 dark:text-gray-200 sticky top-0 left-0 bg-gray-50 dark:bg-slate-700 z-30 min-w-[140px] sm:min-w-[180px]">
                                                {t('Employee')}
                                            </th>
                                            {getDaysInMonth(currentMonth).map(day => (
                                                <th key={day} className="border border-gray-200 dark:border-slate-600 p-1 sm:p-2 text-center min-w-[40px] sm:min-w-[48px] sticky top-0 bg-gray-50 dark:bg-slate-700 z-20">
                                                    <div className="font-semibold text-gray-900 dark:text-gray-100 text-xs sm:text-sm">{day}</div>
                                                    <div className="text-[9px] sm:text-[10px] text-gray-500 dark:text-gray-400 font-normal">{getDayName(day)}</div>
                                                </th>
                                            ))}
                                            <th className="border border-gray-200 dark:border-slate-600 p-1 sm:p-2 text-center font-semibold text-gray-700 dark:text-gray-200 sticky top-0 right-0 bg-gray-50 dark:bg-slate-700 z-20 min-w-[50px] sm:min-w-[60px]">
                                                {t('Total')}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {getFilteredEmployees()?.length === 0 ? (
                                            <tr>
                                                <td colSpan={getDaysInMonth(currentMonth).length + 2} className="border border-gray-200 dark:border-slate-600 p-8 text-center">
                                                    <div className="flex flex-col items-center gap-2 text-gray-500 dark:text-gray-400">
                                                        <AlertCircle className="h-12 w-12 text-gray-400 dark:text-gray-500" />
                                                        <p className="text-lg font-medium">{t('No employees found')}</p>
                                                        {(search || appliedSearch) && (
                                                            <Button variant="outline" size="sm" onClick={handleClearSearch} className="mt-2">
                                                                {t('Clear search')}
                                                            </Button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            getFilteredEmployees()?.map((employee: any) => (
                                            <tr key={employee.id} className="hover:bg-gray-50 dark:hover:bg-slate-700/50">
                                                <td className="border border-gray-200 dark:border-slate-600 p-2 sm:p-3 sticky left-0 bg-white dark:bg-slate-800 z-10 min-w-[140px] sm:min-w-[180px] cursor-pointer" onClick={() => {
                                                    if (employee.employee_record_id) {
                                                        router.get(route('hrm.employees.show', employee.employee_record_id));
                                                    }
                                                }}>
                                                    <div className="flex items-center gap-2 sm:gap-3">
                                                        <div className="h-7 w-7 sm:h-8 sm:w-8 rounded-lg overflow-hidden bg-gray-100 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 flex items-center justify-center flex-shrink-0">
                                                            {employee.avatar || employee.user?.avatar ? (
                                                                <img
                                                                    src={getImagePath(employee.avatar || employee.user?.avatar)}
                                                                    alt="Avatar"
                                                                    className="w-full h-full object-cover"
                                                                />
                                                            ) : (
                                                                <UserIcon className="w-3 h-3 sm:w-4 sm:h-4 text-gray-400 dark:text-gray-500" />
                                                            )}
                                                        </div>
                                                        <div className="min-w-0">
                                                            <div className="font-semibold text-gray-900 dark:text-gray-100 truncate text-xs sm:text-sm">{employee.name || employee.user?.name}</div>
                                                            <div className="text-[9px] sm:text-[10px] text-gray-500 dark:text-gray-400 truncate">{employee.designation?.designation_name || 'N/A'}</div>
                                                        </div>
                                                    </div>
                                                </td>
                                                {getDaysInMonth(currentMonth).map(day => {
                                                    const attendance = getAttendanceForDay(employee.id, day);
                                                    const leave = getLeaveForDay(employee.id, day);
                                                    const holiday = getHolidayForDay(day);
                                                    const dayOff = isDayOff(day);
                                                    
                                                    return (
                                                        <td key={day} className="border border-gray-200 dark:border-slate-600 p-1 sm:p-2 text-center min-w-[40px] sm:min-w-[48px] bg-white dark:bg-slate-800">
                                                            <TooltipProvider>
                                                                <Tooltip delayDuration={0}>
                                                                    <TooltipTrigger asChild>
                                                                        <div 
                                                                            className="cursor-pointer flex justify-center items-center h-5 sm:h-6 hover:bg-gray-100 dark:hover:bg-slate-700 rounded"
                                                                            onClick={() => {
                                                                                if (attendance && attendance.id && auth.user?.permissions?.includes('edit-attendances')) {
                                                                                    openModal('edit', attendance);
                                                                                }
                                                                            }}
                                                                        >
                                                                            {getAttendanceIcon(attendance, leave, holiday, dayOff, day)}
                                                                        </div>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent>
                                                                        <div className="text-xs">
                                                                            {holiday && (
                                                                                <>
                                                                                    <p><strong>{t('Holiday')}:</strong> {holiday.name}</p>
                                                                                    <p><strong>{t('Date')}:</strong> {formatDate(holiday.start_date)} - {formatDate(holiday.end_date)}</p>
                                                                                </>
                                                                            )}
                                                                            {leave && !holiday && (
                                                                                <>
                                                                                    <p><strong>{t('On leave')}</strong></p>
                                                                                    <p><strong>{t('Type')}:</strong> {leave.leave_type?.name || t('Leave')}</p>
                                                                                    {leave.is_half_day && (
                                                                                        <p><strong>{t('Half day')}:</strong> {leave.half_day_type ? (leave.half_day_type.charAt(0).toUpperCase() + leave.half_day_type.slice(1)) : 'N/A'}</p>
                                                                                    )}
                                                                                    <p><strong>{t('Date')}:</strong> {formatDate(leave.start_date)} - {formatDate(leave.end_date)}</p>
                                                                                    {attendance && leave.is_half_day && attendance.id && (
                                                                                        <>
                                                                                            <p><strong>{t('Clock in')}:</strong> {attendance.clock_in ? formatTime(attendance.clock_in) : '-'}</p>
                                                                                            <p><strong>{t('Clock out')}:</strong> {attendance.clock_out ? formatTime(attendance.clock_out) : '-'}</p>
                                                                                            <p><strong>{t('Total hours')}:</strong> {attendance.total_hour || 0}h</p>
                                                                                            {attendance.overtime_hours > 0 && (
                                                                                                <p><strong>{t('Overtime')}:</strong> {attendance.overtime_hours}h</p>
                                                                                            )}
                                                                                        </>
                                                                                    )}
                                                                                </>
                                                                            )}
                                                                            {dayOff && !leave && !holiday && (
                                                                                <p><strong>{t('Day off')}</strong> ({t('Non-working day')})</p>
                                                                            )}
                                                                            {attendance && !leave && !holiday && !dayOff && (
                                                                                <>
                                                                                    <p><strong>{t('Date')}:</strong> {formatDate(attendance.date)}</p>
                                                                                    <p><strong>{t('Status')}:</strong> {getDisplayStatus(attendance)}</p>
                                                                                    {attendance.is_pending && (
                                                                                        <p className="text-orange-500"><strong>{t('Status')}:</strong> {t('Pending')} ({t('No clock out')})</p>
                                                                                    )}
                                                                                    {attendance.is_late && (
                                                                                        <p className="text-red-500"><strong>{t('Late entry')}</strong></p>
                                                                                    )}
                                                                                    {attendance.is_early && (
                                                                                        <p className="text-green-500"><strong>{t('Early exit')}</strong></p>
                                                                                    )}
                                                                                    <p><strong>{t('Clock in')}:</strong> {attendance.clock_in ? formatTime(attendance.clock_in) : '-'}</p>
                                                                                    <p><strong>{t('Clock out')}:</strong> {attendance.clock_out ? formatTime(attendance.clock_out) : '-'}</p>
                                                                                    <p><strong>{t('Total hours')}:</strong> {attendance.total_hour || 0}h</p>
                                                                                    {attendance.overtime_hours > 0 && (
                                                                                        <p><strong>{t('Overtime')}:</strong> {attendance.overtime_hours}h</p>
                                                                                    )}
                                                                                    {auth.user?.permissions?.includes('edit-attendances') && attendance.id && (
                                                                                        <p className="mt-2 text-blue-500">{t('Click to edit')}</p>
                                                                                    )}
                                                                                </>
                                                                            )}
                                                                            {!attendance && !leave && !holiday && !dayOff && (
                                                                                <p>{t('No record')}</p>
                                                                            )}
                                                                        </div>
                                                                    </TooltipContent>
                                                                </Tooltip>
                                                            </TooltipProvider>
                                                        </td>
                                                    );
                                                })}
                                                <td className="border border-gray-200 dark:border-slate-600 p-1 sm:p-2 text-center sticky right-0 bg-white dark:bg-slate-800 z-10 min-w-[50px] sm:min-w-[60px]">
                                                    <div className="font-semibold text-green-600 dark:text-green-400 text-xs sm:text-sm">{calculateMonthlyTotal(employee.id)}</div>
                                                    <div className="text-[9px] sm:text-[10px] text-gray-500 dark:text-gray-400">
                                                        /{(() => {
                                                            const days = getDaysInMonth(currentMonth);
                                                            let totalWorkingHours = 0;
                                                            const employee_data = employees?.find((e: any) => e.id === employee.id);
                                                            const employeeShift = employee_data?.shift || shifts?.[0];
                                                            const shiftHours = employeeShift?.working_hours || 8;
                                                            const today = new Date().toISOString().split('T')[0];

                                                            days.forEach(day => {
                                                                const dateStr = `${currentMonth.getFullYear()}-${String(currentMonth.getMonth() + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
                                                                // Don't count expected hours for days that haven't happened yet
                                                                if (dateStr > today) {
                                                                    return;
                                                                }

                                                                const leave = getLeaveForDay(employee.id, day);
                                                                const holiday = getHolidayForDay(day);
                                                                const dayOff = isDayOff(day);

                                                                if (!holiday && !dayOff) {
                                                                    if (leave?.is_half_day) {
                                                                        totalWorkingHours += shiftHours / 2;
                                                                    } else if (!leave) {
                                                                        totalWorkingHours += shiftHours;
                                                                    }
                                                                }
                                                            });
                                                            return totalWorkingHours.toFixed(1);
                                                        })()}
                                                    </div>
                                                </td>
                                            </tr>
                                        )))
                                        }
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </CardContent>
                </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <Edit
                        attendance={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
                {modalState.mode === 'view' && modalState.data && (
                    <View
                        attendance={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Attendance')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
