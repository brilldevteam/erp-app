import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger
} from '@/components/ui/tooltip';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue
} from '@/components/ui/select';
import { formatDate } from '@/utils/helpers';
import {
    Calendar,
    Clock,
    User,
    Flag,
    BarChart3,
    ChevronLeft,
    ChevronRight,
    ArrowLeft
} from "lucide-react";
import {
    useRef,
    useMemo,
    useCallback,
    useState,
    useEffect
} from 'react';

interface GanttTask {
    id: number;
    title: string;
    start_date: string | null;
    end_date: string | null;
    duration: string | null;
    priority: string;
    stage: {
        id: number;
        name: string;
        color: string;
    } | null;
    milestone: {
        id: number;
        title: string;
    } | null;
    assigned_users: Array<{
        id: number;
        name: string;
        avatar: string | null;
    }>;
    description: string | null;
}

interface GanttMilestone {
    id: number;
    title: string;
    start_date: string | null;
    end_date: string | null;
    status: string;
}

interface GanttProps {
    project: {
        id: number;
        name: string;
        start_date: string | null;
        end_date: string | null;
    };
    tasks: GanttTask[];
    milestones: GanttMilestone[];
}

export default function Gantt() {
    const { t } = useTranslation();
    const { project, tasks, milestones } =
        usePage<GanttProps>().props;

    const leftRef = useRef<HTMLDivElement>(null);
    const rightRef = useRef<HTMLDivElement>(null);
    const isScrolling = useRef(false);

    const [currentMonth, setCurrentMonth] = useState(
        new Date()
    );

    const [isRTL, setIsRTL] = useState(false);

    /*
     * Detect RTL direction.
     *
     * This works with the existing global RTL implementation.
     */
    useEffect(() => {
        const checkDirection = () => {
            const direction =
                document.documentElement.getAttribute('dir') ||
                document.body.getAttribute('dir') ||
                getComputedStyle(document.documentElement).direction;

            setIsRTL(direction === 'rtl');
        };

        checkDirection();

        const observer = new MutationObserver(checkDirection);

        observer.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['dir', 'class']
        });

        return () => observer.disconnect();
    }, []);

    /*
     * Only tasks with both dates are scheduled.
     *
     * IMPORTANT:
     * We use this list for BOTH left and right panels.
     * Therefore all task names remain visible even if the
     * selected month has no task bar for that task.
     */
    const validTasks = useMemo(
        () =>
            tasks.filter(
                task => task.start_date && task.end_date
            ),
        [tasks]
    );

    /*
     * Navigate to a month.
     *
     * IMPORTANT:
     * Do NOT use:
     *
     * route('project.gantt.index', ...)
     *
     * because that route is not present in the current
     * Ziggy route list.
     *
     * Instead we keep the current Gantt URL and only
     * update the "month" query parameter.
     *
     * This completely removes the Ziggy route error.
     */
    const navigateToMonth = useCallback(
        (newMonth: Date) => {
            const monthValue = `${newMonth.getFullYear()}-${String(
                newMonth.getMonth() + 1
            ).padStart(2, '0')}-01`;

            setCurrentMonth(newMonth);

            const currentUrl =
                window.location.pathname;

            router.get(
                currentUrl,
                {
                    month: monthValue
                },
                {
                    preserveState: true,
                    replace: true,
                    preserveScroll: true
                }
            );
        },
        []
    );

    /*
     * Previous month
     */
    const previousMonth = () => {
        const newMonth = new Date(
            currentMonth.getFullYear(),
            currentMonth.getMonth() - 1,
            1
        );

        navigateToMonth(newMonth);
    };

    /*
     * Next month
     */
    const nextMonth = () => {
        const newMonth = new Date(
            currentMonth.getFullYear(),
            currentMonth.getMonth() + 1,
            1
        );

        navigateToMonth(newMonth);
    };

    /*
     * Current month boundaries.
     */
    const {
        minDate,
        maxDate,
        totalDays
    } = useMemo(() => {
        const year =
            currentMonth.getFullYear();

        const month =
            currentMonth.getMonth();

        const firstDay =
            new Date(year, month, 1);

        const lastDay =
            new Date(year, month + 1, 0);

        firstDay.setHours(0, 0, 0, 0);
        lastDay.setHours(0, 0, 0, 0);

        const days =
            Math.floor(
                (lastDay.getTime() -
                    firstDay.getTime()) /
                    (1000 * 60 * 60 * 24)
            ) + 1;

        return {
            minDate: firstDay,
            maxDate: lastDay,
            totalDays: days
        };
    }, [currentMonth]);

    /*
     * Days of selected month.
     */
    const days = useMemo(() => {
        return Array.from(
            { length: totalDays },
            (_, index) => {
                const date =
                    new Date(minDate);

                date.setDate(
                    minDate.getDate() + index
                );

                return date;
            }
        );
    }, [minDate, totalDays]);

    /*
     * In RTL:
     *
     * 1 Sep should be on the RIGHT.
     * Last day should be on the LEFT.
     *
     * In LTR:
     *
     * 1 Sep should be on the LEFT.
     */
    const displayDays = useMemo(
        () =>
            isRTL
                ? [...days].reverse()
                : days,
        [days, isRTL]
    );

    /*
     * Parse YYYY-MM-DD safely.
     */
    const parseDate = useCallback(
        (dateStr: string) => {
            const [
                year,
                month,
                day
            ] = dateStr
                .split('-')
                .map(Number);

            const date = new Date(
                year,
                month - 1,
                day
            );

            date.setHours(0, 0, 0, 0);

            return date;
        },
        []
    );

    /*
     * Clamp date inside selected month.
     */
    const clampDateToMonth = useCallback(
        (dateStr: string) => {
            const date =
                parseDate(dateStr);

            if (date < minDate) {
                return new Date(minDate);
            }

            if (date > maxDate) {
                return new Date(maxDate);
            }

            return date;
        },
        [
            minDate,
            maxDate,
            parseDate
        ]
    );

    /*
     * Get task offset.
     *
     * The returned value is always based on chronological
     * day position from the beginning of the month.
     */
    const getDayOffset = useCallback(
        (dateStr: string) => {
            const date =
                clampDateToMonth(dateStr);

            const offset =
                Math.floor(
                    (date.getTime() -
                        minDate.getTime()) /
                        (1000 *
                            60 *
                            60 *
                            24)
                );

            return Math.max(
                0,
                Math.min(
                    offset,
                    totalDays - 1
                )
            );
        },
        [
            clampDateToMonth,
            minDate,
            totalDays
        ]
    );

    /*
     * Task bar position.
     *
     * LTR:
     * left = chronological offset
     *
     * RTL:
     * right = chronological offset
     */
    const getDayPosition = useCallback(
        (dateStr: string) => {
            const offset =
                getDayOffset(dateStr);

            return (
                (offset / totalDays) * 100
            );
        },
        [
            getDayOffset,
            totalDays
        ]
    );

    /*
     * Get visible task width.
     *
     * Tasks outside selected month return 0.
     */
    const getDayWidth = useCallback(
        (
            startStr: string,
            endStr: string
        ) => {
            const originalStart =
                parseDate(startStr);

            const originalEnd =
                parseDate(endStr);

            /*
             * Completely before selected month.
             */
            if (originalEnd < minDate) {
                return 0;
            }

            /*
             * Completely after selected month.
             */
            if (originalStart > maxDate) {
                return 0;
            }

            const visibleStart =
                clampDateToMonth(startStr);

            const visibleEnd =
                clampDateToMonth(endStr);

            const startOffset =
                Math.floor(
                    (visibleStart.getTime() -
                        minDate.getTime()) /
                        (1000 *
                            60 *
                            60 *
                            24)
                );

            const endOffset =
                Math.floor(
                    (visibleEnd.getTime() -
                        minDate.getTime()) /
                        (1000 *
                            60 *
                            60 *
                            24)
                );

            const span =
                Math.max(
                    1,
                    endOffset -
                        startOffset +
                        1
                );

            return Math.min(
                100,
                (span / totalDays) * 100
            );
        },
        [
            parseDate,
            minDate,
            maxDate,
            clampDateToMonth,
            totalDays
        ]
    );

    /*
     * Scroll synchronization.
     */
    const syncScroll = useCallback(
        (
            source: 'left' | 'right'
        ) => {
            if (isScrolling.current) {
                return;
            }

            isScrolling.current = true;

            requestAnimationFrame(() => {
                if (
                    source === 'left' &&
                    rightRef.current &&
                    leftRef.current
                ) {
                    rightRef.current.scrollTop =
                        leftRef.current.scrollTop;
                }

                if (
                    source === 'right' &&
                    leftRef.current &&
                    rightRef.current
                ) {
                    leftRef.current.scrollTop =
                        rightRef.current.scrollTop;
                }

                isScrolling.current = false;
            });
        },
        []
    );

    const handleLeftScroll =
        useCallback(
            () =>
                syncScroll('left'),
            [syncScroll]
        );

    const handleRightScroll =
        useCallback(
            () =>
                syncScroll('right'),
            [syncScroll]
        );

    /*
     * Priority colors.
     */
    const getPriorityColor = (
        priority: string
    ) => {
        switch (priority) {
            case 'High':
                return 'bg-red-100 text-red-800';

            case 'Medium':
                return 'bg-yellow-100 text-yellow-800';

            case 'Low':
                return 'bg-green-100 text-green-800';

            default:
                return 'bg-gray-100 text-gray-800';
        }
    };

    /*
     * Tooltip.
     */
    const renderTooltip = (
        task: GanttTask
    ) => (
        <div className="space-y-2.5">
            <p className="font-semibold text-sm">
                {task.title}
            </p>

            {task.description && (
                <p className="text-xs text-gray-500 line-clamp-2">
                    {task.description}
                </p>
            )}

            <div className="flex items-center gap-2 text-xs text-gray-600">
                <Calendar className="h-3.5 w-3.5 text-gray-400" />

                <span>
                    {formatDate(
                        task.start_date!
                    )}{' '}
                    –{' '}
                    {formatDate(
                        task.end_date!
                    )}
                </span>
            </div>

            <div className="flex items-center gap-2">
                <span
                    className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-[10px] font-bold ${getPriorityColor(
                        task.priority
                    )}`}
                >
                    {task.priority}
                </span>

                {task.stage && (
                    <Badge
                        variant="outline"
                        className="text-[10px] h-5"
                        style={{
                            borderColor:
                                task.stage.color,
                            color:
                                task.stage.color
                        }}
                    >
                        {task.stage.name}
                    </Badge>
                )}
            </div>

            {task.assigned_users.length >
                0 && (
                <div className="flex items-center gap-1.5 text-xs text-gray-500 pt-1 border-t">
                    <User className="h-3.5 w-3.5 text-gray-400" />

                    <span>
                        {task.assigned_users
                            .map(
                                user =>
                                    user.name
                            )
                            .join(', ')}
                    </span>
                </div>
            )}

            {task.milestone && (
                <div className="text-[10px] text-gray-400">
                    Milestone:{' '}
                    {task.milestone.title}
                </div>
            )}
        </div>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {
                    label: t('Project'),
                    url: route(
                        'project.dashboard.index'
                    )
                },
                {
                    label: t('Projects'),
                    url: route(
                        'project.index'
                    )
                },
                {
                    label: project.name,
                    url: route(
                        'project.show',
                        project.id
                    )
                },
                {
                    label: t('Gantt Chart')
                }
            ]}
            pageTitle={`${project.name} – ${t(
                'Gantt Chart'
            )}`}
            pageActions={
                 <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('project.show',project.id))}
                >
                    <ArrowLeft className="h-4 w-4" />
                    <span className="hidden sm:inline">{t('Back')}</span>
                </Button> 
            }
        >
            <Head
                title={`${project.name} – ${t(
                    'Gantt Chart'
                )}`}
            />

            <div className="space-y-5">

                {/* =====================================================
                    SUMMARY CARDS
                ====================================================== */}
                <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
                    <Card className="border shadow-sm dark:border-slate-700">
                        <CardContent className="p-3.5 flex items-center gap-3">
                            <div className="p-2.5 bg-blue-50 dark:bg-blue-900/30 rounded-xl shrink-0">
                                <BarChart3 className="h-5 w-5 text-blue-600 dark:text-blue-400" />
                            </div>

                            <div className="min-w-0">
                                <p className="text-xs text-gray-500 dark:text-slate-400 font-medium">
                                    {t('Total Tasks')}
                                </p>

                                <p className="text-sm font-bold text-gray-800 dark:text-slate-100">
                                    {tasks.length}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border shadow-sm dark:border-slate-700">
                        <CardContent className="p-3.5 flex items-center gap-3">
                            <div className="p-2.5 bg-emerald-50 dark:bg-emerald-900/30 rounded-xl shrink-0">
                                <Calendar className="h-5 w-5 text-emerald-600 dark:text-emerald-400" />
                            </div>

                            <div className="min-w-0">
                                <p className="text-xs text-gray-500 dark:text-slate-400 font-medium">
                                    {t('Project Start')}
                                </p>

                                <p className="text-sm font-semibold text-gray-800 dark:text-slate-100 truncate">
                                    {project.start_date
                                        ? formatDate(
                                              project.start_date
                                          )
                                        : '–'}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border shadow-sm dark:border-slate-700">
                        <CardContent className="p-3.5 flex items-center gap-3">
                            <div className="p-2.5 bg-orange-50 dark:bg-orange-900/30 rounded-xl shrink-0">
                                <Clock className="h-5 w-5 text-orange-600 dark:text-orange-400" />
                            </div>

                            <div className="min-w-0">
                                <p className="text-xs text-gray-500 dark:text-slate-400 font-medium">
                                    {t('Project End')}
                                </p>

                                <p className="text-sm font-semibold text-gray-800 dark:text-slate-100 truncate">
                                    {project.end_date
                                        ? formatDate(
                                              project.end_date
                                          )
                                        : '–'}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border shadow-sm dark:border-slate-700">
                        <CardContent className="p-3.5 flex items-center gap-3">
                            <div className="p-2.5 bg-purple-50 dark:bg-purple-900/30 rounded-xl shrink-0">
                                <Flag className="h-5 w-5 text-purple-600 dark:text-purple-400" />
                            </div>

                            <div className="min-w-0">
                                <p className="text-xs text-gray-500 dark:text-slate-400 font-medium">
                                    {t('Milestones')}
                                </p>

                                <p className="text-sm font-bold text-gray-800 dark:text-slate-100">
                                    {milestones.length}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* =====================================================
                    MAIN GANTT CARD
                ====================================================== */}
                <Card className="overflow-hidden border shadow-sm dark:border-slate-700">

                    {/* =================================================
                        RESPONSIVE GANTT HEADER
                    ================================================== */}
                    <CardHeader className="border-b bg-gray-50/80 dark:bg-slate-800/80 dark:border-slate-700 py-3 px-3 sm:px-5">

                        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">

                            {/* TITLE */}
                            <div className="flex items-center gap-3 min-w-0">

                                <div className="p-2 bg-blue-100 dark:bg-blue-900/30 rounded-xl shrink-0">
                                    <BarChart3 className="h-5 w-5 text-blue-600 dark:text-blue-400" />
                                </div>

                                <div className="min-w-0">
                                    <CardTitle className="text-base font-bold text-gray-900 dark:text-slate-100 truncate">
                                        {t('Gantt Chart')}
                                    </CardTitle>

                                    <p className="text-xs text-gray-500 dark:text-slate-400 font-medium truncate">
                                        {project.name}
                                    </p>
                                </div>
                            </div>

                            {/* =================================================
                                CONTROLS
                                Desktop:
                                same row

                                Tablet/mobile:
                                second row and wraps properly
                            ================================================== */}
                            <div
                                className={`flex flex-wrap items-center gap-2 w-full lg:w-auto ${
                                    isRTL
                                        ? 'lg:justify-start'
                                        : 'lg:justify-end'
                                }`}
                            >

                                {/* MONTH */}
                                <div className="flex-1 min-w-[130px] sm:flex-none sm:w-44">
                                    <Select
                                        value={currentMonth
                                            .getMonth()
                                            .toString()}
                                        onValueChange={value => {
                                            const monthIndex =
                                                parseInt(
                                                    value
                                                );

                                            const newMonth =
                                                new Date(
                                                    currentMonth.getFullYear(),
                                                    monthIndex,
                                                    1
                                                );

                                            navigateToMonth(
                                                newMonth
                                            );
                                        }}
                                    >
                                        <SelectTrigger className="w-full h-9">
                                            <SelectValue
                                                placeholder={t(
                                                    'Select Month'
                                                )}
                                            />
                                        </SelectTrigger>

                                        <SelectContent>
                                            {Array.from(
                                                {
                                                    length: 12
                                                },
                                                (_, i) => (
                                                    <SelectItem
                                                        key={i}
                                                        value={i.toString()}
                                                    >
                                                        {new Date(
                                                            2024,
                                                            i,
                                                            1
                                                        ).toLocaleString(
                                                            'default',
                                                            {
                                                                month: 'long'
                                                            }
                                                        )}
                                                    </SelectItem>
                                                )
                                            )}
                                        </SelectContent>
                                    </Select>
                                </div>

                                {/* YEAR */}
                                <div className="w-[105px] sm:w-28">
                                    <Select
                                        value={currentMonth
                                            .getFullYear()
                                            .toString()}
                                        onValueChange={value => {
                                            const year =
                                                parseInt(
                                                    value
                                                );

                                            const newMonth =
                                                new Date(
                                                    year,
                                                    currentMonth.getMonth(),
                                                    1
                                                );

                                            navigateToMonth(
                                                newMonth
                                            );
                                        }}
                                    >
                                        <SelectTrigger className="w-full h-9">
                                            <SelectValue
                                                placeholder={t(
                                                    'Select Year'
                                                )}
                                            />
                                        </SelectTrigger>

                                        <SelectContent>
                                            {Array.from(
                                                {
                                                    length: 11
                                                },
                                                (_, i) => {
                                                    const year =
                                                        2017 +
                                                        i;

                                                    return (
                                                        <SelectItem
                                                            key={
                                                                year
                                                            }
                                                            value={year.toString()}
                                                        >
                                                            {
                                                                year
                                                            }
                                                        </SelectItem>
                                                    );
                                                }
                                            )}
                                        </SelectContent>
                                    </Select>
                                </div>

                                {/* PREVIOUS MONTH */}
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={
                                        previousMonth
                                    }
                                    className="h-9 w-9 p-0 shrink-0"
                                    aria-label={t(
                                        'Previous Month'
                                    )}
                                >
                                    {isRTL ? (
                                        <ChevronRight className="h-4 w-4" />
                                    ) : (
                                        <ChevronLeft className="h-4 w-4" />
                                    )}
                                </Button>

                                {/* NEXT MONTH */}
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={
                                        nextMonth
                                    }
                                    className="h-9 w-9 p-0 shrink-0"
                                    aria-label={t(
                                        'Next Month'
                                    )}
                                >
                                    {isRTL ? (
                                        <ChevronLeft className="h-4 w-4" />
                                    ) : (
                                        <ChevronRight className="h-4 w-4" />
                                    )}
                                </Button>
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent className="p-0">
                        {validTasks.length === 0 ? (
                            <div className="text-center py-16 text-gray-400 dark:text-slate-500">
                                <Calendar className="h-14 w-14 mx-auto mb-4 opacity-30" />

                                <p className="text-lg font-semibold text-gray-500 dark:text-slate-400">
                                    {t(
                                        'No scheduled tasks'
                                    )}
                                </p>

                                <p className="text-sm mt-1 text-gray-500 dark:text-slate-400">
                                    {t(
                                        'Tasks with start and end dates will appear here.'
                                    )}
                                </p>
                            </div>
                        ) : (
                            /*
                             * Main Gantt wrapper.
                             *
                             * overflow-hidden prevents bars from
                             * creating unwanted white space outside
                             * the selected month.
                             */
                            <div
                                className={`flex border rounded-lg max-h-[600px] overflow-hidden dark:border-slate-700 ${
                                    isRTL
                                        ? 'flex-row-reverse'
                                        : 'flex-row'
                                }`}
                            >

                                {/* =================================================
                                    TASK LIST
                                ================================================== */}
                                <div className="w-32 sm:w-44 md:w-72 shrink-0 border-r rtl:border-r-0 rtl:border-l bg-white dark:bg-slate-900 dark:border-slate-700 flex flex-col shadow-[2px_0_8px_rgba(0,0,0,0.03)] z-20">

                                    {/* HEADER */}
                                    <div className="h-12 shrink-0 border-b bg-gray-50/80 dark:bg-slate-800/80 dark:border-slate-700 flex items-center px-3 sm:px-4">
                                        <span className="text-[10px] font-bold text-gray-400 dark:text-slate-500 uppercase tracking-widest truncate">
                                            {t(
                                                'Task Name'
                                            )}
                                        </span>
                                    </div>

                                    {/* ALL TASK NAMES */}
                                    <div
                                        ref={leftRef}
                                        onScroll={
                                            handleLeftScroll
                                        }
                                        className="flex-1 overflow-y-auto overflow-x-hidden [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                                    >
                                        {validTasks.map(
                                            task => (
                                                <div
                                                    key={`tl-${task.id}`}
                                                    className="h-12 shrink-0 border-b border-gray-100 dark:border-slate-700 flex items-center px-3 sm:px-4 gap-3 hover:bg-blue-50/40 dark:hover:bg-blue-950/30 transition-colors cursor-pointer group"
                                                >
                                                    <div className="flex-1 min-w-0">
                                                        <p className="text-xs md:text-sm font-semibold text-gray-800 dark:text-slate-200 truncate group-hover:text-blue-700 dark:group-hover:text-blue-400 transition-colors">
                                                            {
                                                                task.title
                                                            }
                                                        </p>
                                                    </div>
                                                </div>
                                            )
                                        )}
                                    </div>
                                </div>

                                {/* =================================================
                                    RIGHT TIMELINE
                                ================================================== */}
                                <div
                                    ref={
                                        rightRef
                                    }
                                    onScroll={
                                        handleRightScroll
                                    }
                                    className="flex-1 min-w-0 bg-white dark:bg-slate-900 overflow-y-auto overflow-x-auto relative [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                                >

                                    {/* =================================================
                                        DAY HEADER
                                    ================================================== */}
                                    <div
                                        className="flex h-12 shrink-0 border-b bg-gray-50/80 dark:bg-slate-800/80 dark:border-slate-700 sticky top-0 z-30 min-w-[800px]"
                                    >
                                        {displayDays.map(
                                            (
                                                day,
                                                index
                                            ) => {
                                                const isWeekend =
                                                    day.getDay() ===
                                                        0 ||
                                                    day.getDay() ===
                                                        6;

                                                const isToday =
                                                    day.toDateString() ===
                                                    new Date().toDateString();

                                                return (
                                                    <div
                                                        key={`${day.getFullYear()}-${day.getMonth()}-${day.getDate()}-${index}`}
                                                        className={`flex-1 border-r dark:border-slate-700 flex flex-col items-center justify-center min-w-0 ${
                                                            isWeekend
                                                                ? 'bg-gray-50/60 dark:bg-slate-800/40'
                                                                : ''
                                                        } ${
                                                            isToday
                                                                ? 'bg-blue-50/60 dark:bg-blue-950/40'
                                                                : ''
                                                        }`}
                                                    >
                                                        <span
                                                            className={`text-xs font-bold ${
                                                                isToday
                                                                    ? 'text-blue-600 dark:text-blue-400'
                                                                    : 'text-gray-700 dark:text-slate-300'
                                                            }`}
                                                        >
                                                            {day.getDate()}
                                                        </span>

                                                        <span
                                                            className={`text-[9px] uppercase font-semibold ${
                                                                isToday
                                                                    ? 'text-blue-500 dark:text-blue-400'
                                                                    : 'text-gray-400 dark:text-slate-500'
                                                            }`}
                                                        >
                                                            {day.toLocaleDateString(
                                                                'en-US',
                                                                {
                                                                    weekday:
                                                                        'narrow'
                                                                }
                                                            )}
                                                        </span>
                                                    </div>
                                                );
                                            }
                                        )}
                                    </div>

                                    {/* =================================================
                                        TIMELINE BODY
                                    ================================================== */}
                                    <div className="relative min-w-[800px]">

                                        {/* WEEKEND BACKGROUND */}
                                        <div
                                            className={`absolute inset-0 flex z-0 pointer-events-none ${
                                                isRTL
                                                    ? 'flex-row-reverse'
                                                    : ''
                                            }`}
                                        >
                                            {days.map(
                                                (
                                                    day,
                                                    index
                                                ) => {
                                                    const isWeekend =
                                                        day.getDay() ===
                                                            0 ||
                                                        day.getDay() ===
                                                            6;

                                                    return (
                                                        <div
                                                            key={
                                                                index
                                                            }
                                                            className={`flex-1 border-r dark:border-slate-700 ${
                                                                isWeekend
                                                                    ? 'bg-gray-50/40 dark:bg-slate-800/20'
                                                                    : 'border-gray-100 dark:border-slate-700'
                                                            }`}
                                                        />
                                                    );
                                                }
                                            )}
                                        </div>

                                        {/* =================================================
                                            TODAY LINE
                                        ================================================== */}
                                        {(() => {
                                            const today =
                                                new Date();

                                            today.setHours(
                                                0,
                                                0,
                                                0,
                                                0
                                            );

                                            if (
                                                today <
                                                    minDate ||
                                                today >
                                                    maxDate
                                            ) {
                                                return null;
                                            }

                                            const todayOffset =
                                                Math.floor(
                                                    (today.getTime() -
                                                        minDate.getTime()) /
                                                        (1000 *
                                                            60 *
                                                            60 *
                                                            24)
                                                );

                                            const colWidth =
                                                100 /
                                                totalDays;

                                            const position =
                                                todayOffset *
                                                colWidth;

                                            return (
                                                <div
                                                    className="absolute top-0 bottom-0 z-20 pointer-events-none flex flex-col items-center"
                                                    style={
                                                        isRTL
                                                            ? {
                                                                  right: `${position}%`
                                                              }
                                                            : {
                                                                  left: `${position}%`
                                                              }
                                                    }
                                                >
                                                    <div className="bg-red-500 text-white text-[9px] font-bold px-1.5 py-0.5 rounded-b shadow-sm whitespace-nowrap">
                                                        {t(
                                                            'Today'
                                                        )}
                                                    </div>

                                                    <div className="w-px flex-1 bg-red-400/40 border-l border-dashed border-red-400" />
                                                </div>
                                            );
                                        })()}

                                        {/* =================================================
                                            ALL TASK ROWS
                                        ================================================== */}
                                        {validTasks.map(
                                            task => {
                                                const widthPercent =
                                                    getDayWidth(
                                                        task.start_date!,
                                                        task.end_date!
                                                    );

                                                /*
                                                 * IMPORTANT:
                                                 *
                                                 * The row ALWAYS renders.
                                                 *
                                                 * If task is outside current month:
                                                 * width = 0
                                                 * therefore only plain row appears.
                                                 */
                                                const isVisible =
                                                    widthPercent >
                                                    0;

                                                const positionPercent =
                                                    isVisible
                                                        ? getDayPosition(
                                                              task.start_date!
                                                          )
                                                        : 0;

                                                const barColor =
                                                    task.stage
                                                        ?.color ||
                                                    '#3b82f6';

                                                /*
                                                 * For RTL:
                                                 *
                                                 * Task starts from RIGHT.
                                                 *
                                                 * For LTR:
                                                 *
                                                 * Task starts from LEFT.
                                                 */
                                                const safePosition =
                                                    Math.max(
                                                        0,
                                                        Math.min(
                                                            positionPercent,
                                                            100
                                                        )
                                                    );

                                                const safeWidth =
                                                    Math.min(
                                                        widthPercent,
                                                        100 -
                                                            safePosition
                                                    );

                                                return (
                                                    <div
                                                        key={`gantt-${task.id}`}
                                                        className="relative h-12 shrink-0 border-b border-gray-100 dark:border-slate-700 hover:bg-blue-50/30 dark:hover:bg-blue-950/20 transition-colors group"
                                                    >
                                                        {/* HOVER */}
                                                        <div className="absolute inset-0 group-hover:bg-blue-50/30 dark:group-hover:bg-blue-950/20 transition-colors" />

                                                        {/* =================================================
                                                            TASK BAR
                                                        ================================================== */}
                                                        {isVisible &&
                                                            safeWidth >
                                                                0 && (
                                                                <TooltipProvider>
                                                                    <Tooltip
                                                                        delayDuration={
                                                                            0
                                                                        }
                                                                    >
                                                                        <TooltipTrigger
                                                                            asChild
                                                                        >
                                                                            <div
                                                                                className="absolute top-2.5 bottom-2.5 rounded-full shadow-sm cursor-pointer hover:shadow-lg hover:-translate-y-0.5 transition-all duration-200 flex items-center px-3 overflow-hidden border border-white/40 z-10"
                                                                                style={{
                                                                                    /*
                                                                                     * RTL:
                                                                                     * Use RIGHT.
                                                                                     *
                                                                                     * LTR:
                                                                                     * Use LEFT.
                                                                                     */
                                                                                    ...(isRTL
                                                                                        ? {
                                                                                              right: `${safePosition}%`
                                                                                          }
                                                                                        : {
                                                                                              left: `${safePosition}%`
                                                                                          }),

                                                                                    width: `${safeWidth}%`,

                                                                                    backgroundColor: `${barColor}15`,

                                                                                    borderLeft: isRTL
                                                                                        ? undefined
                                                                                        : `3px solid ${barColor}`,

                                                                                    borderRight: isRTL
                                                                                        ? `3px solid ${barColor}`
                                                                                        : undefined,

                                                                                    minWidth:
                                                                                        '3px'
                                                                                }}
                                                                            >
                                                                                {safeWidth >
                                                                                    4 && (
                                                                                    <span
                                                                                        className="text-xs font-bold truncate"
                                                                                        style={{
                                                                                            color: barColor
                                                                                        }}
                                                                                    >
                                                                                        {
                                                                                            task.title
                                                                                        }
                                                                                    </span>
                                                                                )}
                                                                            </div>
                                                                        </TooltipTrigger>

                                                                        <TooltipContent
                                                                            side={
                                                                                isRTL
                                                                                    ? 'left'
                                                                                    : 'right'
                                                                            }
                                                                            className="max-w-xs p-3"
                                                                        >
                                                                            {renderTooltip(
                                                                                task
                                                                            )}
                                                                        </TooltipContent>
                                                                    </Tooltip>
                                                                </TooltipProvider>
                                                            )}
                                                    </div>
                                                );
                                            }
                                        )}
                                    </div>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}