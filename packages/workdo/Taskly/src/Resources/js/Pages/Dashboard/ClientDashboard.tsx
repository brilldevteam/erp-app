import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Head, usePage, router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { FolderKanban, CheckSquare, Clock, Receipt, Check, ChevronRight, ListTodo, DollarSign } from 'lucide-react';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { cn } from '@/lib/utils';

interface Task {
    id: number;
    title: string;
    priority: string;
    project: string;
    stage: string;
    stage_color?: string;
    assignee: string;
    created_at: string;
    is_completed: boolean;
}

interface ProjectProgress {
    name: string;
    progress: number;
    total_tasks: number;
    completed_tasks: number;
    status: string;
}

interface ClientProject {
    id: number;
    name: string;
    status: string;
    start_date: string;
    end_date: string;
}

interface ClientDashboardProps {
    stats: {
        total_projects: number;
        total_tasks: number;
        completed_tasks: number;
        completion_rate: number;
        pending_tasks: number;
    };
    recentTasks: Task[];
    projectProgress: ProjectProgress[];
    clientProjects: ClientProject[];
    paymentStats: {
        total_payments: number;
        total_amount: number;
        paid_amount: number;
        balance_amount: number;
    };
    recentPayments: Array<{
        id: number;
        payment_number: string;
        project: string;
        total_amount: number;
        balance_amount: number;
        status: string;
        payment_date: string;
    }>;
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

const getStatusClass = (status: string) => {
    switch (status?.toLowerCase()) {
        case 'finished': return 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400';
        case 'ongoing': return 'bg-blue-500/10 text-blue-600 dark:text-blue-400';
        case 'onhold':
        case 'on hold': return 'bg-amber-500/10 text-amber-600 dark:text-amber-400';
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

// 270° completion ring - same as StaffDashboard
function CompletionRing({ value, label }: { value: number; label: string }) {
    const radius = 80;
    const circumference = 2 * Math.PI * radius;
    const arc = circumference * 0.75;
    const filled = arc * (Math.min(Math.max(value, 0), 100) / 100);

    return (
        <div className="relative mx-auto my-3 flex h-[190px] w-[190px] items-center justify-center">
            <svg className="h-full w-full -rotate-[135deg]" viewBox="0 0 200 200">
                <circle cx="100" cy="100" r={radius} fill="none" strokeWidth="14" strokeLinecap="round"
                    className="stroke-muted/40" strokeDasharray={`${arc} ${circumference}`} />
                <circle cx="100" cy="100" r={radius} fill="none" strokeWidth="14" strokeLinecap="round"
                    className="stroke-primary transition-all duration-1000 ease-out"
                    strokeDasharray={`${filled} ${circumference}`} />
            </svg>
            <div className="absolute inset-0 flex flex-col items-center justify-center text-center">
                <span className="text-3xl font-bold tracking-tight tabular-nums">{value}%</span>
                <span className="text-xs text-muted-foreground">{label}</span>
            </div>
        </div>
    );
}

const statTones = {
    sky: { card: 'border-sky-200 bg-sky-50 hover:border-sky-300 dark:border-sky-900/60 dark:bg-sky-950/30', icon: 'bg-sky-500 shadow-sky-500/30', line: 'border-sky-200/80 dark:border-sky-900/60' },
    emerald: { card: 'border-emerald-200 bg-emerald-50 hover:border-emerald-300 dark:border-emerald-900/60 dark:bg-emerald-950/30', icon: 'bg-emerald-500 shadow-emerald-500/30', line: 'border-emerald-200/80 dark:border-emerald-900/60' },
    amber: { card: 'border-amber-200 bg-amber-50 hover:border-amber-300 dark:border-amber-900/60 dark:bg-amber-950/30', icon: 'bg-amber-500 shadow-amber-500/30', line: 'border-amber-200/80 dark:border-amber-900/60' },
    violet: { card: 'border-violet-200 bg-violet-50 hover:border-violet-300 dark:border-violet-900/60 dark:bg-violet-950/30', icon: 'bg-violet-500 shadow-violet-500/30', line: 'border-violet-200/80 dark:border-violet-900/60' },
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

export default function ClientDashboard() {
    const { t } = useTranslation();
    const {
        stats,
        recentTasks = [],
        projectProgress = [],
        clientProjects = [],
        paymentStats,
        recentPayments = [],
    } = usePage<ClientDashboardProps>().props;

    const paidPct = paymentStats?.total_amount > 0
        ? Math.round((paymentStats.paid_amount / paymentStats.total_amount) * 100)
        : 0;

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Client Dashboard') }]}
            pageTitle={t('Client Dashboard')}
            pageTitleClass="text-lg"
        >
            <Head title={t('Client Dashboard')} />

            <div className="neumorphic-dashboard space-y-4">
                {/* Stat Tiles */}
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <StatTile
                        icon={FolderKanban}
                        tone="sky"
                        value={stats.total_projects}
                        label={t('Projects')}
                        footLabel={t('Total tasks')}
                        footValue={stats.total_tasks}
                        onClick={() => router.get(route('project.index'))}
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
                        icon={Receipt}
                        tone="violet"
                        value={paymentStats?.total_payments ?? 0}
                        label={t('Payments')}
                        footLabel={t('Paid')}
                        footValue={`${paidPct}%`}
                        onClick={() => router.get(route('project-payments.index'))}
                    />
                </div>

                {/* Main Grid */}
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                    {/* Left: Progress ring + Payment summary */}
                    <div className="flex flex-col gap-4 lg:col-span-1">
                        {/* Task Completion */}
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

                        {/* Payment Summary */}
                        <div className={cardClass}>
                            <CardHeading
                                title={t('Payments')}
                                action={<ViewAll onClick={() => router.get(route('project-payments.index'))} />}
                            />
                            <div className="space-y-2.5">
                                <div className="rounded-xl border p-3">
                                    <p className="text-[11px] text-muted-foreground">{t('Total Amount')}</p>
                                    <p className="mt-1 text-lg font-bold tabular-nums">{formatCurrency(paymentStats?.total_amount ?? 0)}</p>
                                </div>
                                <div className="rounded-xl border p-3">
                                    <p className="text-[11px] text-muted-foreground">{t('Paid Amount')}</p>
                                    <p className="mt-1 text-lg font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{formatCurrency(paymentStats?.paid_amount ?? 0)}</p>
                                </div>
                                <div className="rounded-xl border p-3">
                                    <p className="text-[11px] text-muted-foreground">{t('Balance Due')}</p>
                                    <p className="mt-1 text-lg font-bold tabular-nums text-orange-600 dark:text-orange-400">{formatCurrency(paymentStats?.balance_amount ?? 0)}</p>
                                </div>
                            </div>
                            {/* Paid progress bar */}
                            <div className="mt-3">
                                <div className="mb-1 flex justify-between text-[11px] text-muted-foreground">
                                    <span>{t('Payment progress')}</span>
                                    <span className="font-semibold text-foreground">{paidPct}%</span>
                                </div>
                                <div className="h-2 overflow-hidden rounded-full bg-muted">
                                    <div className="h-full rounded-full bg-primary transition-all duration-500" style={{ width: `${paidPct}%` }} />
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Right: Projects + Recent Tasks */}
                    <div className="flex min-w-0 flex-col gap-4 lg:col-span-2">
                        {/* Project Progress */}
                        <div className={cardClass}>
                            <CardHeading
                                title={t('Projects')}
                                description={`${projectProgress.length} ${t('projects assigned to you')}`}
                                action={<ViewAll onClick={() => router.get(route('project.index'))} />}
                            />
                            {projectProgress.length === 0 ? (
                                <div className="flex h-36 flex-col items-center justify-center gap-2 text-sm text-muted-foreground">
                                    <FolderKanban className="h-6 w-6" />
                                    {t('No projects assigned')}
                                </div>
                            ) : (
                                <div className="divide-y">
                                    {projectProgress.map((project, index) => (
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

                        {/* Recent Tasks */}
                        <div className={cardClass}>
                            <CardHeading
                                title={t('Recent Tasks')}
                                description={t('Latest activities in your projects')}
                                action={<ViewAll onClick={() => router.get(route('project.tasks.index'))} />}
                            />
                            {recentTasks.length === 0 ? (
                                <div className="flex h-36 flex-col items-center justify-center gap-2 text-sm text-muted-foreground">
                                    <ListTodo className="h-6 w-6" />
                                    {t('No tasks found in your projects')}
                                </div>
                            ) : (
                                <div className="divide-y">
                                    {recentTasks.map((task) => (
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
                                                <p className="mt-0.5 text-[10.5px] text-muted-foreground">{task.created_at}</p>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {/* Recent Payments Table */}
                {recentPayments.length > 0 && (
                    <div className="animate-fade-up overflow-hidden rounded-2xl border bg-card shadow-sm">
                        <div className="flex items-center justify-between gap-3 px-5 pb-3 pt-5">
                            <div>
                                <h3 className="text-lg font-bold">{t('Recent Payments')}</h3>
                                <p className="text-xs text-muted-foreground">{t('Your latest payment invoices')}</p>
                            </div>
                            <ViewAll onClick={() => router.get(route('project-payments.index'))} />
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full">
                                <thead className="bg-muted/50">
                                    <tr>
                                        {[t('Payment #'), t('Project'), t('Total'), t('Balance'), t('Status'), t('Date')].map((label) => (
                                            <th key={label} className="whitespace-nowrap px-5 py-2.5 text-start text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">{label}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y border-t">
                                    {recentPayments.map((payment) => (
                                        <tr
                                            key={payment.id}
                                            className="cursor-pointer transition-colors hover:bg-primary/5"
                                            onClick={() => router.get(route('project-payments.show', payment.id))}
                                        >
                                            <td className="whitespace-nowrap px-5 py-3 text-[13px] font-semibold text-primary">{payment.payment_number}</td>
                                            <td className="px-5 py-3 text-[13px]">{payment.project}</td>
                                            <td className="whitespace-nowrap px-5 py-3 text-[13px] font-semibold tabular-nums">{formatCurrency(payment.total_amount)}</td>
                                            <td className="whitespace-nowrap px-5 py-3 text-[13px] font-semibold tabular-nums text-orange-600 dark:text-orange-400">{formatCurrency(payment.balance_amount)}</td>
                                            <td className="px-5 py-3">
                                                <span className={cn(
                                                    "inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold",
                                                    payment.status === 'posted'
                                                        ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                                                        : 'bg-muted text-muted-foreground'
                                                )}>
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
            </div>
        </AuthenticatedLayout>
    );
}
