import { useState, useMemo, useEffect } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { formatDate, getImagePath } from '@/utils/helpers';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit, Trash2, Clock, Folder, FileText, ChevronLeft, ChevronRight, User, CalendarOff, Umbrella } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Popover, PopoverTrigger, PopoverContent } from '@/components/ui/popover';
import { FilterButton } from '@/components/ui/filter-button';
import { SearchInput } from "@/components/ui/search-input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { Dialog } from '@/components/ui/dialog';
import NoRecordsFound from '@/components/no-records-found';
import Create from './Create';
import EditTimesheet from './Edit';

const parseYYYYMMDD = (dateStr: string) => {
    if (!dateStr) return null;
    const clean = dateStr.split('T')[0]; // strip time/timezone
    const parts = clean.split('-');
    if (parts.length === 3) {
        const year = parseInt(parts[0], 10);
        const month = parseInt(parts[1], 10) - 1; // 0-indexed month
        const day = parseInt(parts[2], 10);
        if (!isNaN(year) && !isNaN(month) && !isNaN(day)) {
            return { year, month, day };
        }
    }
    return null;
};

interface Timesheet {
    id: number;
    user: { id: number; name: string; avatar?: string };
    project_name?: string;
    task_name?: string;
    date: string;
    hours: number;
    minutes: number;
    notes?: string;
    type: 'clock_in_out' | 'project' | 'manual';
    formatted_time: string;
}

interface TimesheetIndexProps {
    timesheets: {
        data: Timesheet[];
        links: any;
        meta: any;
    };
    hasHRM: boolean;
    hasTaskly: boolean;
    auth: any;
    users: Array<{ id: number; name: string }>;
    projects: Array<{ id: number; name: string }>;
    workingDays?: number[];
    employeeLeaves?: Record<number, Record<number, string>>;
    holidays?: Record<number, string>; // day => holiday name
}

interface TimesheetFilters {
    search: string;
    type: string;
    date: string;
    user_id: string;
}

interface TimesheetModalState {
    isOpen: boolean;
    mode: string;
    data: Timesheet | null;
}

