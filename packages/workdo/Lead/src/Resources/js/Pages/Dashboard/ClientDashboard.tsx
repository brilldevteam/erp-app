import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { CalendarDays, CheckCircle2, CircleDollarSign, Clock3, ListTodo, Target, TrendingUp } from 'lucide-react';
import { Cell, Pie, PieChart, ResponsiveContainer, Tooltip } from 'recharts';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import CalendarView from '@/components/calendar-view';
import { cn } from '@/lib/utils';
import { formatCurrency, formatDate } from '@/utils/helpers';

interface Props {
    stats?: { total_deals: number; active_deals: number; won_deals: number; loss_deals: number; total_value: number; completed_tasks: number; pending_tasks: number };
    recentDeals?: any[];
    calendarEvents?: any[];
    dealStatusChart?: Array<{ name: string; value: number }>;
    dealStageChart?: Array<{ name: string; value: number }>;
    monthlyActivity?: Array<{ month: string; deals: number }>;
    recentTasks?: Array<{ id: number; name: string; deal?: string; priority: string; status: string; date: string }>;
}

const panel = 'min-w-0 animate-fade-up rounded-2xl border border-border/60 bg-card shadow-[0_6px_24px_rgba(15,23,42,0.05)] dark:shadow-none';
const tones = {
    sky: ['border-sky-200 bg-sky-50 dark:border-sky-900/60 dark:bg-sky-950/30', 'bg-sky-500', 'border-sky-200 dark:border-sky-900/60'],
    emerald: ['border-emerald-200 bg-emerald-50 dark:border-emerald-900/60 dark:bg-emerald-950/30', 'bg-emerald-500', 'border-emerald-200 dark:border-emerald-900/60'],
    violet: ['border-violet-200 bg-violet-50 dark:border-violet-900/60 dark:bg-violet-950/30', 'bg-violet-500', 'border-violet-200 dark:border-violet-900/60'],
    amber: ['border-amber-200 bg-amber-50 dark:border-amber-900/60 dark:bg-amber-950/30', 'bg-amber-500', 'border-amber-200 dark:border-amber-900/60'],
} as const;

