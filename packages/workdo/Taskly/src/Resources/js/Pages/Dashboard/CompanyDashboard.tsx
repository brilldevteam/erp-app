import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Head, usePage, router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import { FolderKanban, CheckSquare, Bug, Users, Check, ChevronRight, ListTodo } from 'lucide-react';
import { formatCurrency, formatDate, getImagePath } from '@/utils/helpers';
import { cn } from '@/lib/utils';

interface Task {
    id: number;
    title: string;
    priority: string;
    project: string;
    stage: string;
    stage_color?: string;
    assignee: string;
    assignees?: Array<{ name: string; avatar?: string | null }>;
    created_at: string;
    is_completed: boolean;
}

interface ChartData {
    name: string;
    value: number;
    color?: string;
}

interface TeamMember {
    name: string;
    avatar?: string | null;
    total_tasks: number;
    completed_tasks: number;
    completion_rate: number;
}

interface CompanyDashboardProps {
    stats: {
        total_projects: number;
        total_tasks: number;
        total_bugs: number;
        total_users: number;
        total_clients: number;
        completed_tasks: number;
        completion_rate: number;
        overdue_projects: number;
    };
    recentTasks: Task[];
    projectStatus: ChartData[];
    taskPriority: ChartData[];
    teamPerformance: TeamMember[];
    monthlyProgress: Array<{ month: string; created: number; completed: number }>;
    bugStats: { open: number; resolved: number };
    paymentStats: {
        total_payments: number;
        draft_payments: number;
        posted_payments: number;
        total_amount: number;
        paid_amount: number;
        balance_amount: number;
    };
    recentPayments: Array<{
        id: number;
        payment_number: string;
        project: string;
        customer: string;
        total_amount: number;
        balance_amount: number;
        status: string;
        payment_date: string;
    }>;
}

const cardClass = "animate-fade-up rounded-2xl border bg-card p-5 shadow-sm";
const pillClass = "inline-flex items-center justify-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold capitalize";

const getPriorityClass = (priority: string) => {
    switch (priority.toLowerCase()) {
        case 'high': return 'bg-red-500/10 text-red-600 dark:text-red-400';
        case 'medium': return 'bg-amber-500/10 text-amber-600 dark:text-amber-400';
        case 'low': return 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400';
        default: return 'bg-muted text-muted-foreground';
    }
};

const getStageDot = (stage: string) => {
    switch (stage.toLowerCase()) {
        case 'done': return '#10b981';
        case 'in progress': return '#3b82f6';
        case 'review': return '#8b5cf6';
        default: return '#94a3b8';
    }
};

const percentOf = (value: number, total: number) => (total > 0 ? Math.round((value / total) * 100) : 0);

function UserAvatar({ name, avatar, className }: { name: string; avatar?: string | null; className?: string }) {
    return (
        <Avatar className={className}>
            <AvatarImage src={getImagePath(avatar || 'avatar.png')} alt={name} className="object-cover" />
            <AvatarFallback className="bg-primary/10 text-xs font-semibold text-primary">
                {name?.charAt(0).toUpperCase()}
            </AvatarFallback>
        </Avatar>
    );
}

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
        <div className="relative mx-auto grid h-[200px] w-[200px] place-items-center">
            <svg width="200" height="200" viewBox="0 0 200 200" className="absolute inset-0">
                <circle cx="100" cy="100" r={radius} fill="none" strokeWidth="14" strokeLinecap="round"
                    className="stroke-muted" strokeDasharray={`${arc} ${circumference}`} transform="rotate(135 100 100)" />
                <circle cx="100" cy="100" r={radius} fill="none" strokeWidth="14" strokeLinecap="round"
                    style={{ stroke: 'hsl(var(--primary))', transition: 'stroke-dasharray .6s ease' }}
                    strokeDasharray={`${filled} ${circumference}`} transform="rotate(135 100 100)" />
            </svg>
            <div className="text-center">
                <p className="text-4xl font-bold tracking-tight tabular-nums">{value}<span className="text-base font-medium text-muted-foreground">%</span></p>
                <p className="mt-0.5 text-xs text-muted-foreground">{label}</p>
            </div>
        </div>
    );
}

