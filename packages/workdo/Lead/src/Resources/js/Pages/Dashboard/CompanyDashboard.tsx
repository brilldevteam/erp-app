import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { BarChart3, CalendarDays, CheckCircle2, CircleDollarSign, Clock3, GitBranch, ListTodo, PhoneCall, Radio, Target, TrendingUp, UserRoundCheck, Users } from 'lucide-react';
import { Cell, Pie, PieChart, ResponsiveContainer, Tooltip } from 'recharts';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import CalendarView from '@/components/calendar-view';
import { BarChart } from '@/components/charts/BarChart';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { formatCurrency, formatDate } from '@/utils/helpers';

interface Stats { total_leads: number; total_deals: number; total_users: number; total_clients: number; converted_leads: number; won_deals: number; total_deal_value: number; pending_lead_tasks: number; pending_deal_tasks: number; completed_tasks: number }
interface Props { stats?: Stats; recentDeals?: any[]; recentLeads?: any[]; calendarEvents?: any[]; dealCallsChart?: Array<{ name: string; value: number }>; dealStageChart?: Array<{ name: string; deals: number }>; pipelines?: Array<{ id: number; name: string }>; monthlyActivity?: Array<{ month: string; leads: number; deals: number }>; taskPriority?: Array<{ name: string; value: number }>; sourcePerformance?: Array<{ name: string; leads: number; deals: number }>; pipelineOverview?: Array<{ id: number; name: string; leads: number; deals: number; value: number }>; recentTasks?: Array<{ id: string; name: string; record?: string; type: string; priority: string; status: string; date: string }> }

const tones = {
    sky: { card: 'border-sky-200 bg-sky-50 dark:border-sky-900/60 dark:bg-sky-950/30', icon: 'bg-sky-500 shadow-sky-500/30', line: 'border-sky-200 dark:border-sky-900/60' },
    emerald: { card: 'border-emerald-200 bg-emerald-50 dark:border-emerald-900/60 dark:bg-emerald-950/30', icon: 'bg-emerald-500 shadow-emerald-500/30', line: 'border-emerald-200 dark:border-emerald-900/60' },
    violet: { card: 'border-violet-200 bg-violet-50 dark:border-violet-900/60 dark:bg-violet-950/30', icon: 'bg-violet-500 shadow-violet-500/30', line: 'border-violet-200 dark:border-violet-900/60' },
    amber: { card: 'border-amber-200 bg-amber-50 dark:border-amber-900/60 dark:bg-amber-950/30', icon: 'bg-amber-500 shadow-amber-500/30', line: 'border-amber-200 dark:border-amber-900/60' },
};
const panel = 'min-w-0 animate-fade-up rounded-2xl border border-border/60 bg-card shadow-[0_6px_24px_rgba(15,23,42,0.05)] dark:shadow-none';

function StatTile({ icon: Icon, tone, value, label, footLabel, footValue, onClick }: { icon: React.ComponentType<{ className?: string }>; tone: keyof typeof tones; value: React.ReactNode; label: string; footLabel: string; footValue: React.ReactNode; onClick?: () => void }) {
    return <button type="button" onClick={onClick} className={cn('animate-fade-up rounded-2xl border p-4 text-start shadow-sm transition-all hover:-translate-y-0.5 hover:shadow-md', tones[tone].card)}>
        <span className={cn('flex h-9 w-9 items-center justify-center rounded-xl text-white shadow-md', tones[tone].icon)}><Icon className="h-4 w-4" /></span>
        <p className="mb-3 mt-3 truncate text-base font-bold"><span className="tabular-nums">{value}</span> {label}</p>
        <div className={cn('flex items-center justify-between gap-2 border-t pt-2.5 text-[11px] text-muted-foreground', tones[tone].line)}><span className="truncate">{footLabel}</span><strong className="shrink-0 text-foreground tabular-nums">{footValue}</strong></div>
    </button>;
}

