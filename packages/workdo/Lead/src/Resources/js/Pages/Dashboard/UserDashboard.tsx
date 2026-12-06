import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { CalendarDays, CheckCircle2, CircleDollarSign, Clock3, ListTodo, Target, TrendingUp } from 'lucide-react';
import { Cell, Pie, PieChart, ResponsiveContainer, Tooltip } from 'recharts';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import CalendarView from '@/components/calendar-view';
import { cn } from '@/lib/utils';
import { formatCurrency, formatDate } from '@/utils/helpers';

interface Props {
    stats?: { assigned_leads: number; assigned_deals: number; completed_tasks: number; pending_tasks: number; total_amount: number; won_deals: number; converted_leads: number };
    recentDeals?: any[]; recentLeads?: any[]; calendarEvents?: any[];
    taskStatusChart?: Array<{ name: string; value: number }>;
    taskPriority?: Array<{ name: string; value: number }>;
    monthlyActivity?: Array<{ month: string; leads: number; deals: number }>;
    recentTasks?: Array<{ id: string; name: string; record?: string; type: string; priority: string; status: string; date: string }>;
}

const panel = 'min-w-0 animate-fade-up rounded-2xl border border-border/60 bg-card shadow-[0_6px_24px_rgba(15,23,42,0.05)] dark:shadow-none';
const tones = {
    sky: ['border-sky-200 bg-sky-50 dark:border-sky-900/60 dark:bg-sky-950/30', 'bg-sky-500', 'border-sky-200 dark:border-sky-900/60'],
    emerald: ['border-emerald-200 bg-emerald-50 dark:border-emerald-900/60 dark:bg-emerald-950/30', 'bg-emerald-500', 'border-emerald-200 dark:border-emerald-900/60'],
    violet: ['border-violet-200 bg-violet-50 dark:border-violet-900/60 dark:bg-violet-950/30', 'bg-violet-500', 'border-violet-200 dark:border-violet-900/60'],
    amber: ['border-amber-200 bg-amber-50 dark:border-amber-900/60 dark:bg-amber-950/30', 'bg-amber-500', 'border-amber-200 dark:border-amber-900/60'],
} as const;