// Half circle of ticks; the first `value`% are filled
function TickGauge({ value, label }: { value: number; label: string }) {
    const ticks = 30;
    const filled = Math.round(ticks * (Math.min(Math.max(value, 0), 100) / 100));

    return (
        <div className="relative mx-auto h-[140px] w-[250px]">
            <svg width="250" height="140" viewBox="0 0 250 140" className="absolute inset-0">
                {Array.from({ length: ticks }, (_, i) => {
                    const angle = Math.PI - (Math.PI * i) / (ticks - 1);
                    const x = (r: number) => 125 + r * Math.cos(angle);
                    const y = (r: number) => 125 - r * Math.sin(angle);
                    return (
                        <line key={i} x1={x(92)} y1={y(92)} x2={x(112)} y2={y(112)} strokeWidth="6" strokeLinecap="round"
                            className={i < filled ? undefined : 'stroke-muted'}
                            style={i < filled ? { stroke: 'hsl(var(--primary))', opacity: i < filled / 3 ? 0.55 : 1 } : undefined} />
                    );
                })}
            </svg>
            <div className="absolute inset-x-0 top-[62px] text-center">
                <p className="text-3xl font-bold tracking-tight tabular-nums">{value}%</p>
                <p className="text-xs text-muted-foreground">{label}</p>
            </div>
        </div>
    );
}

// Colour of each stat tile: tinted card, solid icon, matching divider
const statTones = {
    sky: { card: 'border-sky-200 bg-sky-50 hover:border-sky-300 dark:border-sky-900/60 dark:bg-sky-950/30', icon: 'bg-sky-500 shadow-sky-500/30', line: 'border-sky-200/80 dark:border-sky-900/60' },
    emerald: { card: 'border-emerald-200 bg-emerald-50 hover:border-emerald-300 dark:border-emerald-900/60 dark:bg-emerald-950/30', icon: 'bg-emerald-500 shadow-emerald-500/30', line: 'border-emerald-200/80 dark:border-emerald-900/60' },
    rose: { card: 'border-rose-200 bg-rose-50 hover:border-rose-300 dark:border-rose-900/60 dark:bg-rose-950/30', icon: 'bg-rose-500 shadow-rose-500/30', line: 'border-rose-200/80 dark:border-rose-900/60' },
    violet: { card: 'border-violet-200 bg-violet-50 hover:border-violet-300 dark:border-violet-900/60 dark:bg-violet-950/30', icon: 'bg-violet-500 shadow-violet-500/30', line: 'border-violet-200/80 dark:border-violet-900/60' },
};

