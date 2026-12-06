import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Head, usePage, router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import {
    CheckSquare,
    ListTodo,
    Clock,
    AlertTriangle,
    FolderKanban,
    ChevronRight,
    Check,
    Calendar,
    Flame
} from 'lucide-react';
import { cn } from "@/lib/utils";

interface Task {
    id: number;
    title: string;
    priority: string;
    project: string;
    stage: string;
    stage_color?: string;
    due_date?: string;
    created_at?: string;
    is_completed: boolean;
    is_overdue?: boolean;
}

interface ChartData {
    name: string;
    value: number;
    color?: string;
}

interface StaffProject {
    id?: number;
    name: string;
    total_tasks: number;
    completed_tasks: number;
    progress: number;
    status: string;
}

interface StaffDashboardProps {
    stats: {
        total_tasks: number;
        completed_tasks: number;
        pending_tasks: number;
        overdue_tasks: number;
        completion_rate: number;
    };
    todayTasks: Task[];
    latestTasks: Task[];
    taskPriority: ChartData[];
    staffProjects: StaffProject[];
}

const cardClass = "animate-fade-up rounded-2xl border bg-card p-5 shadow-sm";
const pillClass = "inline-flex items-center justify-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold capitalize";

const getPriorityClass = (priority: string) => {
    switch (priority?.toLowerCase()) {
        case 'high': return 'bg-red-500/10 text-red-600 dark:text-red-400';
        case 'medium': return 'bg-amber-500/10 text-amber-600 dark:text-amber-400';
        case 'low': return 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400';
        default: return 'bg-muted text-muted-foreground';
    }
};

const getStageDot = (stage: string) => {
    switch (stage?.toLowerCase()) {
        case 'done': return '#10b981';
        case 'in progress': return '#3b82f6';
        case 'review': return '#8b5cf6';
        default: return '#94a3b8';
    }
};

const getStatusClass = (status: string) => {
    switch (status?.toLowerCase()) {
        case 'finished': return 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400';
        case 'ongoing': return 'bg-blue-500/10 text-blue-600 dark:text-blue-400';
        case 'onhold':
        case 'on hold': return 'bg-amber-500/10 text-amber-600 dark:text-amber-400';
        default: return 'bg-muted text-muted-foreground';
    }
};

const percentOf = (value: number, total: number) => (total > 0 ? Math.round((value / total) * 100) : 0);

function CardHeading({ title, description, action }: { title: string; description?: React.ReactNode; action?: React.ReactNode }) {
    return (
        <div className="mb-4 flex items-start justify-between gap-3">
            <div className="min-w-0">
                <h3 className="truncate text-lg font-bold">{title}</h3>
                {description && <p className="truncate text-xs text-muted-foreground">{description}</p>}
            </div>
            {action}
        </div>
    );
}

function ViewAll({ onClick }: { onClick: () => void }) {
    const { t } = useTranslation();
    return (
        <button type="button" onClick={onClick} className="flex shrink-0 items-center gap-0.5 text-xs text-muted-foreground transition-colors hover:text-primary">
            {t('View all')}
            <ChevronRight className="h-3.5 w-3.5 rtl:rotate-180" />
        </button>
    );
}

// 270° ring with the completion rate in the middle
function CompletionRing({ value, label }: { value: number; label: string }) {
    const radius = 80;
    const circumference = 2 * Math.PI * radius;
    const arc = circumference * 0.75;
    const filled = arc * (Math.min(Math.max(value, 0), 100) / 100);

    return (
        <div className="relative mx-auto my-3 flex h-[190px] w-[190px] items-center justify-center">
            <svg className="h-full w-full -rotate-[135deg]" viewBox="0 0 200 200">
                <circle
                    cx="100"
                    cy="100"
                    r={radius}
                    fill="none"
                    strokeWidth="14"
                    strokeLinecap="round"
                    className="stroke-muted/40"
                    strokeDasharray={`${arc} ${circumference}`}
                />
                <circle
                    cx="100"
                    cy="100"
                    r={radius}
                    fill="none"
                    strokeWidth="14"
                    strokeLinecap="round"
                    className="stroke-primary transition-all duration-1000 ease-out"
                    strokeDasharray={`${filled} ${circumference}`}
                />
            </svg>
            <div className="absolute inset-0 flex flex-col items-center justify-center text-center">
                <span className="text-3xl font-bold tracking-tight tabular-nums">{value}%</span>
                <span className="text-xs text-muted-foreground">{label}</span>
            </div>
        </div>
    );
}