export default function UserDashboard({ stats, recentDeals = [], recentLeads = [], calendarEvents = [], taskStatusChart = [], taskPriority = [], monthlyActivity = [], recentTasks = [] }: Props) {
    const { t } = useTranslation();
    const data = { assigned_leads: 0, assigned_deals: 0, completed_tasks: 0, pending_tasks: 0, total_amount: 0, won_deals: 0, converted_leads: 0, ...stats };
    const totalTasks = data.completed_tasks + data.pending_tasks;
    const completionRate = totalTasks ? Math.round(data.completed_tasks / totalTasks * 100) : 0;
    const maxMonth = Math.max(1, ...monthlyActivity.flatMap(item => [item.leads, item.deals]));
    const totalPriority = taskPriority.reduce((sum, item) => sum + item.value, 0);
    const events = calendarEvents.map(event => ({ ...event, color: event.status === 'completed' ? '#10b981' : event.type === 'Lead Task' ? '#3b82f6' : '#f59e0b', description: `${event.type}: ${event.name || ''} · ${t(event.status || 'pending')}` }));

    return <AuthenticatedLayout breadcrumbs={[{ label: t('CRM') }]} pageTitle={t('Staff Dashboard')} pageTitleClass="text-lg">
        <Head title={t('Staff Dashboard')} />
        <div className="neumorphic-dashboard space-y-5">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Stat icon={TrendingUp} tone="sky" value={data.assigned_leads} label={t('Assigned Leads')} foot={t('Converted')} detail={data.converted_leads} onClick={() => router.visit(route('lead.leads.index'))} />
                <Stat icon={Target} tone="emerald" value={data.assigned_deals} label={t('Assigned Deals')} foot={t('Won Deals')} detail={data.won_deals} onClick={() => router.visit(route('lead.deals.index'))} />
                <Stat icon={CheckCircle2} tone="violet" value={data.completed_tasks} label={t('Completed Tasks')} foot={t('Completion Rate')} detail={`${completionRate}%`} />
                <Stat icon={CircleDollarSign} tone="amber" value={formatCurrency(data.total_amount)} label={t('Deal Value')} foot={t('Pending Tasks')} detail={data.pending_tasks} />
            </div>

            <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.45fr)_minmax(320px,0.75fr)]">
                <section className={panel}><Title icon={TrendingUp} text={t('My CRM Activity')} /><div className="p-5"><div className="mb-4 flex justify-end gap-4 text-xs text-muted-foreground"><span>● {t('Leads')}</span><span className="text-emerald-600">● {t('Deals')}</span></div>{monthlyActivity.length ? <div className="relative flex h-56 items-end gap-3 border-b"><div className="pointer-events-none absolute inset-0 flex flex-col justify-between">{[0, 1, 2, 3].map(i => <i key={i} className="border-t border-dashed" />)}</div>{monthlyActivity.map(item => <div key={item.month} className="relative flex h-full flex-1 flex-col justify-end"><div className="flex h-full items-end justify-center gap-1"><div title={`${t('Leads')}: ${item.leads}`} className="w-4 rounded-t bg-primary" style={{ height: `${Math.max(item.leads / maxMonth * 100, item.leads ? 4 : 0)}%` }} /><div title={`${t('Deals')}: ${item.deals}`} className="w-4 rounded-t bg-emerald-500" style={{ height: `${Math.max(item.deals / maxMonth * 100, item.deals ? 4 : 0)}%` }} /></div><span className="mt-2 text-center text-[11px] text-muted-foreground">{item.month}</span></div>)}</div> : <Empty icon={TrendingUp} text={t('No CRM activity available')} />}</div></section>
                <section className={panel}><Title icon={CheckCircle2} text={t('Task Status')} /><div className="p-5">{taskStatusChart.some(item => item.value) ? <><div className="h-48"><ResponsiveContainer width="100%" height="100%"><PieChart><Pie data={taskStatusChart} dataKey="value" nameKey="name" innerRadius={48} outerRadius={78} paddingAngle={4}>{taskStatusChart.map((item, i) => <Cell key={item.name} fill={i === 0 ? '#10b981' : '#f59e0b'} />)}</Pie><Tooltip /></PieChart></ResponsiveContainer></div>{taskStatusChart.map((item, i) => <div key={item.name} className="mb-2 flex justify-between rounded-lg bg-muted/40 px-3 py-2 text-xs"><span>{t(item.name)}</span><b>{item.value}</b></div>)}</> : <Empty icon={ListTodo} text={t('No task data available')} />}</div></section>
            </div>

            <div className="grid grid-cols-1 gap-4 xl:grid-cols-3">
                <section className={panel}><Title icon={Clock3} text={t('Recent Assigned Deals')} /><Records type="deal" items={recentDeals} t={t} /></section>
                <section className={panel}><Title icon={TrendingUp} text={t('Recent Assigned Leads')} /><Records type="lead" items={recentLeads} t={t} /></section>
                <section className={panel}><Title icon={ListTodo} text={t('Recent Tasks')} /><div className="divide-y px-5">{recentTasks.length ? recentTasks.map(task => <div key={task.id} className="flex justify-between gap-3 py-3.5"><div className="min-w-0"><p className="truncate text-sm font-semibold">{task.name}</p><p className="mt-1 truncate text-[11px] text-muted-foreground">{t(task.type)} · {task.record} · {formatDate(task.date)}</p></div><span className={cn('h-fit rounded-full px-2 py-1 text-[10px] font-semibold', task.status === 'Complete' ? 'bg-emerald-500/10 text-emerald-600' : task.priority === 'High' ? 'bg-rose-500/10 text-rose-600' : 'bg-amber-500/10 text-amber-600')}>{task.status === 'Complete' ? t('Complete') : t(task.priority)}</span></div>) : <Empty icon={ListTodo} text={t('No tasks found')} />}</div></section>
            </div>

            <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,0.65fr)_minmax(0,1.35fr)]">
                <section className={panel}><Title icon={Target} text={t('Task Priority')} /><div className="space-y-5 p-5">{taskPriority.map(item => { const percent = totalPriority ? Math.round(item.value / totalPriority * 100) : 0; return <div key={item.name}><div className="mb-1.5 flex justify-between text-sm"><span>{t(item.name)}</span><b>{item.value} · {percent}%</b></div><div className="h-2 rounded-full bg-muted"><div className={cn('h-full rounded-full', item.name === 'High' ? 'bg-rose-500' : item.name === 'Medium' ? 'bg-amber-500' : 'bg-sky-500')} style={{ width: `${percent}%` }} /></div></div>; })}</div></section>
                <section className={panel}><Title icon={CalendarDays} text={t('My Task Calendar')} /><div className="p-4"><CalendarView events={events} onEventClick={() => {}} onDateClick={() => {}} /></div></section>
            </div>
        </div>
    </AuthenticatedLayout>;
}

