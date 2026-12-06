import { useLayoutEffect, useRef, useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Head, Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Building2, ShoppingCart, Crown, ArrowUpRight, Clock3, LifeBuoy, CreditCard, CheckCircle2 } from 'lucide-react';
import { BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, ResponsiveContainer, Legend } from 'recharts';
import { formatDate, formatAdminCurrency } from '@/utils/helpers';
import { cn } from '@/lib/utils';

interface Ticket {
    id: number; ticket_id: string; title: string; status: string; priority: string;
    category: string | null; creator: string | null; created_at: string; last_reply_at?: string;
}
interface Props {
    stats: { total_orders: number; successful_orders: number; pending_orders: number; total_plans: number; total_companies: number; enabled_companies: number; open_tickets: number };
    year: number;
    chartData: { month: string; orders: number; successful: number }[];
    ticketChartData: { month: string; created: number; resolved: number }[];
    recentTickets: Ticket[]; weeklyPendingTickets: Ticket[];
    collectedPayments: number;
    recentOrders: { id: number; order_id: string; name: string; plan_name: string; price: number | string; currency: string; payment_status: string; created_at: string }[];
    expiringCompanies: { id: number; name: string; email: string; plan_expire_date: string }[];
}
const panel = 'animate-fade-up min-w-0 rounded-2xl border border-border/60 bg-card p-4 shadow-sm';
const focus = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2';
const money = (value: number | string, currency: string | null) => `${currency || '—'} ${Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export default function SuperAdminDashboard({ stats, year, chartData, ticketChartData, recentTickets = [], weeklyPendingTickets = [], collectedPayments = 0, recentOrders = [], expiringCompanies = [] }: Props) {
    const { t } = useTranslation();
    const { props } = usePage();
    const ordersTable = useRef<HTMLTableElement>(null);
    const [ordersHeight, setOrdersHeight] = useState<number>();
    useLayoutEffect(() => {
        const table = ordersTable.current;
        if (!table || recentOrders.length <= 5) {
            setOrdersHeight(undefined);
            return;
        }
        const measure = () => {
            const rows = Array.from(table.rows).slice(0, 6); // Header and first five orders.
            setOrdersHeight(Math.ceil(rows.reduce((height, row) => height + row.getBoundingClientRect().height, 0)));
        };
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(table);
        return () => observer.disconnect();
    }, [recentOrders]);
    const status = (value: string) => t(value.replaceAll('_', ' ').replace(/^./, c => c.toUpperCase()));
    const badge = (value: string) => cn('inline-flex shrink-0 rounded-md px-2 py-1 text-[10px] font-medium', ['succeeded', 'resolved', 'closed'].includes(value) ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : ['urgent', 'high', 'failed'].includes(value) ? 'bg-rose-500/10 text-rose-600 dark:text-rose-400' : 'bg-amber-500/10 text-amber-700 dark:text-amber-400');
    const action = (label: string, name: string) => <Link href={route(name)} className={cn('inline-flex items-center gap-1 text-[11px] font-medium text-primary', focus)}>{t(label)}<ArrowUpRight className="h-3.5 w-3.5 rtl:-rotate-90" /></Link>;
    const empty = (label: string) => <p className="py-10 text-center text-xs text-muted-foreground">{t(label)}</p>;
    const summaries = [
        { label: 'Total Companies', value: stats.total_companies, caption: `${stats.enabled_companies} ${t('with login enabled')}`, icon: Building2, tone: 'bg-blue-500/10 text-blue-500', route: 'users.index' },
        { label: 'Total Orders', value: stats.total_orders, caption: `${stats.successful_orders} ${t('successful orders')}`, icon: ShoppingCart, tone: 'bg-emerald-500/10 text-emerald-600', route: 'orders.index' },
        { label: 'Available Plans', value: stats.total_plans, caption: t('Standard subscription plans'), icon: Crown, tone: 'bg-violet-500/10 text-violet-500', route: 'plans.index' },
        { label: 'Open Tickets', value: stats.open_tickets, caption: t('Open and in progress'), icon: LifeBuoy, tone: 'bg-amber-500/10 text-amber-600', route: 'helpdesk-tickets.index' },
    ];
    const chart = (data: Props['chartData'] | Props['ticketChartData'], series: { key: string; label: string; color: string }[], height = 240) => data.some(row => series.some(s => Number((row as unknown as Record<string, unknown>)[s.key]) > 0)) ? (
        <div className="min-w-0 text-xs text-muted-foreground" style={{ height }} dir="ltr">
            <ResponsiveContainer width="100%" height="100%">
                <BarChart data={data as Array<Record<string, unknown>>} margin={{ top: 10, right: 8, left: -12, bottom: 0 }} accessibilityLayer>
                    <CartesianGrid vertical={false} stroke="hsl(var(--border))" strokeDasharray="3 3" />
                    <XAxis dataKey="month" tickLine={false} axisLine={false} tick={{ fontSize: 11, fill: 'currentColor' }} minTickGap={18} />
                    <YAxis allowDecimals={false} domain={[0, 'auto']} tickLine={false} axisLine={false} tick={{ fontSize: 11, fill: 'currentColor' }} />
                    <Tooltip contentStyle={{ backgroundColor: 'hsl(var(--card))', borderColor: 'hsl(var(--border))', borderRadius: 12, color: 'hsl(var(--foreground))' }} cursor={{ fill: 'hsl(var(--muted))' }} />
                    <Legend iconType="circle" iconSize={7} wrapperStyle={{ fontSize: 11, paddingTop: 12 }} />
                    {series.map(s => <Bar key={s.key} dataKey={s.key} name={t(s.label)} fill={s.color} radius={[3, 3, 0, 0]} maxBarSize={22} isAnimationActive={false} />)}
                </BarChart>
            </ResponsiveContainer>
        </div>
    ) : empty('No activity recorded for this year');
    const tickets = (items: Ticket[], waiting = false) => items.length ? <div className="divide-y divide-border/60">{items.map(ticket => <Link key={ticket.id} href={route('helpdesk-tickets.show', ticket.id)} className={cn('block rounded-lg py-3 transition-colors hover:bg-muted/40', focus)}>
        <div className="flex flex-wrap items-center gap-2"><span className="text-[11px] font-medium text-primary">#{ticket.ticket_id}</span><span className={badge(ticket.priority)}>{status(ticket.priority)}</span><span className={badge(ticket.status)}>{status(ticket.status)}</span></div>
        <p className="mt-2 break-words text-xs font-semibold">{ticket.title}</p>
        <p className="mt-1.5 break-words text-[11px] text-muted-foreground">{ticket.creator || t('Unknown')} · {ticket.category || t('Uncategorized')}</p>
        <p className="mt-1 text-[10px] text-muted-foreground">{waiting ? `${t('Last customer activity')}: ${ticket.last_reply_at}` : ticket.created_at}</p>
    </Link>)}</div> : empty(waiting ? 'No tickets awaiting response' : 'No recent tickets');

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Dashboard') }]} pageTitle={t('Superadmin Dashboard')}>
        <Head title={t('Superadmin Dashboard')} />
        <div className="space-y-4">
            <div className="animate-stagger grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">{summaries.map(item => <Link key={item.label} href={route(item.route)} className={cn(panel, 'flex items-start gap-3 transition-shadow hover:shadow-md', focus)}>
                <span className={cn('flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl', item.tone)}><item.icon className="h-5 w-5" /></span>
                <div className="min-w-0"><p className="text-sm font-medium">{t(item.label)}</p><p className="mt-1 break-words text-xl font-bold tracking-tight tabular-nums">{item.value.toLocaleString()}</p><p className="mt-1.5 text-[11px] text-muted-foreground">{item.caption}</p></div>
            </Link>)}</div>
            <div className="grid grid-cols-1 items-start gap-4 xl:grid-cols-12">
                <div className="space-y-4 xl:col-span-3">
                    <section className={panel}><div className="mb-3 flex items-center gap-2"><Clock3 className="h-4 w-4 text-amber-500" /><h2 className="text-base font-semibold">{t('Expiring Plans')}</h2></div><p className="text-[11px] text-muted-foreground">{t('Next 30 days · up to 6 companies')}</p>{expiringCompanies.length ? <div className="mt-2 divide-y divide-border/60">{expiringCompanies.map(company => <Link key={company.id} href={route('users.admin-hub', company.id)} className={cn('flex items-center justify-between gap-3 py-3 hover:bg-muted/40', focus)}><div className="min-w-0 flex-1"><p className="break-words text-xs font-semibold">{company.name}</p><p className="mt-1 truncate text-[10px] text-muted-foreground" title={company.email}>{company.email}</p></div><p className="shrink-0 whitespace-nowrap text-end text-[11px] text-amber-600 dark:text-amber-400">{formatDate(company.plan_expire_date)}</p></Link>)}</div> : empty('No plans expiring in the next 30 days')}</section>
                    <section className={panel}><h2 className="mb-3 text-base font-semibold">{t('Quick Actions')}</h2><div className="grid grid-cols-2 gap-2">{summaries.map(item => <Link key={item.route} href={route(item.route)} className={cn('flex flex-col items-center gap-2 rounded-xl bg-muted/40 p-3 text-center text-[11px] hover:bg-muted', focus)}><item.icon className={cn('h-5 w-5', item.tone.split(' ')[1])} />{t(({ 'users.index': 'Companies', 'orders.index': 'Orders', 'plans.index': 'Plans', 'helpdesk-tickets.index': 'Helpdesk' })[item.route] || item.label)}</Link>)}</div></section>
                    <section className={panel}><h2 className="text-base font-semibold">{t('Payment Overview')}</h2><p className="mt-1 text-[11px] text-muted-foreground">{t('All time · successful orders only')}</p>
                        <div className="mt-4 rounded-xl bg-gradient-to-br from-blue-500 to-blue-700 p-4 text-white"><div className="flex items-center justify-between gap-3"><p className="text-xs text-blue-100">{t('Collected Payments')}</p><CreditCard className="h-5 w-5 shrink-0 opacity-80" aria-hidden="true" /></div><p className="mt-2 break-words text-xl font-semibold tabular-nums">{formatAdminCurrency(collectedPayments, props)}</p></div>
                        <dl className="mt-3 divide-y divide-border/60 text-xs">{[{ label: 'Successful Orders', value: stats.successful_orders }, { label: 'Pending Orders', value: stats.pending_orders }].map(item => <div key={item.label} className="flex justify-between gap-2 py-3"><dt className="text-muted-foreground">{t(item.label)}</dt><dd className="font-semibold tabular-nums">{item.value}</dd></div>)}</dl>{action('View orders', 'orders.index')}
                    </section>
                </div>
                <div className="space-y-4 xl:col-span-6">
                    <section className={panel}><h2 className="text-base font-semibold">{t('Order Activity')}</h2><p className="mb-3 mt-1 text-[11px] text-muted-foreground">{year} · {t('Monthly order counts · year to date')}</p>{chart(chartData, [{ key: 'orders', label: 'All Orders', color: '#3b82f6' }, { key: 'successful', label: 'Successful Orders', color: '#10b981' }])}</section>
                    <section className={panel}><div className="mb-4 flex flex-wrap items-center justify-between gap-2"><h2 className="text-base font-semibold">{t('Recent Orders')}</h2>{action('View all', 'orders.index')}</div><div className="overflow-auto overscroll-contain" style={{ maxHeight: ordersHeight }}><table ref={ordersTable} className="w-full text-xs"><thead className="sticky top-0 z-10 border-b bg-card text-[10px] text-muted-foreground"><tr>{['Order / Company', 'Plan', 'Status', 'Amount'].map(label => <th key={label} className="whitespace-nowrap p-2 text-start font-medium last:text-end">{t(label)}</th>)}</tr></thead><tbody>{recentOrders.map(order => <tr key={order.id} className="border-b border-border/50 last:border-0 hover:bg-muted/25"><td className="p-2"><Link className={cn('font-medium text-primary', focus)} href={route('orders.show', order.id)}>#{order.order_id}</Link><p className="mt-1 break-words">{order.name}</p><p className="mt-1 whitespace-nowrap text-[10px] text-muted-foreground">{formatDate(order.created_at)}</p></td><td className="p-2">{order.plan_name}</td><td className="p-2"><span className={badge(order.payment_status)}>{status(order.payment_status)}</span></td><td className="whitespace-nowrap p-2 text-end font-semibold tabular-nums">{money(order.price, order.currency)}</td></tr>)}</tbody></table>{recentOrders.length === 0 && empty('No orders yet')}</div></section>
                </div>
                <div className="space-y-4 xl:col-span-3 xl:flex xl:min-h-0 xl:flex-col xl:gap-4 xl:space-y-0 xl:self-stretch">
                    <section className={cn(panel, 'xl:flex xl:min-h-0 xl:flex-1 xl:flex-col')}><div className="flex items-start gap-2"><CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-amber-500" /><h2 className="text-base font-semibold">{t('Awaiting Response')}</h2></div><p className="mt-1 text-[11px] text-muted-foreground">{t('Up to 10 tickets · highest priority first')}</p><div className="mt-2 max-h-96 overflow-y-auto overscroll-contain pe-2 xl:min-h-0 xl:flex-1 xl:basis-0 xl:max-h-none">{tickets(weeklyPendingTickets, true)}</div></section>
                    <section className={cn(panel, 'xl:flex xl:min-h-0 xl:flex-1 xl:flex-col')}><div className="flex flex-wrap items-center justify-between gap-2"><h2 className="text-base font-semibold">{t('Recent Tickets')}</h2>{action('View all', 'helpdesk-tickets.index')}</div><div className="mt-2 max-h-96 overflow-y-auto overscroll-contain pe-2 xl:min-h-0 xl:flex-1 xl:basis-0 xl:max-h-none">{tickets(recentTickets)}</div></section>
                </div>
            </div>
            <section className={panel}><h2 className="text-base font-semibold">{t('Helpdesk Activity')}</h2><p className="mb-3 mt-1 text-[11px] text-muted-foreground">{year} · {t('Created by creation date · resolved by resolution date')}</p>{chart(ticketChartData, [{ key: 'created', label: 'Created', color: '#3b82f6' }, { key: 'resolved', label: 'Resolved', color: '#10b981' }], 340)}</section>
        </div>
    </AuthenticatedLayout>;
}