// Color of each stat tile: tinted card, solid icon, matching divider
const statTones = {
    sky: { card: 'border-sky-200 bg-sky-50 hover:border-sky-300 dark:border-sky-900/60 dark:bg-sky-950/30', icon: 'bg-sky-500 shadow-sky-500/30', line: 'border-sky-200/80 dark:border-sky-900/60' },
    emerald: { card: 'border-emerald-200 bg-emerald-50 hover:border-emerald-300 dark:border-emerald-900/60 dark:bg-emerald-950/30', icon: 'bg-emerald-500 shadow-emerald-500/30', line: 'border-emerald-200/80 dark:border-emerald-900/60' },
    amber: { card: 'border-amber-200 bg-amber-50 hover:border-amber-300 dark:border-amber-900/60 dark:bg-amber-950/30', icon: 'bg-amber-500 shadow-amber-500/30', line: 'border-amber-200/80 dark:border-amber-900/60' },
    rose: { card: 'border-rose-200 bg-rose-50 hover:border-rose-300 dark:border-rose-900/60 dark:bg-rose-950/30', icon: 'bg-rose-500 shadow-rose-500/30', line: 'border-rose-200/80 dark:border-rose-900/60' },
};

function StatTile({ icon: Icon, tone, value, label, footLabel, footValue, onClick }: {
    icon: React.ComponentType<{ className?: string }>;
    tone: keyof typeof statTones;
    value: React.ReactNode;
    label: string;
    footLabel: string;
    footValue: React.ReactNode;
    onClick?: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={cn("animate-fade-up rounded-2xl border p-4 text-start shadow-sm transition-all hover:-translate-y-0.5 hover:shadow-md", statTones[tone].card)}
        >
            <span className={cn("flex h-9 w-9 items-center justify-center rounded-xl text-white shadow-md", statTones[tone].icon)}>
                <Icon className="h-4 w-4" />
            </span>
            <p className="mb-3 mt-3 truncate text-base font-bold">
                <span className="tabular-nums">{value}</span> {label}
            </p>
            <div className={cn("flex items-center justify-between gap-2 border-t pt-2.5 text-[11px] text-muted-foreground", statTones[tone].line)}>
                <span className="truncate">{footLabel}</span>
                <span className="shrink-0 font-semibold text-foreground">{footValue}</span>
            </div>
        </button>
    );
}

