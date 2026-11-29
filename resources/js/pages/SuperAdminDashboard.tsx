import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Head, Link } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { LineChart } from '@/components/charts';
import { Building2, ShoppingCart, CreditCard, Crown, ExternalLink } from "lucide-react";
import { formatCurrency } from '@/utils/helpers';

interface SuperAdminDashboardProps {
    stats: {
        order_payments: number;
        total_orders: number;
        total_plans: number;
        total_companies: number;
    };
    chartData: Array<{
        month: string;
        orders: number;
        payments: number;
    }>;
    ticketChartData: Array<{
        month: string;
        created: number;
        resolved: number;
    }>;
    recentTickets: Array<{
        id: number;
        ticket_id: string;
        title: string;
        status: string;
        priority: string;
        category: string;
        category_color: string;
        creator: string;
        created_at: string;
    }>;
    weeklyPendingTickets: Array<{
        id: number;
        ticket_id: string;
        title: string;
        status: string;
        priority: string;
        category: string;
        category_color: string;
        creator: string;
        created_at: string;
        last_reply_at: string;
        days_pending: number;
    }>;
}

export default function SuperAdminDashboard({ stats, chartData, ticketChartData, recentTickets, weeklyPendingTickets }: SuperAdminDashboardProps) {
    const { t } = useTranslation();

    const getStatusBadgeColor = (status: string) => {
        switch(status) {
            case 'open': return 'bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300';
            case 'in_progress': return 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300';
            case 'resolved': return 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300';
            case 'closed': return 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100';
            default: return 'bg-purple-100 dark:bg-purple-950/40 text-purple-800 dark:text-purple-300';
        }
    };

    const getPriorityBadgeColor = (priority: string) => {
        switch(priority) {
            case 'low': return 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300';
            case 'medium': return 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300';
            case 'high': return 'bg-orange-100 dark:bg-orange-950/40 text-orange-800 dark:text-orange-300';
            case 'urgent': return 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300';
            default: return 'bg-gray-100 dark:bg-white/5 text-gray-800 dark:text-slate-100';
        }
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Dashboard') }]}
            pageTitle={t('Dashboard')}
        >
            <Head title={t('Dashboard')} />

            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                <Card className="overflow-hidden border-slate-200/80 dark:border-white/10 bg-white dark:bg-card">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                        <CardTitle className="text-xs font-semibold uppercase tracking-[0.06em] text-slate-500 dark:text-slate-400">{t('Total Orders')}</CardTitle>
                        <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-teal-50 dark:bg-teal-950/40 text-teal-700 dark:text-teal-300"><ShoppingCart className="h-[18px] w-[18px]" /></span>
                    </CardHeader>
                    <CardContent>
                        <div className="text-3xl font-semibold tracking-[-0.04em] text-slate-950 dark:text-slate-100">{stats.total_orders}</div>
                        <p className="mt-1 text-xs text-slate-400">{t('All orders')}</p>
                    </CardContent>
                </Card>

                <Card className="overflow-hidden border-slate-200/80 dark:border-white/10 bg-white dark:bg-card">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                        <CardTitle className="text-xs font-semibold uppercase tracking-[0.06em] text-slate-500 dark:text-slate-400">{t('Order Payments')}</CardTitle>
                        <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-teal-50 dark:bg-teal-950/40 text-teal-700 dark:text-teal-300"><CreditCard className="h-[18px] w-[18px]" /></span>
                    </CardHeader>
                    <CardContent>
                        <div className="text-3xl font-semibold tracking-[-0.04em] text-slate-950 dark:text-slate-100">{formatCurrency(stats.order_payments)}</div>
                        <p className="mt-1 text-xs text-slate-400">{t('Total payments')}</p>
                    </CardContent>
                </Card>

                <Card className="overflow-hidden border-slate-200/80 dark:border-white/10 bg-white dark:bg-card">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                        <CardTitle className="text-xs font-semibold uppercase tracking-[0.06em] text-slate-500 dark:text-slate-400">{t('Total Plans')}</CardTitle>
                        <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-slate-100 dark:bg-white/5 text-slate-600 dark:text-slate-300"><Crown className="h-[18px] w-[18px]" /></span>
                    </CardHeader>
                    <CardContent>
                        <div className="text-3xl font-semibold tracking-[-0.04em] text-slate-950 dark:text-slate-100">{stats.total_plans}</div>
                        <p className="mt-1 text-xs text-slate-400">{t('Available plans')}</p>
                    </CardContent>
                </Card>

                <Card className="overflow-hidden border-slate-200/80 dark:border-white/10 bg-white dark:bg-card">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                        <CardTitle className="text-xs font-semibold uppercase tracking-[0.06em] text-slate-500 dark:text-slate-400">{t('Total Companies')}</CardTitle>
                        <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-teal-50 dark:bg-teal-950/40 text-teal-700 dark:text-teal-300"><Building2 className="h-[18px] w-[18px]" /></span>
                    </CardHeader>
                    <CardContent>
                        <div className="text-3xl font-semibold tracking-[-0.04em] text-slate-950 dark:text-slate-100">{stats.total_companies}</div>
                        <p className="mt-1 text-xs text-slate-400">{t('Registered companies')}</p>
                    </CardContent>
                </Card>
            </div>

            <Card className="mt-6">
                <CardHeader className="flex-row items-start justify-between space-y-0 pb-2">
                    <div>
                        <CardTitle className="text-base">{t('Recent Orders (Monthly)')}</CardTitle>
                        <p className="mt-1 text-xs text-slate-400">{t('Order activity across the current year')}</p>
                    </div>
                    <span className="rounded-lg border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">12 months</span>
                </CardHeader>
                <CardContent>
                    <LineChart
                        data={chartData}
                        dataKey="orders"
                        height={300}
                        showTooltip={true}
                        showGrid={true}
                        lines={[
                            { dataKey: 'orders', color: '#0f9f8f', name: 'Orders' }
                        ]}
                        xAxisKey="month"
                        showLegend={true}
                    />
                </CardContent>
            </Card>

            {/* Helpdesk Section */}
            <div className="grid gap-6 md:grid-cols-2 mt-6">
                {/* Recent Helpdesk Activity */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle className="text-lg">{t('Recent Helpdesk Activity')}</CardTitle>
                        {recentTickets && recentTickets.length > 0 && (
                            <span className="text-sm text-muted-foreground">
                                {recentTickets.length} {recentTickets.length === 1 ? 'ticket' : 'tickets'}
                            </span>
                        )}
                    </CardHeader>
                    <CardContent>
                        {recentTickets && recentTickets.length > 0 ? (
                            <div className="space-y-2">
                                {recentTickets.map((ticket) => (
                                    <Link
                                        key={ticket.id}
                                        href={route('helpdesk-tickets.show', ticket.id)}
                                        className="block p-3 rounded-lg border hover:bg-accent/50 transition-all relative overflow-hidden"
                                    >
                                        {ticket.category_color && (
                                            <div 
                                                className="absolute left-0 top-0 bottom-0 w-1" 
                                                style={{ backgroundColor: ticket.category_color }}
                                            />
                                        )}
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="flex-1 min-w-0">
                                                <div className="flex items-center gap-2 mb-2">
                                                    <span className="text-xs font-mono text-blue-600 dark:text-blue-300 font-semibold">#{ticket.ticket_id}</span>
                                                    <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${getPriorityBadgeColor(ticket.priority)}`}>
                                                        {t(ticket.priority.charAt(0).toUpperCase() + ticket.priority.slice(1))}
                                                    </span>
                                                    <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${getStatusBadgeColor(ticket.status)}`}>
                                                        {t(ticket.status.replace('_', ' ').charAt(0).toUpperCase() + ticket.status.replace('_', ' ').slice(1))}
                                                    </span>
                                                </div>
                                                <p className="text-sm font-medium text-gray-900 dark:text-slate-100 mb-2 line-clamp-2">
                                                    {ticket.title}
                                                </p>
                                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                                    {ticket.category && (
                                                        <>
                                                            <div className="flex items-center gap-1.5">
                                                                {ticket.category_color && (
                                                                    <span 
                                                                        className="w-2 h-2 rounded-full flex-shrink-0" 
                                                                        style={{ backgroundColor: ticket.category_color }}
                                                                    />
                                                                )}
                                                                <span className="font-medium">Category:</span>
                                                                <span>{ticket.category}</span>
                                                            </div>
                                                            <span className="text-gray-300">•</span>
                                                        </>
                                                    )}
                                                    <div className="flex items-center gap-1">
                                                        <span className="font-medium">From:</span>
                                                        <span>{ticket.creator}</span>
                                                    </div>
                                                    <span className="text-gray-300">•</span>
                                                    <div className="flex items-center gap-1">
                                                        <span>{ticket.created_at}</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <ExternalLink className="h-4 w-4 text-muted-foreground flex-shrink-0 mt-1" />
                                        </div>
                                    </Link>
                                ))}
                            </div>
                        ) : (
                            <div className="text-center py-12 text-muted-foreground">
                                <div className="mx-auto w-12 h-12 rounded-full bg-gray-100 dark:bg-white/5 flex items-center justify-center mb-3">
                                    <svg className="w-6 h-6 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                                    </svg>
                                </div>
                                <p className="font-medium text-gray-900 dark:text-slate-100 mb-1">{t('No recent activity')}</p>
                                <p className="text-sm">{t('No tickets have been created yet')}</p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Tickets Awaiting Your Response */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle className="text-lg">{t('Tickets Awaiting Your Response')}</CardTitle>
                        {weeklyPendingTickets && weeklyPendingTickets.length > 0 && (
                            <span className="text-sm text-muted-foreground">
                                {weeklyPendingTickets.length} {weeklyPendingTickets.length === 1 ? 'ticket' : 'tickets'}
                            </span>
                        )}
                    </CardHeader>
                    <CardContent>
                        {weeklyPendingTickets && weeklyPendingTickets.length > 0 ? (
                            <div className="space-y-2">
                                {weeklyPendingTickets.map((ticket) => {
                                    const daysAgo = ticket.days_pending;
                                    let timeDisplay = '';
                                    
                                    if (daysAgo < 1) {
                                        timeDisplay = 'Today';
                                    } else if (daysAgo < 2) {
                                        timeDisplay = '1 day ago';
                                    } else if (daysAgo < 30) {
                                        timeDisplay = `${Math.floor(daysAgo)} days ago`;
                                    } else if (daysAgo < 60) {
                                        timeDisplay = '1 month ago';
                                    } else if (daysAgo < 365) {
                                        timeDisplay = `${Math.floor(daysAgo / 30)} months ago`;
                                    } else {
                                        timeDisplay = `${Math.floor(daysAgo / 365)} year${Math.floor(daysAgo / 365) > 1 ? 's' : ''} ago`;
                                    }

                                    return (
                                        <Link
                                            key={ticket.id}
                                            href={route('helpdesk-tickets.show', ticket.id)}
                                            className="block p-3 rounded-lg border hover:bg-accent/50 transition-all group relative overflow-hidden"
                                        >
                                            {ticket.category_color && (
                                                <div 
                                                    className="absolute left-0 top-0 bottom-0 w-1" 
                                                    style={{ backgroundColor: ticket.category_color }}
                                                />
                                            )}
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="flex-1 min-w-0">
                                                    <div className="flex items-center gap-2 mb-2">
                                                        <span className="text-xs font-mono text-blue-600 dark:text-blue-300 font-semibold">#{ticket.ticket_id}</span>
                                                        <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${getPriorityBadgeColor(ticket.priority)}`}>
                                                            {t(ticket.priority.charAt(0).toUpperCase() + ticket.priority.slice(1))}
                                                        </span>
                                                    </div>
                                                    <p className="text-sm font-medium text-gray-900 dark:text-slate-100 mb-2 line-clamp-2">
                                                        {ticket.title}
                                                    </p>
                                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                                        {ticket.category && (
                                                            <>
                                                                <div className="flex items-center gap-1.5">
                                                                    {ticket.category_color && (
                                                                        <span 
                                                                            className="w-2 h-2 rounded-full flex-shrink-0" 
                                                                            style={{ backgroundColor: ticket.category_color }}
                                                                        />
                                                                    )}
                                                                    <span className="font-medium">Category:</span>
                                                                    <span>{ticket.category}</span>
                                                                </div>
                                                                <span className="text-gray-300">•</span>
                                                            </>
                                                        )}
                                                        <div className="flex items-center gap-1">
                                                            <span className="font-medium">From:</span>
                                                            <span>{ticket.creator}</span>
                                                        </div>
                                                        <span className="text-gray-300">•</span>
                                                        <div className="flex items-center gap-1">
                                                            <span className="font-medium text-orange-600 dark:text-orange-300">Waiting:</span>
                                                            <span className="text-orange-600 dark:text-orange-300 font-medium">{timeDisplay}</span>
                                                        </div>
                                                    </div>
                                                </div>
                                                <ExternalLink className="h-4 w-4 text-muted-foreground flex-shrink-0 mt-1" />
                                            </div>
                                        </Link>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="text-center py-12 text-muted-foreground">
                                <div className="mx-auto w-12 h-12 rounded-full bg-green-100 dark:bg-green-950/40 flex items-center justify-center mb-3">
                                    <svg className="w-6 h-6 text-green-600 dark:text-green-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                                    </svg>
                                </div>
                                <p className="font-medium text-gray-900 dark:text-slate-100 mb-1">{t('All caught up!')}</p>
                                <p className="text-sm">{t('No tickets awaiting response')}</p>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>

            {/* Monthly Ticket Trends */}
            <Card className="mt-6">
                <CardHeader>
                    <CardTitle className="text-lg">{t('Monthly Ticket Trends')}</CardTitle>
                </CardHeader>
                <CardContent>
                    {ticketChartData && ticketChartData.length > 0 ? (
                        <LineChart
                            data={ticketChartData}
                            dataKey="created"
                            height={300}
                            showTooltip={true}
                            showGrid={true}
                            lines={[
                                { dataKey: 'created', color: '#334155', name: 'Created' },
                                { dataKey: 'resolved', color: '#0f9f8f', name: 'Resolved' }
                            ]}
                            xAxisKey="month"
                            showLegend={true}
                        />
                    ) : (
                        <div className="flex items-center justify-center h-[300px] text-muted-foreground">
                            {t('No ticket trend data available')}
                        </div>
                    )}
                </CardContent>
            </Card>

        </AuthenticatedLayout>
    );
}