function Records({ type, items, t }: { type: 'lead' | 'deal'; items: any[]; t: (key: string) => string }) { return <div className="divide-y px-5">{items.length ? items.map(item => <button key={item.id} type="button" onClick={() => router.visit(route(type === 'deal' ? 'lead.deals.show' : 'lead.leads.show', item.id))} className="flex w-full flex-col gap-2 py-3.5 text-start hover:text-primary xl:flex-row xl:justify-between xl:gap-3"><div className="min-w-0"><p className="truncate text-sm font-semibold">{item.name}</p><p className="mt-1 truncate text-xs text-muted-foreground">{type === 'deal' ? item.stage?.name || t('No stage') : item.subject || t('No subject')}</p></div><div className="shrink-0 text-start xl:text-end">{type === 'deal' && <b className="text-sm">{formatCurrency(item.price || 0)}</b>}<p className="mt-1 text-[11px] text-muted-foreground">{formatDate(item.created_at)}</p></div></button>) : <Empty icon={type === 'deal' ? Target : TrendingUp} text={t(type === 'deal' ? 'No assigned deals' : 'No assigned leads')} />}</div>; }
function Stat({ icon: Icon, tone, value, label, foot, detail, onClick }: { icon: React.ComponentType<{ className?: string }>; tone: keyof typeof tones; value: React.ReactNode; label: string; foot: string; detail: React.ReactNode; onClick?: () => void }) { const style = tones[tone]; return <button type="button" onClick={onClick} className={cn('animate-fade-up rounded-2xl border p-4 text-start shadow-sm transition hover:-translate-y-0.5 hover:shadow-md', style[0])}><span className={cn('flex h-9 w-9 items-center justify-center rounded-xl text-white', style[1])}><Icon className="h-4 w-4" /></span><p className="mb-3 mt-3 truncate text-base font-bold"><span className="tabular-nums">{value}</span> {label}</p><div className={cn('flex justify-between border-t pt-2.5 text-[11px] text-muted-foreground', style[2])}><span>{foot}</span><b className="text-foreground">{detail}</b></div></button>; }
function Title({ icon: Icon, text }: { icon: React.ComponentType<{ className?: string }>; text: string }) { return <div className="border-b p-5"><h2 className="flex items-center gap-2 text-base font-bold"><Icon className="h-5 w-5 text-foreground" />{text}</h2></div>; }
function Empty({ icon: Icon, text }: { icon: React.ComponentType<{ className?: string }>; text: string }) { return <div className="flex min-h-36 flex-col items-center justify-center py-8 text-muted-foreground"><Icon className="mb-2 h-8 w-8 opacity-30" /><p className="text-sm">{text}</p></div>; }