export default function StaffDashboard() {
    const { t } = useTranslation();
    const {
        stats,
        todayTasks = [],
        latestTasks = [],
        taskPriority = [],
        staffProjects = []
    } = usePage<StaffDashboardProps>().props;

    const totalPriority = taskPriority.reduce((sum, item) => sum + item.value, 0);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Staff Dashboard') }]}
            pageTitle={t('Staff Dashboard')}
            pageTitleClass="text-lg"
        >
            <Head title={t('Staff Dashboard')} />

            <div className="neumorphic-dashboard space-y-4">
                {/* Staff Stats Cards */}
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <StatTile
                        icon={ListTodo}
                        tone="sky"
                        value={stats.total_tasks}
                        label={t('My Tasks')}
                        footLabel={t('Assigned to me')}
                        footValue={`${stats.total_tasks} ${t('Tasks')}`}
                        onClick={() => router.get(route('project.tasks.index'))}
                    />
                    <StatTile
                        icon={CheckSquare}
                        tone="emerald"
                        value={stats.completed_tasks}
                        label={t('Completed')}
                        footLabel={t('Completion rate')}
                        footValue={`${stats.completion_rate}%`}
                        onClick={() => router.get(route('project.tasks.index'))}
                    />
                    <StatTile
                        icon={Clock}
                        tone="amber"
                        value={stats.pending_tasks}
                        label={t('Pending')}
                        footLabel={t('Remaining tasks')}
                        footValue={`${stats.pending_tasks} ${t('Tasks')}`}
                        onClick={() => router.get(route('project.tasks.index'))}
                    />
                    <StatTile
                        icon={AlertTriangle}
                        tone="rose"
                        value={stats.overdue_tasks}
                        label={t('Overdue')}
                        footLabel={t('Need attention')}
                        footValue={stats.overdue_tasks > 0 ? `${stats.overdue_tasks} ${t('Overdue')}` : t('Healthy')}
                        onClick={() => router.get(route('project.tasks.index'))}
                    />
                </div>

                {/* Today's Tasks Banner (if any) */}
                {todayTasks && todayTasks.length > 0 && (
                    <div className="animate-fade-up rounded-2xl border border-amber-500/30 bg-amber-500/5 p-4 shadow-sm dark:bg-amber-500/10">
                        <div className="flex items-center gap-2 mb-3">
                            <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-amber-500/20 text-amber-600 dark:text-amber-400">
                                <Flame className="h-4 w-4" />
                            </span>
                            <div>
                                <h3 className="text-sm font-bold text-foreground">{t("Today's Tasks")}</h3>
                                <p className="text-xs text-muted-foreground">{todayTasks.length} {t('tasks due today')}</p>
                            </div>
                        </div>
                        <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                            {todayTasks.map((task) => (
                                <div
                                    key={task.id}
                                    onClick={() => router.get(route('project.tasks.index'))}
                                    className="flex items-center justify-between rounded-xl border bg-card p-3 shadow-xs hover:border-primary/40 transition-colors cursor-pointer"
                                >
                                    <div className="min-w-0 pr-2">
                                        <p className="truncate text-xs font-semibold">{task.title}</p>
                                        <p className="truncate text-[11px] text-muted-foreground">{task.project}</p>
                                    </div>
                                    <span className={cn(pillClass, getPriorityClass(task.priority))}>
                                        {task.priority}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {/* Main Content Grid */}
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                    {/* Left Column: Progress & Priority */}
                    <div className="flex flex-col gap-4 lg:col-span-1">
                        {/* Task Completion Progress */}
                        <div className={cardClass}>
                            <CardHeading
                                title={t('My Progress')}
                                description={t('Overall task completion rate')}
                            />
                            <CompletionRing value={stats.completion_rate} label={t('Completed')} />
                            <div className="mt-2 grid grid-cols-2 gap-2.5">
                                <div className="rounded-xl border border-primary/15 bg-primary/5 p-3.5">
                                    <p className="text-2xl font-bold tabular-nums">
                                        {stats.completed_tasks}
                                        <span className="ms-1 text-xs font-medium text-muted-foreground">/ {stats.total_tasks}</span>
                                    </p>
                                    <p className="mt-2 text-xs text-muted-foreground">{t('Completed tasks')}</p>
                                </div>
                                <div className="rounded-xl border border-primary/15 bg-primary/5 p-3.5">
                                    <p className="text-2xl font-bold tabular-nums">
                                        {stats.pending_tasks}
                                        <span className="ms-1 text-xs font-medium text-muted-foreground">{t('tasks')}</span>
                                    </p>
                                    <p className="mt-2 text-xs text-muted-foreground">{t('Pending tasks')}</p>
                                </div>
                            </div>
                        </div>

                        {/* Task Priority Distribution */}
                        <div className={cardClass}>
                            <CardHeading
                                title={t('Task Priority')}
                                description={t('Priority distribution of your tasks')}
                            />
                            <div className="space-y-3.5">
                                {taskPriority.map((item, index) => {
                                    const pct = percentOf(item.value, totalPriority);
                                    return (
                                        <div key={index}>
                                            <div className="mb-1.5 flex justify-between text-[13px]">
                                                <span className="flex items-center gap-2">
                                                    <span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: item.color }} />
                                                    <span className="font-medium">{t(item.name)}</span>
                                                </span>
                                                <b className="tabular-nums">{item.value} · {pct}%</b>
                                            </div>
                                            <div className="h-2 overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className="h-full rounded-full transition-all duration-500"
                                                    style={{ width: `${pct}%`, backgroundColor: item.color }}
                                                />
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    </div>

                    {/* Right Column: Projects & Recent Tasks */}
                    <div className="flex min-w-0 flex-col gap-4 lg:col-span-2">
                        {/* Projects Involved */}
                        <div className={cardClass}>
                            <CardHeading
                                title={t('Projects')}
                                description={`${staffProjects.length} ${t('projects assigned to you')}`}
                                action={<ViewAll onClick={() => router.get(route('project.index'))} />}
                            />
                            {staffProjects.length === 0 ? (
                                <div className="flex h-36 flex-col items-center justify-center gap-2 text-sm text-muted-foreground">
                                    <FolderKanban className="h-6 w-6" />
                                    {t('No projects assigned')}
                                </div>
                            ) : (
                                <div className="divide-y">
                                    {staffProjects.map((project, index) => (
                                        <div key={index} className="py-3.5 first:pt-0 last:pb-0">
                                            <div className="flex items-center justify-between gap-3">
                                                <div className="flex items-center gap-2.5 min-w-0">
                                                    <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                                        <FolderKanban className="h-4 w-4" />
                                                    </div>
                                                    <div className="min-w-0">
                                                        <p className="truncate text-[13px] font-semibold text-foreground">{project.name}</p>
                                                        <p className="text-[11px] text-muted-foreground">
                                                            {project.completed_tasks} / {project.total_tasks} {t('tasks completed')}
                                                        </p>
                                                    </div>
                                                </div>
                                                <div className="flex items-center gap-3 shrink-0">
                                                    <span className={cn(pillClass, getStatusClass(project.status))}>
                                                        {t(project.status)}
                                                    </span>
                                                    <span className="text-xs font-semibold tabular-nums text-foreground">{project.progress}%</span>
                                                </div>
                                            </div>
                                            <div className="mt-2.5 h-1.5 w-full overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className="h-full rounded-full bg-primary transition-all duration-500"
                                                    style={{ width: `${project.progress}%` }}
                                                />
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>

                        {/* Latest Assigned Tasks */}
                        <div className={cardClass}>
                            <CardHeading
                                title={t('Latest Assigned Tasks')}
                                description={t('Your 6 most recently assigned tasks')}
                                action={<ViewAll onClick={() => router.get(route('project.tasks.index'))} />}
                            />
                            {(latestTasks || []).length === 0 ? (
                                <div className="flex h-36 flex-col items-center justify-center gap-2 text-sm text-muted-foreground">
                                    <ListTodo className="h-6 w-6" />
                                    {t('No tasks assigned yet')}
                                </div>
                            ) : (
                                <div className="divide-y">
                                    {(latestTasks || []).map((task) => (
                                        <div
                                            key={task.id}
                                            onClick={() => router.get(route('project.tasks.index'))}
                                            className="grid grid-cols-[28px_minmax(0,1fr)_auto] items-center gap-3 py-3 first:pt-0 last:pb-0 sm:grid-cols-[28px_minmax(0,1fr)_auto_auto] cursor-pointer hover:bg-primary/[0.03] rounded-lg transition-colors px-1"
                                        >
                                            <span className={cn(
                                                "flex h-7 w-7 items-center justify-center rounded-lg",
                                                task.is_completed ? "bg-emerald-500/10 text-emerald-600 dark:text-emerald-400" : "bg-muted text-muted-foreground"
                                            )}>
                                                {task.is_completed ? <Check className="h-3.5 w-3.5" /> : <ListTodo className="h-3.5 w-3.5" />}
                                            </span>
                                            <div className="min-w-0">
                                                <p className={cn("truncate text-[13px] font-semibold", task.is_completed && "text-muted-foreground line-through")}>
                                                    {task.title}
                                                </p>
                                                <p className="truncate text-[11px] text-muted-foreground">{task.project}</p>
                                            </div>
                                            <span className={cn(pillClass, getPriorityClass(task.priority))}>
                                                {task.priority}
                                            </span>
                                            <div className="hidden min-w-0 sm:flex sm:flex-col sm:items-end">
                                                <p className="flex items-center gap-1.5 truncate text-[11.5px]">
                                                    <span
                                                        className="h-1.5 w-1.5 shrink-0 rounded-full"
                                                        style={{ backgroundColor: task.stage_color || getStageDot(task.stage) }}
                                                    />
                                                    <span className="truncate">{task.stage}</span>
                                                </p>
                                                {task.due_date && (
                                                    <p className="mt-0.5 text-[10.5px] text-muted-foreground flex items-center gap-1">
                                                        <Calendar className="h-3 w-3" />
                                                        {task.due_date}
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