function StatTile({ icon: Icon, tone, value, label, footLabel, footValue, onClick }: {
    icon: React.ComponentType<{ className?: string }>;
    tone: keyof typeof statTones;
    value: React.ReactNode;
    label: string;
    footLabel: string;
    footValue: React.ReactNode;
    onClick: () => void;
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

export default function CompanyDashboard() {
    const { t } = useTranslation();
    const { stats, recentTasks, projectStatus, taskPriority, teamPerformance, monthlyProgress, bugStats, paymentStats, recentPayments } = usePage<CompanyDashboardProps>().props;

    const totalProjects = projectStatus.reduce((sum, item) => sum + item.value, 0);
    const ongoingProjects = projectStatus.find((item) => item.name === 'Ongoing')?.value ?? 0;
    const totalPriority = taskPriority.reduce((sum, item) => sum + item.value, 0);
    const maxMonthly = Math.max(1, ...monthlyProgress.map((m) => Math.max(m.created, m.completed)));

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Project') }]}
            pageTitle={t('Project Dashboard')}
            pageTitleClass="text-lg"
        >
            <Head title={t('Project Dashboard')} />

            <div className="neumorphic-dashboard grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-[280px_minmax(0,1fr)_310px]">
                {/* Left column */}
                <div className="flex flex-col gap-4">
                    <div className={cardClass}>
                        <CardHeading title={t('Task Completion')} description={t('Overall progress')} />
                        <CompletionRing value={stats.completion_rate} label={t('Completion rate')} />
                        <div className="mt-2 grid grid-cols-2 gap-2.5">
                            <div className="rounded-xl border border-primary/15 bg-primary/5 p-3.5">
                                <p className="text-2xl font-bold tabular-nums">
                                    {stats.completed_tasks}<span className="ms-1 text-xs font-medium text-muted-foreground">/ {stats.total_tasks}</span>
                                </p>
                                <p className="mt-3 text-xs text-muted-foreground">{t('Tasks done')}</p>
                            </div>
                            <div className="rounded-xl border border-primary/15 bg-primary/5 p-3.5">
                                <p className="text-2xl font-bold tabular-nums">
                                    {ongoingProjects}<span className="ms-1 text-xs font-medium text-muted-foreground">{t('projects')}</span>
                                </p>
                                <p className="mt-3 text-xs text-muted-foreground">{t('Ongoing')}</p>
                            </div>
                        </div>
                    </div>

                    <div className="grid grid-cols-2 gap-2.5">
                        <StatTile
                            icon={FolderKanban}
                            tone="sky"
                            value={stats.total_projects}
                            label={t('Projects')}
                            footLabel={t('Overdue')}
                            footValue={stats.overdue_projects}
                            onClick={() => router.get(route('project.index'))}
                        />
                        <StatTile
                            icon={CheckSquare}
                            tone="emerald"
                            value={stats.total_tasks}
                            label={t('Tasks')}
                            footLabel={t('Completed')}
                            footValue={`${stats.completion_rate}%`}
                            onClick={() => router.get(route('project.tasks.index'))}
                        />
                        <StatTile
                            icon={Bug}
                            tone="rose"
                            value={stats.total_bugs}
                            label={t('Bugs')}
                            footLabel={t('Completed')}
                            footValue={bugStats.resolved}
                            onClick={() => router.get(route('project.bugs.index'))}
                        />
                        <StatTile
                            icon={Users}
                            tone="violet"
                            value={stats.total_users}
                            label={t('Users')}
                            footLabel={t('Clients')}
                            footValue={stats.total_clients}
                            onClick={() => router.get(route('users.index'))}
                        />
                    </div>

                    <div className={cardClass}>
                        <CardHeading title={t('Payments')} action={<ViewAll onClick={() => router.get(route('project-payments.index'))} />} />
                        <div className="grid grid-cols-1 gap-2.5">
                            <div className="rounded-xl border p-3">
                                <p className="truncate text-[11px] text-muted-foreground">{t('Total Amount')}</p>
                                <p className="mt-1 truncate text-lg font-bold tabular-nums">{formatCurrency(paymentStats?.total_amount ?? 0)}</p>
                            </div>
                            <div className="rounded-xl border p-3">
                                <p className="truncate text-[11px] text-muted-foreground">{t('Balance Due')}</p>
                                <p className="mt-1 truncate text-lg font-bold tabular-nums text-orange-600 dark:text-orange-400">{formatCurrency(paymentStats?.balance_amount ?? 0)}</p>
                            </div>
                        </div>
                        <div className="mt-3 flex justify-between gap-2 text-xs text-muted-foreground">
                            <span>{paymentStats?.total_payments ?? 0} {t('Payments')}</span>
                            <span>
                                <b className="text-foreground">{paymentStats?.posted_payments ?? 0}</b> {t('Posted')} · <b className="text-foreground">{paymentStats?.draft_payments ?? 0}</b> {t('Draft')}
                            </span>
                        </div>
                    </div>
                </div>

                {/* Middle column */}
                <div className="flex min-w-0 flex-col gap-4">
                    <div className={cardClass}>
                        <CardHeading
                            title={t('Recent Tasks')}
                            description={`${stats.completed_tasks} ${t('of')} ${stats.total_tasks} ${t('tasks completed across all projects')}`}
                            action={<ViewAll onClick={() => router.get(route('project.tasks.index'))} />}
                        />
                        {recentTasks.length === 0 ? (
                            <div className="flex h-40 flex-col items-center justify-center gap-2 text-sm text-muted-foreground">
                                <ListTodo className="h-6 w-6" />
                                {t('No Data')}
                            </div>
                        ) : (
                            <div className="divide-y">
                                {recentTasks.map((task) => (
                                    <div key={task.id} className="grid grid-cols-[28px_minmax(0,1fr)_auto] items-center gap-3 py-3 lg:grid-cols-[28px_minmax(0,1fr)_66px_64px_96px]">
                                        <span className={cn("flex h-7 w-7 items-center justify-center rounded-lg",
                                            task.is_completed ? "bg-primary/10 text-primary" : "bg-muted text-muted-foreground")}>
                                            {task.is_completed ? <Check className="h-3.5 w-3.5" /> : <ListTodo className="h-3.5 w-3.5" />}
                                        </span>
                                        <div className="min-w-0">
                                            <p className={cn("truncate text-[13px] font-semibold", task.is_completed && "text-muted-foreground line-through")}>{task.title}</p>
                                            <p className="truncate text-[11px] text-muted-foreground">{task.project}</p>
                                        </div>
                                        <span className={cn(pillClass, getPriorityClass(task.priority))}>{task.priority}</span>
                                        <div className="hidden -space-x-2 lg:flex rtl:space-x-reverse">
                                            {task.assignees && task.assignees.length > 0 ? (
                                                <>
                                                    {task.assignees.slice(0, 2).map((user, idx) => (
                                                        <Tooltip key={idx} delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <span>
                                                                    <UserAvatar name={user.name} avatar={user.avatar} className="h-7 w-7 ring-2 ring-card" />
                                                                </span>
                                                            </TooltipTrigger>
                                                            <TooltipContent>{user.name}</TooltipContent>
                                                        </Tooltip>
                                                    ))}
                                                    {task.assignees.length > 2 && (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <span className="flex h-7 w-7 items-center justify-center rounded-full bg-muted text-[10px] font-semibold text-muted-foreground ring-2 ring-card">
                                                                    +{task.assignees.length - 2}
                                                                </span>
                                                            </TooltipTrigger>
                                                            <TooltipContent>{task.assignees.slice(2).map((user) => user.name).join(', ')}</TooltipContent>
                                                        </Tooltip>
                                                    )}
                                                </>
                                            ) : (
                                                <span className="text-[11px] text-muted-foreground">{task.assignee}</span>
                                            )}
                                        </div>
                                        <div className="hidden min-w-0 lg:block">
                                            <p className="flex items-center gap-1.5 truncate text-[11.5px]">
                                                <span className="h-1.5 w-1.5 shrink-0 rounded-full" style={{ backgroundColor: task.stage_color || getStageDot(task.stage) }} />
                                                <span className="truncate">{task.stage}</span>
                                            </p>
                                            <p className="mt-0.5 text-[11px] text-muted-foreground">{task.created_at}</p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className={cn(cardClass, "flex flex-1 flex-col")}>
                        <div className="mb-2 flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 className="text-lg font-bold">{t('Monthly Progress')}</h3>
                                <p className="text-xs text-muted-foreground">{t('Tasks created each month and how many are now completed')}</p>
                            </div>
                            <div className="flex items-center gap-4 text-xs text-muted-foreground">
                                <span className="flex items-center gap-1.5">
                                    <span className="h-3 w-3 rounded bg-[repeating-linear-gradient(135deg,hsl(var(--muted-foreground)/0.3)_0_3px,hsl(var(--muted))_3px_6px)]" />
                                    {t('Created')}
                                </span>
                                <span className="flex items-center gap-1.5">
                                    <span className="h-3 w-3 rounded bg-primary" />
                                    {t('Completed')}
                                </span>
                            </div>
                        </div>
                        <div className="relative mt-4 flex min-h-[260px] flex-1 items-end gap-3 border-b pb-1">
                            {/* Grid lines */}
                            <div className="pointer-events-none absolute inset-0 flex flex-col justify-between">
                                {[0, 1, 2, 3, 4].map((line) => <div key={line} className="border-t border-dashed border-muted" />)}
                            </div>
                            {monthlyProgress.map((month, index) => (
                                <div key={index} className="relative flex h-full flex-1 flex-col justify-end">
                                    <div className="flex h-full items-end justify-center gap-1.5">
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <div className="w-3.5 max-w-[40%] rounded-t-md bg-[repeating-linear-gradient(135deg,hsl(var(--muted-foreground)/0.3)_0_3px,hsl(var(--muted))_3px_6px)] transition-all sm:w-4"
                                                    style={{ height: `${Math.max(percentOf(month.created, maxMonthly), month.created > 0 ? 3 : 0)}%` }} />
                                            </TooltipTrigger>
                                            <TooltipContent>{t('Created')}: {month.created}</TooltipContent>
                                        </Tooltip>
                                        <Tooltip delayDuration={0}>
                                            <TooltipTrigger asChild>
                                                <div className="w-3.5 max-w-[40%] rounded-t-md bg-primary transition-all sm:w-4"
                                                    style={{ height: `${Math.max(percentOf(month.completed, maxMonthly), month.completed > 0 ? 3 : 0)}%` }} />
                                            </TooltipTrigger>
                                            <TooltipContent>{t('Completed')}: {month.completed}</TooltipContent>
                                        </Tooltip>
                                    </div>
                                </div>
                            ))}
                        </div>
                        <div className="mt-2 flex gap-3">
                            {monthlyProgress.map((month, index) => (
                                <span key={index} className="flex-1 text-center text-[11px] text-muted-foreground">{month.month}</span>
                            ))}
                        </div>
                    </div>
                </div>

                {/* Right column */}
                <div className="flex flex-col gap-4">
                    <div className={cardClass}>
                        <CardHeading title={t('Project Status')} />
                        <TickGauge value={percentOf(ongoingProjects, totalProjects)} label={t('Ongoing')} />
                        <div className="mb-2 mt-1 flex items-center justify-between">
                            <p className="text-xl font-bold tabular-nums">
                                {totalProjects}<span className="ms-1.5 text-xs font-medium text-muted-foreground">{t('projects')}</span>
                            </p>
                            {stats.overdue_projects > 0 ? (
                                <span className="text-xs font-semibold text-amber-600 dark:text-amber-400">● {stats.overdue_projects} {t('Overdue')}</span>
                            ) : (
                                <span className="text-xs font-semibold text-primary">● {t('Healthy')}</span>
                            )}
                        </div>
                        <div className="space-y-1">
                            {projectStatus.map((item, index) => (
                                <div key={index} className="flex items-center justify-between py-1 text-[13px]">
                                    <span className="flex items-center gap-2">
                                        <span className="h-2 w-2 rounded-sm" style={{ backgroundColor: item.color }} />
                                        {t(item.name)}
                                    </span>
                                    <b className="tabular-nums">{item.value}</b>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={cardClass}>
                        <CardHeading title={t('Task Priority')} />
                        <div className="space-y-3.5">
                            {taskPriority.map((item, index) => (
                                <div key={index}>
                                    <div className="mb-1.5 flex justify-between text-[13px]">
                                        <span>{t(item.name)}</span>
                                        <b className="tabular-nums">{item.value} · {percentOf(item.value, totalPriority)}%</b>
                                    </div>
                                    <div className="h-2 overflow-hidden rounded-full bg-muted">
                                        <div className="h-full rounded-full" style={{ width: `${percentOf(item.value, totalPriority)}%`, backgroundColor: item.color }} />
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>

                    <div className={cn(cardClass, "flex-1")}>
                        <CardHeading title={t('Team Performance')} />
                        {teamPerformance.length === 0 ? (
                            <p className="py-8 text-center text-sm text-muted-foreground">{t('No Data')}</p>
                        ) : (
                            <div className="space-y-3">
                                {teamPerformance.slice(0, 5).map((member, index) => (
                                    <div key={index} className="flex items-center gap-3">
                                        <UserAvatar name={member.name} avatar={member.avatar} className="h-9 w-9 shrink-0" />
                                        <div className="min-w-0 flex-1">
                                            <div className="mb-1.5 flex justify-between gap-2 text-[13px]">
                                                <b className="truncate font-semibold">{member.name}</b>
                                                <span className="shrink-0 text-xs text-muted-foreground tabular-nums">
                                                    {member.completed_tasks}/{member.total_tasks} · {member.completion_rate}%
                                                </span>
                                            </div>
                                            <div className="h-2 overflow-hidden rounded-full bg-muted">
                                                <div className="h-full rounded-full bg-primary" style={{ width: `${member.completion_rate}%` }} />
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {/* Recent Payments */}
            {recentPayments && recentPayments.length > 0 && (
                <div className="animate-fade-up mt-4 overflow-hidden rounded-2xl border bg-card shadow-sm">
                    <div className="flex items-center justify-between gap-3 px-5 pb-3 pt-5">
                        <h3 className="text-lg font-bold">{t('Recent Payments')}</h3>
                        <ViewAll onClick={() => router.get(route('project-payments.index'))} />
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full">
                            <thead className="bg-muted/50">
                                <tr>
                                    {[t('Payment'), t('Project'), t('Customer'), t('Total'), t('Balance'), t('Status'), t('Date')].map((label) => (
                                        <th key={label} className="whitespace-nowrap px-5 py-2.5 text-start text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">{label}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y border-t animate-stagger">
                                {recentPayments.map((payment) => (
                                    <tr key={payment.id} className="cursor-pointer transition-colors hover:bg-primary/5" onClick={() => router.get(route('project-payments.show', payment.id))}>
                                        <td className="whitespace-nowrap px-5 py-3 text-[13px] font-semibold text-primary">{payment.payment_number}</td>
                                        <td className="px-5 py-3 text-[13px]">{payment.project}</td>
                                        <td className="px-5 py-3 text-[13px]">{payment.customer}</td>
                                        <td className="whitespace-nowrap px-5 py-3 text-[13px] font-semibold tabular-nums">{formatCurrency(payment.total_amount)}</td>
                                        <td className="whitespace-nowrap px-5 py-3 text-[13px] font-semibold tabular-nums text-orange-600 dark:text-orange-400">{formatCurrency(payment.balance_amount)}</td>
                                        <td className="px-5 py-3">
                                            <span className={cn("inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold",
                                                payment.status === 'posted' ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : 'bg-muted text-muted-foreground')}>
                                                <span className={cn("h-1.5 w-1.5 rounded-full", payment.status === 'posted' ? 'bg-emerald-500' : 'bg-muted-foreground')} />
                                                {t(payment.status.charAt(0).toUpperCase() + payment.status.slice(1))}
                                            </span>
                                        </td>
                                        <td className="whitespace-nowrap px-5 py-3 text-[13px] text-muted-foreground">{formatDate(payment.payment_date)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}
        </AuthenticatedLayout>
    );
}