export default function CompanyDashboard({ stats, recentDeals = [], recentLeads = [], calendarEvents = [], dealCallsChart = [], dealStageChart = [], pipelines = [], monthlyActivity = [], taskPriority = [], sourcePerformance = [], pipelineOverview = [], recentTasks = [] }: Props) {
    const { t } = useTranslation();
    const [selectedPipeline, setSelectedPipeline] = useState(pipelines[0]?.id?.toString() || '');
    const data: Stats = { total_leads: 0, total_deals: 0, total_users: 0, total_clients: 0, converted_leads: 0, won_deals: 0, total_deal_value: 0, pending_lead_tasks: 0, pending_deal_tasks: 0, completed_tasks: 0, ...stats };
    const conversionRate = data.total_leads ? Math.round(data.converted_leads / data.total_leads * 100) : 0;
    const winRate = data.total_deals ? Math.round(data.won_deals / data.total_deals * 100) : 0;
    const totalCalls = dealCallsChart.reduce((sum, item) => sum + item.value, 0);
    const maxMonthly = Math.max(1, ...monthlyActivity.flatMap(item => [item.leads, item.deals]));
    const maxSource = Math.max(1, ...sourcePerformance.map(item => item.leads + item.deals));
    const totalPriorities = taskPriority.reduce((sum, item) => sum + item.value, 0);
    const events = calendarEvents.map(event => ({ ...event, color: event.status === 'completed' ? '#10b981' : event.type === 'Lead Task' ? '#3b82f6' : '#f59e0b', description: `${event.type}: ${event.name || ''} - ${t('Status')}: ${t(event.status || 'Pending')}` }));

    return <AuthenticatedLayout breadcrumbs={[{ label: t('CRM') }]} pageTitle={t('CRM Dashboard')} pageTitleClass="text-lg">
        <Head title={t('CRM Dashboard')} />
        <div className="neumorphic-dashboard space-y-5">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatTile icon={TrendingUp} tone="sky" value={data.total_leads} label={t('Leads')} footLabel={t('Converted Leads')} footValue={`${data.converted_leads} (${conversionRate}%)`} onClick={() => router.visit(route('lead.leads.index'))} />
                <StatTile icon={Target} tone="emerald" value={data.total_deals} label={t('Deals')} footLabel={t('Won Deals')} footValue={`${data.won_deals} (${winRate}%)`} onClick={() => router.visit(route('lead.deals.index'))} />
                <StatTile icon={CircleDollarSign} tone="violet" value={formatCurrency(data.total_deal_value)} label={t('Pipeline Value')} footLabel={t('Active Pipelines')} footValue={pipelines.length} onClick={() => router.visit(route('lead.deals.index'))} />
                <StatTile icon={Users} tone="amber" value={data.total_users} label={t('Team Members')} footLabel={t('Clients')} footValue={data.total_clients} onClick={() => router.visit(route('users.index'))} />
            </div>

            <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.45fr)_minmax(340px,0.8fr)]">
                <section className={panel}>
                    <PanelTitle icon={TrendingUp} title={t('CRM Growth')} subtitle={t('Leads and deals created during the last 6 months')} />
                    <div className="p-5">
                        <div className="mb-5 flex items-center justify-end gap-4 text-xs text-muted-foreground"><span className="flex items-center gap-1.5"><i className="h-2.5 w-2.5 rounded-sm bg-primary" />{t('Leads')}</span><span className="flex items-center gap-1.5"><i className="h-2.5 w-2.5 rounded-sm bg-emerald-500" />{t('Deals')}</span></div>
                        {monthlyActivity.length ? <div className="relative flex h-56 items-end gap-3 border-b">
                            <div className="pointer-events-none absolute inset-0 flex flex-col justify-between">{[0, 1, 2, 3].map(line => <div key={line} className="border-t border-dashed border-border/70" />)}</div>
                            {monthlyActivity.map(item => <div key={item.month} className="relative flex h-full flex-1 flex-col justify-end"><div className="flex h-full items-end justify-center gap-1.5"><div title={`${t('Leads')}: ${item.leads}`} className="w-4 rounded-t-md bg-primary transition-all" style={{ height: `${Math.max(item.leads / maxMonthly * 100, item.leads ? 4 : 0)}%` }} /><div title={`${t('Deals')}: ${item.deals}`} className="w-4 rounded-t-md bg-emerald-500 transition-all" style={{ height: `${Math.max(item.deals / maxMonthly * 100, item.deals ? 4 : 0)}%` }} /></div><span className="mt-2 text-center text-[11px] text-muted-foreground">{item.month}</span></div>)}
                        </div> : <Empty icon={TrendingUp} text={t('No monthly activity available')} />}
                    </div>
                </section>
                <section className={panel}>
                    <PanelTitle icon={ListTodo} title={t('Upcoming CRM Work')} subtitle={t('Latest lead and deal tasks')} />
                    <div className="divide-y px-5">{recentTasks.length ? recentTasks.map(task => <div key={task.id} className="grid grid-cols-[32px_minmax(0,1fr)_auto] items-center gap-3 py-3"><span className={cn('flex h-8 w-8 items-center justify-center rounded-lg', task.type === 'Lead' ? 'bg-sky-500/10 text-sky-600' : 'bg-emerald-500/10 text-emerald-600')}><ListTodo className="h-4 w-4" /></span><div className="min-w-0"><p className="truncate text-sm font-semibold">{task.name}</p><p className="truncate text-[11px] text-muted-foreground">{t(task.type)} · {task.record || t('No record')} · {formatDate(task.date)}</p></div><span className={cn('rounded-full px-2 py-1 text-[10px] font-semibold', task.status === 'Complete' ? 'bg-emerald-500/10 text-emerald-600' : task.priority === 'High' ? 'bg-rose-500/10 text-rose-600' : 'bg-amber-500/10 text-amber-600')}>{task.status === 'Complete' ? t('Complete') : t(task.priority)}</span></div>) : <Empty icon={ListTodo} text={t('No CRM tasks found')} />}</div>
                </section>
            </div>

            <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.65fr)_minmax(300px,0.75fr)]">
                <section className={panel}>
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b p-5"><h2 className="flex items-center gap-2 text-base font-bold"><BarChart3 className="h-5 w-5 text-foreground" />{t('Deals by Stage')}</h2>
                        <Select value={selectedPipeline} onValueChange={value => { setSelectedPipeline(value); router.get(route('lead.index'), { pipeline_id: value }, { preserveState: true, preserveScroll: true, only: ['dealStageChart'] }); }}><SelectTrigger className="w-[180px]"><SelectValue placeholder={t('Select Pipeline')} /></SelectTrigger><SelectContent>{pipelines.map(p => <SelectItem key={p.id} value={p.id.toString()}>{p.name}</SelectItem>)}</SelectContent></Select>
                    </div>
                    <div className="p-5">{dealStageChart.length ? <BarChart data={dealStageChart} dataKey="deals" xAxisKey="name" color="hsl(var(--primary))" height={290} showGrid showTooltip /> : <Empty icon={BarChart3} text={t('No stage data available')} />}</div>
                </section>
                <section className={panel}><PanelTitle icon={PhoneCall} title={t('CRM Calls')} subtitle={`${totalCalls} ${t('total recorded calls')}`} /><div className="p-5">{dealCallsChart.length ? <><div className="h-[205px]"><ResponsiveContainer width="100%" height="100%"><PieChart><Pie data={dealCallsChart} dataKey="value" nameKey="name" innerRadius={52} outerRadius={82} paddingAngle={4}>{dealCallsChart.map((item, i) => <Cell key={item.name} fill={i === 0 ? 'hsl(var(--primary))' : '#10b981'} />)}</Pie><Tooltip /></PieChart></ResponsiveContainer></div><div className="space-y-2">{dealCallsChart.map((item, i) => <div key={item.name} className="flex items-center justify-between rounded-xl bg-muted/50 px-3 py-2 text-xs"><span className="flex items-center gap-2"><i className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: i === 0 ? 'hsl(var(--primary))' : '#10b981' }} />{t(item.name)}</span><strong>{item.value}</strong></div>)}</div></> : <Empty icon={PhoneCall} text={t('No call data available')} />}</div></section>
            </div>

            <div className="grid grid-cols-1 gap-4 xl:grid-cols-3 max-[1024px]:!grid-cols-1">
                <section className={panel}><PanelTitle icon={Clock3} title={t('Recent Deals')} /><RecentDeals items={recentDeals} t={t} /></section>
                <section className={panel}><PanelTitle icon={UserRoundCheck} title={t('Recent Leads')} /><RecentLeads items={recentLeads} t={t} /></section>
                <section className={panel}><PanelTitle icon={CheckCircle2} title={t('Task Overview')} /><div className="space-y-3 p-5">{[[t('Pending Lead Tasks'), data.pending_lead_tasks, 'bg-sky-500'], [t('Pending Deal Tasks'), data.pending_deal_tasks, 'bg-amber-500'], [t('Completed Tasks'), data.completed_tasks, 'bg-emerald-500']].map(([label, value, color]) => <div key={String(label)} className="flex items-center justify-between rounded-xl border bg-muted/20 p-3"><span className="flex items-center gap-2 text-sm"><i className={cn('h-2.5 w-2.5 rounded-full', color)} />{label}</span><strong className="tabular-nums">{value}</strong></div>)}</div></section>
            </div>

            <div className="grid grid-cols-1 gap-4 xl:grid-cols-3 max-[1024px]:!grid-cols-1">
                <section className={panel}><PanelTitle icon={GitBranch} title={t('Pipeline Overview')} subtitle={t('Lead, deal and value by pipeline')} /><div className="divide-y px-5">{pipelineOverview.length ? pipelineOverview.slice(0, 5).map(item => <div key={item.id} className="py-3"><div className="flex items-center justify-between gap-3"><p className="truncate text-sm font-semibold">{item.name}</p><strong className="text-sm tabular-nums">{formatCurrency(item.value)}</strong></div><p className="mt-1 text-[11px] text-muted-foreground">{item.leads} {t('Leads')} · {item.deals} {t('Deals')}</p></div>) : <Empty icon={GitBranch} text={t('No pipeline data available')} />}</div></section>
                <section className={panel}><PanelTitle icon={Radio} title={t('Top Sources')} subtitle={t('Where your CRM records come from')} /><div className="space-y-4 p-5">{sourcePerformance.length ? sourcePerformance.map(item => <div key={item.name}><div className="mb-1.5 flex justify-between gap-2 text-sm"><span className="truncate">{item.name}</span><strong>{item.leads + item.deals}</strong></div><div className="h-2 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary" style={{ width: `${(item.leads + item.deals) / maxSource * 100}%` }} /></div><p className="mt-1 text-[10px] text-muted-foreground">{item.leads} {t('Leads')} · {item.deals} {t('Deals')}</p></div>) : <Empty icon={Radio} text={t('No source data available')} />}</div></section>
                <section className={panel}><PanelTitle icon={CheckCircle2} title={t('Task Priority')} subtitle={t('Workload by urgency')} /><div className="space-y-5 p-5">{taskPriority.length ? taskPriority.map(item => { const percentage = totalPriorities ? Math.round(item.value / totalPriorities * 100) : 0; return <div key={item.name}><div className="mb-1.5 flex justify-between text-sm"><span>{t(item.name)}</span><strong>{item.value} · {percentage}%</strong></div><div className="h-2 overflow-hidden rounded-full bg-muted"><div className={cn('h-full rounded-full', item.name === 'High' ? 'bg-rose-500' : item.name === 'Medium' ? 'bg-amber-500' : 'bg-sky-500')} style={{ width: `${percentage}%` }} /></div></div>; }) : <Empty icon={CheckCircle2} text={t('No task priority data available')} />}</div></section>
            </div>

            <section className={panel}><PanelTitle icon={CalendarDays} title={t('CRM Task Calendar')} subtitle={t('Lead and deal follow-ups in one view')} /><div className="p-4 sm:p-5"><CalendarView events={events} onEventClick={() => {}} onDateClick={() => {}} /></div></section>
        </div>
    </AuthenticatedLayout>;
}