export default function ClientDashboard({ stats, recentDeals = [], calendarEvents = [], dealStatusChart = [], dealStageChart = [], monthlyActivity = [], recentTasks = [] }: Props) {
    const { t } = useTranslation();
    const data = { total_deals: 0, active_deals: 0, won_deals: 0, loss_deals: 0, total_value: 0, completed_tasks: 0, pending_tasks: 0, ...stats };
    const winRate = data.total_deals ? Math.round(data.won_deals / data.total_deals * 100) : 0;
    const maxMonth = Math.max(1, ...monthlyActivity.map(item => item.deals));
    const maxStage = Math.max(1, ...dealStageChart.map(item => item.value));
    const events = calendarEvents.map(event => ({ ...event, color: event.status === 'completed' ? '#10b981' : '#f59e0b', description: `${t('Deal')}: ${event.name || ''} · ${t(event.status || 'pending')}` }));

    return <AuthenticatedLayout breadcrumbs={[{ label: t('CRM') }]} pageTitle={t('Client Dashboard')} pageTitleClass="text-lg">
        <Head title={t('Client Dashboard')} />
        <div className="neumorphic-dashboard space-y-5">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Stat icon={Target} tone="sky" value={data.total_deals} label={t('Assigned Deals')} foot={t('Active Deals')} detail={data.active_deals} onClick={() => router.visit(route('lead.deals.index'))} />
                <Stat icon={CheckCircle2} tone="emerald" value={data.won_deals} label={t('Won Deals')} foot={t('Win Rate')} detail={`${winRate}%`} onClick={() => router.visit(route('lead.deals.index'))} />
                <Stat icon={CircleDollarSign} tone="violet" value={formatCurrency(data.total_value)} label={t('Deal Value')} foot={t('Average Deal')} detail={formatCurrency(data.total_deals ? data.total_value / data.total_deals : 0)} />
                <Stat icon={ListTodo} tone="amber" value={data.pending_tasks} label={t('Pending Tasks')} foot={t('Completed')} detail={data.completed_tasks} />
            </div>

            <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.4fr)_minmax(320px,0.75fr)]">
                <section className={panel}><Title icon={TrendingUp} text={t('Deal Activity')} /><div className="p-5">{monthlyActivity.length ? <div className="relative flex h-56 items-end gap-4 border-b"><div className="pointer-events-none absolute inset-0 flex flex-col justify-between">{[0, 1, 2, 3].map(i => <i key={i} className="border-t border-dashed" />)}</div>{monthlyActivity.map(item => <div key={item.month} className="relative flex h-full flex-1 flex-col justify-end"><div title={`${item.deals}`} className="mx-auto w-7 rounded-t-lg bg-primary" style={{ height: `${Math.max(item.deals / maxMonth * 100, item.deals ? 5 : 0)}%` }} /><span className="mt-2 text-center text-[11px] text-muted-foreground">{item.month}</span></div>)}</div> : <Empty icon={TrendingUp} text={t('No deal activity available')} />}</div></section>
                <section className={panel}><Title icon={Target} text={t('Deal Status')} /><div className="p-5">{dealStatusChart.some(item => item.value) ? <><div className="h-48"><ResponsiveContainer width="100%" height="100%"><PieChart><Pie data={dealStatusChart} dataKey="value" nameKey="name" innerRadius={48} outerRadius={78} paddingAngle={4}>{dealStatusChart.map((item, i) => <Cell key={item.name} fill={['hsl(var(--primary))', '#10b981', '#f43f5e'][i]} />)}</Pie><Tooltip /></PieChart></ResponsiveContainer></div><div className="space-y-2">{dealStatusChart.map((item, i) => <div key={item.name} className="flex justify-between rounded-lg bg-muted/40 px-3 py-2 text-xs"><span>{t(item.name)}</span><b>{item.value}</b></div>)}</div></> : <Empty icon={Target} text={t('No deal data available')} />}</div></section>
            </div>

            <div className="grid grid-cols-1 gap-4 xl:grid-cols-3">
                <section className={panel}><Title icon={Clock3} text={t('Recent Deals')} /><div className="divide-y px-5">{recentDeals.length ? recentDeals.map(deal => <button key={deal.id} type="button" onClick={() => router.visit(route('lead.deals.show', deal.id))} className="flex w-full flex-col gap-2 py-3.5 text-start hover:text-primary xl:flex-row xl:justify-between xl:gap-3"><div className="min-w-0"><p className="truncate text-sm font-semibold">{deal.name}</p><p className="mt-1 text-xs text-muted-foreground">{deal.stage?.name || t('No stage')}</p></div><div className="text-start xl:text-end"><b className="text-sm">{formatCurrency(deal.price || 0)}</b><p className="mt-1 text-[11px] text-muted-foreground">{formatDate(deal.created_at)}</p></div></button>) : <Empty icon={Target} text={t('No recent deals')} />}</div></section>
                <section className={panel}><Title icon={ListTodo} text={t('Deal Tasks')} /><div className="divide-y px-5">{recentTasks.length ? recentTasks.map(task => <div key={task.id} className="flex items-center justify-between gap-3 py-3.5"><div className="min-w-0"><p className="truncate text-sm font-semibold">{task.name}</p><p className="mt-1 truncate text-[11px] text-muted-foreground">{task.deal} · {formatDate(task.date)}</p></div><span className={cn('rounded-full px-2 py-1 text-[10px] font-semibold', task.status === 'Complete' ? 'bg-emerald-500/10 text-emerald-600' : task.priority === 'High' ? 'bg-rose-500/10 text-rose-600' : 'bg-amber-500/10 text-amber-600')}>{task.status === 'Complete' ? t('Complete') : t(task.priority)}</span></div>) : <Empty icon={ListTodo} text={t('No deal tasks found')} />}</div></section>
                <section className={panel}><Title icon={Target} text={t('Deals by Stage')} /><div className="space-y-4 p-5">{dealStageChart.length ? dealStageChart.map(item => <div key={item.name}><div className="mb-1.5 flex justify-between text-sm"><span>{item.name}</span><b>{item.value}</b></div><div className="h-2 rounded-full bg-muted"><div className="h-full rounded-full bg-primary" style={{ width: `${item.value / maxStage * 100}%` }} /></div></div>) : <Empty icon={Target} text={t('No stage data available')} />}</div></section>
            </div>

            <section className={panel}><Title icon={CalendarDays} text={t('Deal Task Calendar')} /><div className="p-4 sm:p-5"><CalendarView events={events} onEventClick={() => {}} onDateClick={() => {}} /></div></section>
        </div>
    </AuthenticatedLayout>;
}

function Stat({ icon: Icon, tone, value, label, foot, detail, onClick }: { icon: React.ComponentType<{ className?: string }>; tone: keyof typeof tones; value: React.ReactNode; label: string; foot: string; detail: React.ReactNode; onClick?: () => void }) { const style = tones[tone]; return <button type="button" onClick={onClick} className={cn('animate-fade-up rounded-2xl border p-4 text-start shadow-sm transition hover:-translate-y-0.5 hover:shadow-md', style[0])}><span className={cn('flex h-9 w-9 items-center justify-center rounded-xl text-white shadow-md', style[1])}><Icon className="h-4 w-4" /></span><p className="mb-3 mt-3 truncate text-base font-bold"><span className="tabular-nums">{value}</span> {label}</p><div className={cn('flex justify-between gap-2 border-t pt-2.5 text-[11px] text-muted-foreground', style[2])}><span>{foot}</span><b className="text-foreground">{detail}</b></div></button>; }
function Title({ icon: Icon, text }: { icon: React.ComponentType<{ className?: string }>; text: string }) { return <div className="border-b p-5"><h2 className="flex items-center gap-2 text-base font-bold"><Icon className="h-5 w-5 text-foreground" />{text}</h2></div>; }
function Empty({ icon: Icon, text }: { icon: React.ComponentType<{ className?: string }>; text: string }) { return <div className="flex min-h-36 flex-col items-center justify-center py-8 text-muted-foreground"><Icon className="mb-2 h-8 w-8 opacity-30" /><p className="text-sm">{text}</p></div>; }