export default function Index() {
    const { t } = useTranslation();
    const { timesheets, hasHRM, hasTaskly, auth, users, projects, workingDays, employeeLeaves, holidays } = usePage<TimesheetIndexProps>().props;
    const urlParams = useMemo(() => new URLSearchParams(window.location.search), [window.location.search]);

    const [filters, setFilters] = useState<TimesheetFilters>({
        search: urlParams.get('search') || '',
        type: urlParams.get('type') || '',
        date: urlParams.get('date') || '',
        user_id: urlParams.get('user_id') || ''
    });

    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [viewMode] = useState<'list'>('list');
    const [showFilters, setShowFilters] = useState(false);
    const [currentMonth, setCurrentMonth] = useState(() => {
        const monthParam = urlParams.get('month');
        return monthParam ? new Date(monthParam + 'T00:00:00') : new Date();
    });
    const [modalState, setModalState] = useState<TimesheetModalState>({
        isOpen: false,
        mode: '',
        data: null
    });
    const [hoveredCell, setHoveredCell] = useState<string | null>(null);

    const { year, month } = useMemo(() => {
        // Use currentMonth state as the primary source
        return {
            year: currentMonth.getFullYear(),
            month: currentMonth.getMonth()
        };
    }, [currentMonth]);

    const monthNames = useMemo(() => [
        t('January'), t('February'), t('March'), t('April'), t('May'), t('June'),
        t('July'), t('August'), t('September'), t('October'), t('November'), t('December')
    ], [t]);
    const monthName = monthNames[month];

    const daysInMonth = useMemo(() => {
        return new Date(year, month + 1, 0).getDate();
    }, [year, month]);

    const lastDayToShow = useMemo(() => {
        const today = new Date();
        const isCurrentMonth = year === today.getFullYear() && month === today.getMonth();
        return isCurrentMonth ? today.getDate() : daysInMonth;
    }, [year, month, daysInMonth]);

    const daysArray = useMemo(() => {
        const arr = [];
        const dayLabels = [t('SUN'), t('MON'), t('TUE'), t('WED'), t('THU'), t('FRI'), t('SAT')];
        for (let d = 1; d <= lastDayToShow; d++) {
            const date = new Date(year, month, d);
            const dayOfWeek = date.getDay();
            const isNonWorking = hasHRM && (workingDays ?? []).length > 0
                ? !(workingDays ?? []).includes(dayOfWeek)
                : dayOfWeek === 0;
            arr.push({ day: d, label: dayLabels[dayOfWeek], isNonWorking });
        }
        return arr;
    }, [year, month, lastDayToShow, t, hasHRM, workingDays]);

    const getCellTotals = (entries: Timesheet[]) => {
        let totalMinutes = 0;
        entries.forEach(e => {
            totalMinutes += (e.hours || 0) * 60 + (e.minutes || 0);
        });
        const hours = Math.floor(totalMinutes / 60);
        const minutes = totalMinutes % 60;
        return { hours, minutes, totalMinutes };
    };

    const getCellColorClass = (totalMinutes: number) => {
        if (totalMinutes === 0) return 'text-slate-300 dark:text-zinc-600';
        return 'text-slate-700 dark:text-slate-200 font-semibold';
    };

    const getTotalColorClass = (totalMinutes: number) => {
        if (totalMinutes === 0) return 'text-slate-300 dark:text-zinc-600';
        return 'text-blue-600 dark:text-blue-400 font-bold';
    };

    const formatMinutes = (totalMinutes: number) => {
        if (totalMinutes === 0) return '-';
        const hours = Math.floor(totalMinutes / 60);
        const minutes = totalMinutes % 60;
        if (minutes === 0) {
            return `${hours}h`;
        }
        return `${hours}h ${minutes}m`;
    };

    const groupedTimesheets = useMemo(() => {
        const groups: Record<number, { user: { id: number; name: string }; days: Record<number, Timesheet[]> }> = {};

        timesheets?.data?.forEach(ts => {
            const dateOnly = ts.date ? ts.date.split('T')[0] : '';
            const parts = dateOnly.split('-');
            if (parts.length === 3) {
                const tsYear = parseInt(parts[0], 10);
                const tsMonth = parseInt(parts[1], 10) - 1;
                const tsDay = parseInt(parts[2], 10);

                if (tsYear === year && tsMonth === month) {
                    const userId = ts.user.id;
                    if (!groups[userId]) groups[userId] = { user: ts.user, days: {} };
                    if (!groups[userId].days[tsDay]) groups[userId].days[tsDay] = [];
                    groups[userId].days[tsDay].push(ts);
                }
            }
        });

        return Object.values(groups);
    }, [timesheets, year, month]);

    const dailyTotals = useMemo(() => {
        const totals: Record<number, number> = {};
        const visibleDays = new Set(daysArray.filter(d => !d.isNonWorking).map(d => d.day));

        groupedTimesheets.forEach(group => {
            Object.entries(group.days).forEach(([dayStr, entries]) => {
                const day = parseInt(dayStr);
                if (!visibleDays.has(day)) return;
                const holidayName = (holidays ?? {})[day];
                const leaveType = (employeeLeaves ?? {})?.[group.user.id]?.[day];
                if (holidayName || leaveType) return;
                const { totalMinutes } = getCellTotals(entries);
                totals[day] = (totals[day] || 0) + totalMinutes;
            });
        });

        return totals;
    }, [groupedTimesheets, daysArray, holidays, employeeLeaves]);

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'timesheet.destroy',
        defaultMessage: t('Are you sure you want to delete this timesheet?')
    });

    const handleFilter = () => {
        router.get(route('timesheet.index'), { ...filters, sort: sortField, direction: sortDirection, view: viewMode }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({ search: '', type: '', date: '', user_id: '' });
        router.get(route('timesheet.index'), { view: viewMode });
    };

    // Calendar helpers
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
        router.get(route('timesheet.index'), {
            ...filters,
            sort: sortField,
            direction: sortDirection,
            view: viewMode,
            month: `${newMonth.getFullYear()}-${String(newMonth.getMonth() + 1).padStart(2, '0')}-01`
        }, {
            preserveState: true,
            replace: true
        });
    };

    const nextMonth = () => {
        const newMonth = new Date(currentMonth.getFullYear(), currentMonth.getMonth() + 1);
        setCurrentMonth(newMonth);
        router.get(route('timesheet.index'), {
            ...filters,
            sort: sortField,
            direction: sortDirection,
            view: viewMode,
            month: `${newMonth.getFullYear()}-${String(newMonth.getMonth() + 1).padStart(2, '0')}-01`
        }, {
            preserveState: true,
            replace: true
        });
    };

    const openModal = (mode: 'add' | 'edit', data: Timesheet | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };


    return (
        <TooltipProvider>
            <AuthenticatedLayout
                breadcrumbs={[{ label: t('Timesheet') }]}
                pageTitle={t('Manage Timesheet')}
                pageActions={
                    <div className="flex gap-2">
                        {auth.user?.permissions?.includes('create-timesheet') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => openModal('add')}>
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Create')}</p></TooltipContent>
                            </Tooltip>
                        )}
                    </div>
                }
            >
                <Head title={t('Timesheet')} />

                <Card className="shadow-sm">

                    <CardContent className="p-0">
                        <div className="flex flex-col w-full bg-white dark:bg-zinc-950">
                            {/* Month/Year Controls and Legend */}
                            <div className="p-4 border-b bg-gray-50/50 dark:bg-zinc-900/50">
                                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                                    <h2 className="text-lg font-semibold uppercase text-green-600 dark:text-slate-300 whitespace-nowrap">
                                        {t('Timesheet')} {getMonthName(currentMonth)}
                                    </h2>
                                    <div className="flex items-center gap-2 flex-wrap">
                                        <div className="w-36">
                                            <Select
                                                value={currentMonth.getMonth().toString()}
                                                onValueChange={(value) => {
                                                    const monthIndex = parseInt(value);
                                                    const newMonth = new Date(currentMonth.getFullYear(), monthIndex);
                                                    setCurrentMonth(newMonth);
                                                    router.get(route('timesheet.index'), {
                                                        ...filters,
                                                        sort: sortField,
                                                        direction: sortDirection,
                                                        view: viewMode,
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
                                        <div className="w-28">
                                            <Select
                                                value={currentMonth.getFullYear().toString()}
                                                onValueChange={(value) => {
                                                    const year = parseInt(value);
                                                    const newMonth = new Date(year, currentMonth.getMonth());
                                                    setCurrentMonth(newMonth);
                                                    router.get(route('timesheet.index'), {
                                                        ...filters,
                                                        sort: sortField,
                                                        direction: sortDirection,
                                                        view: viewMode,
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
                                        <Button variant="outline" size="sm" onClick={previousMonth}>
                                            <ChevronLeft className="h-4 w-4" />
                                        </Button>
                                        <Button variant="outline" size="sm" onClick={nextMonth}>
                                            <ChevronRight className="h-4 w-4" />
                                        </Button>
                                    </div>
                                </div>

                                {/* Legend */}
                                <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs mt-3">
                                    {hasHRM && (
                                        <>
                                            <div className="flex items-center gap-1.5">
                                                <CalendarOff className="h-3 w-3 text-orange-400 flex-shrink-0" />
                                                <span className="text-gray-600 dark:text-gray-400">{t('Leave')}</span>
                                            </div>
                                            <div className="flex items-center gap-1.5">
                                                <Umbrella className="h-3 w-3 text-red-400 flex-shrink-0" />
                                                <span className="text-gray-600 dark:text-gray-400">{t('Holiday')}</span>
                                            </div>
                                        </>
                                    )}
                                </div>

                            </div>

                            {/* Matrix Table */}
                            <div className="overflow-x-auto scrollbar-thin scrollbar-thumb-gray-300 dark:scrollbar-thumb-zinc-700 scrollbar-track-transparent w-full">
                                <table className="w-full border-collapse">
                                    <thead>
                                        <tr className="bg-slate-50 dark:bg-zinc-900/50 border-b border-slate-200 dark:border-zinc-800">
                                            <th className="sticky left-0 z-10 bg-slate-50 dark:bg-zinc-900 p-3 text-left text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider min-w-[170px] border-r border-slate-200 dark:border-zinc-800 shadow-[2px_0_5px_-2px_rgba(0,0,0,0.05)]">
                                                {t('Employee')}
                                            </th>
                                            {daysArray.map(({ day, label, isNonWorking }) => {
                                                const holidayName = (holidays ?? {})[day];
                                                return (
                                                    <th
                                                        key={day}
                                                        className={`p-1 text-center text-xs font-semibold border-r border-slate-200 dark:border-zinc-800 min-w-[46px] ${holidayName ? 'bg-red-50 dark:bg-red-950/20 text-red-500 dark:text-red-400' :
                                                            isNonWorking ? 'bg-slate-100/60 dark:bg-zinc-900/20 text-slate-400 dark:text-slate-600' : 'text-slate-600 dark:text-slate-400'
                                                            }`}
                                                    >
                                                        <div className="font-mono text-sm">{day}</div>
                                                        <div className="text-[9px] font-medium uppercase tracking-wider opacity-75">{label}</div>
                                                        {holidayName && (
                                                            <Tooltip delayDuration={0}>
                                                                <TooltipTrigger asChild>
                                                                    <div className="flex justify-center mt-0.5">
                                                                        <Umbrella className="h-2.5 w-2.5 text-rose-400" />
                                                                    </div>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{holidayName}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                    </th>
                                                );
                                            })}
                                            <th className="p-1 text-center text-xs font-semibold border-r border-slate-200 dark:border-zinc-800 min-w-[60px] text-blue-700 dark:text-blue-400 bg-blue-50 dark:bg-blue-950/30">
                                                <div className="font-mono text-sm">{t('Total')}</div>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-zinc-800 bg-white dark:bg-zinc-950">
                                        {groupedTimesheets.length > 0 ? (
                                            groupedTimesheets.map((group) => (
                                                <tr key={group.user.id} className="hover:bg-slate-50/70 dark:hover:bg-zinc-900/20 transition-colors">
                                                    <td className="sticky left-0 z-10 bg-white dark:bg-zinc-950 hover:bg-slate-50 dark:hover:bg-zinc-900 p-2 border-r border-slate-200 dark:border-zinc-800 shadow-[2px_0_5px_-2px_rgba(0,0,0,0.05)] min-w-[170px]">
                                                        <div className="flex items-center gap-2">
                                                            <div className="h-8 w-8 rounded-full overflow-hidden bg-primary/10 flex items-center justify-center font-bold text-primary text-[11px] uppercase flex-shrink-0">
                                                                {group.user.avatar ? (
                                                                    <img src={getImagePath(group.user.avatar)} alt={group.user.name} className="w-full h-full object-cover" />
                                                                ) : (
                                                                    <span>{group.user.name.split(' ').map(n => n[0]).slice(0, 2).join('')}</span>
                                                                )}
                                                            </div>
                                                            <div className="min-w-0">
                                                                <div className="text-xs font-semibold text-gray-900 dark:text-gray-100 truncate" title={group.user.name}>
                                                                    {group.user.name}
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    {daysArray.map(({ day, label, isNonWorking }) => {
                                                        const entries = group.days[day] || [];
                                                        const { totalMinutes } = getCellTotals(entries);
                                                        const formatted = formatMinutes(totalMinutes);
                                                        const colorClass = getCellColorClass(totalMinutes);
                                                        const leaveType = (employeeLeaves ?? {})?.[group.user.id]?.[day];
                                                        const holidayName = (holidays ?? {})[day];

                                                        return (
                                                            <td
                                                                key={day}
                                                                className={`p-0 text-center border-r border-slate-200 dark:border-zinc-800 min-w-[46px] h-auto ${holidayName ? 'bg-red-50/60 dark:bg-red-950/10' :
                                                                    isNonWorking ? 'bg-slate-50/60 dark:bg-zinc-900/10' : ''
                                                                    }`}
                                                            >
                                                                {holidayName ? (
                                                                    <Tooltip delayDuration={0}>
                                                                        <TooltipTrigger asChild>
                                                                            <div className="w-full min-h-[44px] flex flex-col items-center justify-center cursor-default">
                                                                                <Umbrella className="h-3.5 w-3.5 text-red-400 dark:text-red-500" />
                                                                                <span className="text-[9px] text-red-400 dark:text-red-500 leading-tight mt-0.5 max-w-[40px] truncate">{holidayName}</span>
                                                                            </div>
                                                                        </TooltipTrigger>
                                                                        <TooltipContent><p>{holidayName}</p></TooltipContent>
                                                                    </Tooltip>
                                                                ) : isNonWorking ? (
                                                                    <span className="text-slate-300 dark:text-zinc-700 font-bold">-</span>
                                                                ) : leaveType ? (
                                                                    <Tooltip delayDuration={0}>
                                                                        <TooltipTrigger asChild>
                                                                            <div className="w-full min-h-[44px] flex flex-col items-center justify-center bg-amber-50/70 dark:bg-amber-950/20 cursor-default">
                                                                                <CalendarOff className="h-3.5 w-3.5 text-amber-500 dark:text-amber-400" />
                                                                                <span className="text-[9px] text-amber-500 dark:text-amber-400 leading-tight mt-0.5 max-w-[40px] truncate">{leaveType}</span>
                                                                            </div>
                                                                        </TooltipTrigger>
                                                                        <TooltipContent><p>{leaveType}</p></TooltipContent>
                                                                    </Tooltip>
                                                                ) : entries.length > 0 ? (
                                                                    <Popover open={hoveredCell === `${group.user.id}-${day}`} onOpenChange={() => { }}>
                                                                        <PopoverTrigger asChild>
                                                                            <button
                                                                                type="button"
                                                                                onMouseEnter={() => setHoveredCell(`${group.user.id}-${day}`)}
                                                                                onMouseLeave={() => setHoveredCell(null)}
                                                                                className={`w-full h-full min-h-[44px] flex flex-col items-center justify-center transition-colors hover:bg-slate-100/60 dark:hover:bg-zinc-800/40 outline-none px-0.5 py-1 ${colorClass}`}
                                                                            >
                                                                                <span className="text-[11px] font-bold font-mono leading-tight">{Math.floor(totalMinutes / 60)}h</span>
                                                                                {totalMinutes % 60 > 0 && <span className="text-[10px] font-mono leading-none opacity-75">{totalMinutes % 60}m</span>}
                                                                            </button>
                                                                        </PopoverTrigger>
                                                                        <PopoverContent
                                                                            className="w-auto min-w-[320px] max-w-[420px] p-0 shadow-2xl border border-gray-200 dark:border-zinc-700 rounded-xl bg-white dark:bg-zinc-900 text-gray-900 dark:text-gray-100 z-50 overflow-hidden"
                                                                            onMouseEnter={() => setHoveredCell(`${group.user.id}-${day}`)}
                                                                            onMouseLeave={() => setHoveredCell(null)}
                                                                        >
                                                                            {/* Header */}
                                                                            <div className="flex items-center gap-3 px-4 py-3    border-gray-100 dark:border-zinc-800">
                                                                                <div className="h-9 w-9 rounded-full overflow-hidden bg-primary/10 flex items-center justify-center font-bold text-primary text-sm uppercase flex-shrink-0">
                                                                                    {group.user.avatar ? (
                                                                                        <img src={getImagePath(group.user.avatar)} alt={group.user.name} className="w-full h-full object-cover" />
                                                                                    ) : (
                                                                                        <span>{group.user.name.split(' ').map((n: string) => n[0]).slice(0, 2).join('')}</span>
                                                                                    )}
                                                                                </div>
                                                                                <div className="flex-1 min-w-0">
                                                                                    <p className="font-semibold text-sm text-gray-900 dark:text-gray-100 leading-tight">{group.user.name}</p>
                                                                                    <p className="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">{day} {monthName} {year} &bull; {label}</p>
                                                                                </div>
                                                                                <div className="flex items-center gap-1.5 flex-shrink-0">
                                                                                    <span className="text-[10px] text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-zinc-800 px-2 py-0.5 rounded-full">{entries.length} {t('entry')}</span>
                                                                                    <span className={`font-mono text-xs font-bold px-2 py-0.5 rounded-full ${colorClass}`}>{formatted}</span>
                                                                                </div>

                                                                            </div>

                                                                            {/* Entries */}
                                                                            <div className="divide-y divide-gray-100 dark:divide-zinc-800 max-h-[240px] overflow-y-auto">
                                                                                {entries.map((ts) => (
                                                                                    <div key={ts.id} className="flex flex-col gap-1 px-4 py-3 hover:bg-gray-50 dark:hover:bg-zinc-800/50 transition-colors">
                                                                                        <div className="flex items-center gap-3">
                                                                                            <span className={`p-2 rounded-lg flex-shrink-0 ${ts.type === 'clock_in_out' ? 'bg-blue-50 dark:bg-blue-950/40 text-blue-500' :
                                                                                                ts.type === 'project' ? 'bg-green-50 dark:bg-green-950/40 text-green-500' :
                                                                                                    'bg-gray-100 dark:bg-zinc-800 text-gray-500 dark:text-gray-400'
                                                                                                }`}>
                                                                                                {ts.type === 'project' ? <Folder className="h-4 w-4" /> : ts.type === 'clock_in_out' ? <Clock className="h-4 w-4" /> : <FileText className="h-4 w-4" />}
                                                                                            </span>
                                                                                            <div className="flex-1 min-w-0">
                                                                                                <p className="text-xs font-semibold text-gray-800 dark:text-gray-200 leading-tight">
                                                                                                    {ts.type === 'clock_in_out' ? t('Clock In/Out') : ts.type === 'project' ? (ts.project_name || t('Project')) : t('Manual')}
                                                                                                </p>
                                                                                                {ts.type === 'project' && ts.project_name && (
                                                                                                    <p className="text-[11px] text-gray-400 dark:text-gray-500 dark:text-gray-400 truncate mt-0.5">{ts.task_name || t('No task')}</p>
                                                                                                )}
                                                                                                {ts.notes && (
                                                                                                    <p className="text-[11px] text-gray-500 dark:text-gray-400 italic mt-0.5 break-words">{ts.notes}</p>
                                                                                                )}
                                                                                            </div>
                                                                                            <span className="font-mono text-xs font-bold text-gray-700 dark:text-gray-200 flex-shrink-0 min-w-[44px] text-right">
                                                                                                {ts.hours}h{ts.minutes > 0 ? ` ${ts.minutes}m` : ''}
                                                                                            </span>
                                                                                            <div className="flex gap-1 flex-shrink-0">
                                                                                                {auth.user?.permissions?.includes('edit-timesheet') && (
                                                                                                    <Tooltip delayDuration={0}>
                                                                                                        <TooltipTrigger asChild>
                                                                                                            <Button variant="ghost" size="sm" onClick={(e) => { e.stopPropagation(); openModal('edit', ts); }} className="h-7 w-7 p-0 text-blue-500 hover:text-blue-700 dark:hover:text-blue-300 hover:bg-blue-50 dark:hover:bg-blue-950/30">
                                                                                                                <Edit className="h-3.5 w-3.5" />
                                                                                                            </Button>
                                                                                                        </TooltipTrigger>
                                                                                                        <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                                                                                    </Tooltip>
                                                                                                )}
                                                                                                {auth.user?.permissions?.includes('delete-timesheet') && (
                                                                                                    <Tooltip delayDuration={0}>
                                                                                                        <TooltipTrigger asChild>
                                                                                                            <Button variant="ghost" size="sm" onClick={(e) => { e.stopPropagation(); openDeleteDialog(ts.id); }} className="h-7 w-7 p-0 text-red-500 hover:text-red-700 hover:bg-red-50 dark:hover:bg-red-950/30">
                                                                                                                <Trash2 className="h-3.5 w-3.5" />
                                                                                                            </Button>
                                                                                                        </TooltipTrigger>
                                                                                                        <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                                                                                    </Tooltip>
                                                                                                )}
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>
                                                                                ))}
                                                                            </div>
                                                                        </PopoverContent>
                                                                    </Popover>
                                                                ) : (
                                                                    <span className="text-gray-300 dark:text-zinc-700 font-bold">-</span>
                                                                )}
                                                            </td>
                                                        );
                                                    })}
                                                    {/* Employee Monthly Total */}
                                                    <td className="p-0 text-center border-r border-slate-200 dark:border-zinc-800 min-w-[60px] bg-blue-50/50 dark:bg-blue-950/20">
                                                        {(() => {
                                                            const empTotal = daysArray
                                                                .filter(({ isNonWorking }) => !isNonWorking)
                                                                .reduce((sum, { day }) => {
                                                                    const holidayName = (holidays ?? {})[day];
                                                                    const leaveType = (employeeLeaves ?? {})?.[group.user.id]?.[day];
                                                                    if (holidayName || leaveType) return sum;
                                                                    return sum + getCellTotals(group.days[day] || []).totalMinutes;
                                                                }, 0);
                                                            return (
                                                                <div className="flex flex-col items-center justify-center min-h-[44px] py-1 font-bold text-blue-600 dark:text-blue-400">
                                                                    <span className="text-[11px] font-bold font-mono leading-tight">{Math.floor(empTotal / 60)}h</span>
                                                                    {empTotal % 60 > 0 && <span className="text-[10px] font-mono leading-none opacity-75">{empTotal % 60}m</span>}
                                                                </div>
                                                            );
                                                        })()}
                                                    </td>
                                                </tr>
                                            ))
                                        ) : (
                                            <tr>
                                                <td colSpan={daysArray.length + 2} className="p-8 text-center bg-white dark:bg-zinc-950">
                                                    <NoRecordsFound
                                                        icon={Clock}
                                                        title={t('No timesheets found')}
                                                        description={t('Get started by creating your first timesheet.')}
                                                        hasFilters={!!(filters.search || filters.type || filters.date || filters.user_id)}
                                                        onClearFilters={clearFilters}
                                                        createPermission="create-timesheet"
                                                        onCreateClick={() => openModal('add')}
                                                        createButtonText={t('Create Timesheet')}
                                                        className="h-auto"
                                                    />
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                    {groupedTimesheets.length > 0 && (
                                        <tfoot>
                                            <tr className="bg-slate-100 dark:bg-zinc-900/40 font-semibold border-t-2 border-slate-300 dark:border-zinc-700">
                                                <td className="sticky left-0 z-10 bg-slate-100 dark:bg-zinc-900 p-2 border-r border-slate-200 dark:border-zinc-800 shadow-[2px_0_5px_-2px_rgba(0,0,0,0.05)] text-xs font-semibold text-slate-600 dark:text-slate-300">
                                                    {t('Daily Total')}
                                                </td>
                                                {daysArray.map(({ day, isNonWorking }) => {
                                                    const totalMinutes = isNonWorking ? 0 : (dailyTotals[day] || 0);
                                                    return (
                                                        <td
                                                            key={day}
                                                            className={`p-1 text-center border-r border-slate-200 dark:border-zinc-800 min-w-[46px] ${isNonWorking ? 'bg-slate-100/60 dark:bg-zinc-900/20' : 'bg-slate-100/80 dark:bg-zinc-900/20'
                                                                }`}
                                                        >
                                                            <div className="flex flex-col items-center justify-center min-h-[44px] py-1">
                                                                {!isNonWorking && totalMinutes > 0 ? (
                                                                    <>
                                                                        <span className="text-[11px] font-bold font-mono leading-tight text-slate-600 dark:text-slate-300">{Math.floor(totalMinutes / 60)}h</span>
                                                                        {totalMinutes % 60 > 0 && <span className="text-[10px] font-mono leading-none opacity-75 text-slate-600 dark:text-slate-300">{totalMinutes % 60}m</span>}
                                                                    </>
                                                                ) : <span className="text-slate-300 dark:text-zinc-700 font-bold">-</span>}
                                                            </div>
                                                        </td>
                                                    );
                                                })}
                                                {/* Grand Total */}
                                                <td className="p-1 text-center border-r border-slate-200 dark:border-zinc-800 min-w-[60px] bg-blue-100/70 dark:bg-blue-950/40">
                                                    {(() => {
                                                        const grandTotal = daysArray
                                                            .filter(({ isNonWorking }) => !isNonWorking)
                                                            .reduce((sum, { day }) => sum + (dailyTotals[day] || 0), 0);
                                                        const colorClass = getTotalColorClass(grandTotal);
                                                        return (
                                                            <div className={`flex flex-col items-center justify-center min-h-[44px] py-1 ${colorClass}`}>
                                                                <span className="text-[11px] font-bold font-mono leading-tight">{Math.floor(grandTotal / 60)}h</span>
                                                                {grandTotal % 60 > 0 && <span className="text-[10px] font-mono leading-none opacity-75">{grandTotal % 60}m</span>}
                                                            </div>
                                                        );
                                                    })()}
                                                </td>
                                            </tr>
                                        </tfoot>
                                    )}
                                </table>
                            </div>
                        </div>
                    </CardContent>

                </Card>

                <ConfirmationDialog
                    open={deleteState.isOpen}
                    onOpenChange={closeDeleteDialog}
                    title={t('Delete Timesheet')}
                    message={deleteState.message}
                    confirmText={t('Delete')}
                    onConfirm={confirmDelete}
                    variant="destructive"
                />

                {/* Timesheet Modal */}
                <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                    {modalState.mode === 'add' && (
                        <Create
                            onSuccess={closeModal}
                            users={users || []}
                            projects={projects || []}
                            hasHRM={hasHRM}
                            hasTaskly={hasTaskly}
                        />
                    )}
                    {modalState.mode === 'edit' && modalState.data && (
                        <EditTimesheet
                            timesheet={modalState.data}
                            onSuccess={closeModal}
                            users={users || []}
                            projects={projects || []}
                            hasHRM={hasHRM}
                            hasTaskly={hasTaskly}
                        />
                    )}
                </Dialog>
            </AuthenticatedLayout>
        </TooltipProvider>
    );
}