function PanelTitle({ icon: Icon, title }: { icon: React.ComponentType<{ className?: string }>; title: string; subtitle?: string }) { return <div className="border-b p-5"><h2 className="flex items-center gap-2 text-base font-bold"><Icon className="h-5 w-5 text-foreground" />{title}</h2></div>; }
function RecentDeals({ items, t }: { items: any[]; t: (key: string) => string }) { return <div className="divide-y px-5">{items.length ? items.map(item => <button type="button" key={item.id} onClick={() => router.visit(route('lead.deals.show', item.id))} className="flex w-full flex-col gap-2 py-3.5 text-start hover:text-primary xl:flex-row xl:items-center xl:justify-between xl:gap-3"><div className="min-w-0"><p className="truncate text-sm font-semibold">{item.name}</p><p className="mt-1 truncate text-xs text-muted-foreground">{item.stage?.name || t('No stage')}</p></div><div className="shrink-0 text-start xl:text-end"><p className="text-sm font-bold tabular-nums">{formatCurrency(item.price || 0)}</p><p className="mt-1 text-[11px] text-muted-foreground">{formatDate(item.created_at)}</p></div></button>) : <Empty icon={Target} text={t('No recent deals')} />}</div>; }
function RecentLeads({ items, t }: { items: any[]; t: (key: string) => string }) { return <div className="divide-y px-5">{items.length ? items.map(item => <button type="button" key={item.id} onClick={() => router.visit(route('lead.leads.show', item.id))} className="flex w-full flex-col gap-2 py-3.5 text-start hover:text-primary xl:flex-row xl:items-center xl:justify-between xl:gap-3"><div className="min-w-0"><p className="truncate text-sm font-semibold">{item.name}</p><p className="mt-1 truncate text-xs text-muted-foreground">{item.subject || t('No subject')}</p></div><span className="shrink-0 text-[11px] text-muted-foreground">{formatDate(item.created_at)}</span></button>) : <Empty icon={TrendingUp} text={t('No recent leads')} />}</div>; }
function Empty({ icon: Icon, text }: { icon: React.ComponentType<{ className?: string }>; text: string }) { return <div className="flex min-h-40 flex-col items-center justify-center py-8 text-center text-muted-foreground"><Icon className="mb-3 h-9 w-9 opacity-30" /><p className="text-sm">{text}</p></div>; }
