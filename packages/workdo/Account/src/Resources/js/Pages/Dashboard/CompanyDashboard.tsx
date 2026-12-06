import { useLayoutEffect, useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { formatDate, formatCurrency } from '@/utils/helpers';
import { cn } from '@/lib/utils';
import { BarChart, PieChart } from '@/components/charts';
import { Wallet, TrendingUp, TrendingDown, Users, Building2, ArrowDownLeft, ArrowUpRight, ChevronRight, Receipt, CreditCard, Landmark, PieChart as PieIcon } from 'lucide-react';

interface CompanyDashboardProps {
    stats: {
        total_clients: number;
        total_vendors: number;
        total_revenue: number;
        total_expense: number;
        total_customer_payment: number;
        total_vendor_payment: number;
        net_profit: number;
    };
    monthlyCustomerPayments: Array<{ month: string; customer_payments: number }>;
    monthlyVendorPayments: Array<{ month: string; vendor_payments: number }>;
    recentRevenues: Array<{ id: number; title: string; description: string; amount: number; date: string }>;
    recentExpenses: Array<{ id: number; title: string; description: string; amount: number; date: string }>;
}

const panel = 'animate-fade-up min-w-0 rounded-2xl border border-border/60 bg-card p-4 shadow-sm';
const focus = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2';

export default function CompanyDashboard({ stats, monthlyCustomerPayments = [], monthlyVendorPayments = [], recentRevenues = [], recentExpenses = [] }: CompanyDashboardProps) {
    const { t } = useTranslation();
    const transactionsTable = useRef<HTMLTableElement>(null);
    const [transactionsHeight, setTransactionsHeight] = useState<number>();
    useLayoutEffect(() => {
        const table = transactionsTable.current;
        const rows = table?.tBodies[0]?.rows;
        if (!table || !rows || rows.length <= 5) {
            setTransactionsHeight(undefined);
            return;
        }
        const measure = () => {
            const headerHeight = table.tHead?.getBoundingClientRect().height || 0;
            const rowsHeight = Array.from(rows).slice(0, 5).reduce((height, row) => height + row.getBoundingClientRect().height, 0);
            setTransactionsHeight(Math.ceil(headerHeight + rowsHeight));
        };
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(table);
        return () => observer.disconnect();
    }, [recentRevenues, recentExpenses]);
    const visit = (name: string) => router.get(route(name));
    const revenue = Number(stats.total_revenue) || 0;
    const expense = Number(stats.total_expense) || 0;
    const profit = Number(stats.net_profit) || 0;
    const received = Number(stats.total_customer_payment) || 0;
    const paid = Number(stats.total_vendor_payment) || 0;
    const monthly = monthlyCustomerPayments.map(item => ({
        month: item.month,
        received: Number(item.customer_payments) || 0,
        paid: Number(monthlyVendorPayments.find(v => v.month === item.month)?.vendor_payments) || 0,
    }));
    const transactions = [
        ...recentRevenues.map(item => ({ ...item, kind: 'income' as const })),
        ...recentExpenses.map(item => ({ ...item, kind: 'expense' as const })),
    ].sort((a, b) => new Date(b.date).getTime() - new Date(a.date).getTime());
    const summaries = [
        { label: t('Total Revenue'), value: revenue, icon: TrendingUp, tone: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-400', caption: t('All time revenue'), route: 'account.revenues.index' },
        { label: t('Total Expenses'), value: expense, icon: Receipt, tone: 'bg-rose-100 text-rose-500 dark:bg-rose-950 dark:text-rose-400', caption: t('All time expenses'), route: 'account.expenses.index' },
        { label: t('Customer Payments'), value: received, icon: CreditCard, tone: 'bg-blue-100 text-blue-600 dark:bg-blue-950 dark:text-blue-400', caption: t('Total received'), route: 'account.customer-payments.index' },
        { label: t('Net Profit / Loss'), value: profit, icon: PieIcon, tone: 'bg-amber-100 text-amber-600 dark:bg-amber-950 dark:text-amber-400', caption: t('Revenue minus expenses') },
    ];
    const actions = [
        { label: t('Revenue'), icon: TrendingUp, route: 'account.revenues.index', tone: 'text-blue-500 bg-blue-500/10' },
        { label: t('Expenses'), icon: Receipt, route: 'account.expenses.index', tone: 'text-rose-500 bg-rose-500/10' },
        { label: t('Customers'), icon: Users, route: 'account.customers.index', tone: 'text-teal-500 bg-teal-500/10' },
        { label: t('Vendors'), icon: Building2, route: 'account.vendors.index', tone: 'text-violet-500 bg-violet-500/10' },
    ];
    const breakdown = [
        { name: t('Revenue'), value: Math.max(0, revenue), color: '#3b82f6' },
        { name: t('Expenses'), value: Math.max(0, expense), color: '#84cc16' },
    ];

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('Account') }]} pageTitle={t('Account Dashboard')}>
            <Head title={t('Account Dashboard')} />
            <div className="space-y-4">
                <div className="animate-stagger grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {summaries.map(item => {
                        const Tile = item.route ? 'button' : 'div';
                        return <Tile key={item.label} {...(item.route ? { type: 'button' as const, onClick: () => visit(item.route!) } : {})}
                            className={cn(panel, 'flex items-start gap-3 text-start transition-shadow hover:shadow-md', focus)}>
                            <span className={cn('flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl', item.tone)}><item.icon className="h-5 w-5" /></span>
                            <div className="min-w-0 flex-1">
                                <p className="text-sm font-medium">{item.label}</p>
                                <p className="mt-1 break-words text-xl font-bold tracking-tight tabular-nums">{formatCurrency(item.value)}</p>
                                <p className="mt-1.5 text-[11px] text-muted-foreground">{item.caption}</p>
                            </div>
                        </Tile>;
                    })}
                </div>

                <div className="grid grid-cols-1 items-start gap-4 lg:grid-cols-12">
                    <div className="space-y-4 lg:col-span-4 xl:col-span-3">
                        <section className={panel}>
                            <h2 className="mb-3 text-base font-semibold">{t('Account Overview')}</h2>
                            <div className="relative overflow-hidden rounded-xl bg-gradient-to-br from-blue-500 to-blue-700 p-4 text-white shadow-lg shadow-blue-500/15">
                                <Landmark className="absolute -end-3 bottom-0 h-24 w-24 rotate-12 opacity-10" />
                                <div className="flex items-center gap-2"><Landmark className="h-5 w-5" /><span className="text-xs text-blue-100">{t('Net Payment Flow')}</span></div>
                                <p className="relative mt-5 break-words text-2xl font-semibold tabular-nums">{formatCurrency(received - paid)}</p>
                                <p className="mt-1 text-[10px] text-blue-100">{t('Customer payments minus vendor payments')}</p>
                            </div>
                            <dl className="mt-3 divide-y divide-border/60 text-xs">
                                {[{ label: t('Total Received'), value: received, tone: 'text-emerald-600 dark:text-emerald-400' }, { label: t('Total Paid Out'), value: paid, tone: 'text-rose-500 dark:text-rose-400' }].map(item => <div key={item.label} className="flex flex-wrap justify-between gap-2 py-2.5"><dt className="text-muted-foreground">{item.label}</dt><dd className={cn('font-semibold tabular-nums', item.tone)}>{formatCurrency(item.value)}</dd></div>)}
                            </dl>
                            <div className="mt-2 grid grid-cols-2 gap-2">
                                <button type="button" onClick={() => visit('account.customer-payments.index')} className={cn('flex flex-col items-center gap-2 rounded-xl bg-muted/40 p-3 text-[11px] hover:bg-muted', focus)}><ArrowDownLeft className="h-5 w-5 text-blue-500" />{t('Received Payments')}</button>
                                <button type="button" onClick={() => visit('account.vendor-payments.index')} className={cn('flex flex-col items-center gap-2 rounded-xl bg-muted/40 p-3 text-[11px] hover:bg-muted', focus)}><ArrowUpRight className="h-5 w-5" />{t('Vendor Payments')}</button>
                            </div>
                        </section>
                        <section className={panel}>
                            <h2 className="text-base font-semibold">{t('Revenue & Expenses')}</h2>
                            {revenue > 0 || expense > 0 ? <div className="relative my-1"><PieChart data={breakdown} dataKey="value" nameKey="name" height={175} donut innerRadius={57} outerRadius={76} showTooltip /><div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center"><PieIcon className="mb-1 h-5 w-5 text-muted-foreground" /><span className="text-[11px] text-muted-foreground">{t('All time')}</span></div></div> : <p className="py-10 text-center text-xs text-muted-foreground">{t('No financial data available')}</p>}
                            <div className="space-y-2">{breakdown.map(item => <div key={item.name} className="flex flex-wrap items-center justify-between gap-2 text-xs"><span className="flex items-center gap-2 text-muted-foreground"><span className="h-2 w-2 rounded-full" style={{ background: item.color }} />{item.name}</span><span className="font-semibold tabular-nums">{formatCurrency(item.value)}</span></div>)}</div>
                        </section>
                    </div>

                    <div className="space-y-4 lg:col-span-8 xl:col-span-6">
                        <section className={panel}>
                            <div className="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h2 className="text-base font-semibold">{t('Payments In vs Out')}</h2><p className="mt-1 text-[11px] text-muted-foreground">{t('Last 6 months')}</p></div><div className="flex flex-wrap gap-3 text-[10px] text-muted-foreground"><span className="flex items-center gap-1.5"><span className="h-2 w-2 rounded-full bg-primary" />{t('Received')}</span><span className="flex items-center gap-1.5"><span className="h-2 w-2 rounded-full bg-primary/35" />{t('Paid Out')}</span></div></div>
                            {monthly.length > 0 ? <BarChart data={monthly} dataKey="received" xAxisKey="month" height={240} bars={[{ dataKey: 'received', color: 'hsl(var(--primary))' }, { dataKey: 'paid', color: 'hsl(var(--primary) / 0.35)' }]} /> : <p className="py-20 text-center text-xs text-muted-foreground">{t('No payment data available')}</p>}
                        </section>
                        <section className={panel}>
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-2"><h2 className="text-base font-semibold">{t('Recent Transactions')}</h2><div className="flex gap-3 text-[11px] text-blue-500"><button type="button" onClick={() => visit('account.revenues.index')} className={focus}>{t('Revenue')} →</button><button type="button" onClick={() => visit('account.expenses.index')} className={focus}>{t('Expenses')} →</button></div></div>
                            <div className="overflow-auto overscroll-contain" style={{ maxHeight: transactionsHeight }}>
                                <table ref={transactionsTable} className="w-full text-start text-xs"><thead className="sticky top-0 z-10 border-b bg-card text-[10px] text-muted-foreground"><tr><th className="p-2 text-start font-medium">{t('Date')}</th><th className="p-2 text-start font-medium">{t('Description')}</th><th className="p-2 text-start font-medium">{t('Type')}</th><th className="p-2 text-end font-medium">{t('Amount')}</th></tr></thead>
                                    <tbody>{transactions.map(item => <tr key={`${item.kind}-${item.id}`} className="border-b border-border/50 last:border-0 hover:bg-muted/25"><td className="whitespace-nowrap p-2 text-xs text-muted-foreground">{formatDate(item.date)}</td><td className="p-2"><p className="font-medium">{item.title}</p><p className="mt-0.5 max-w-[180px] truncate text-[10px] text-muted-foreground" title={item.description}>{item.description}</p></td><td className="p-2"><span className={cn('rounded-md px-1.5 py-1 text-[10px]', item.kind === 'income' ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : 'bg-rose-500/10 text-rose-500')}>{item.kind === 'income' ? t('Income') : t('Expense')}</span></td><td className={cn('whitespace-nowrap p-2 text-end font-semibold tabular-nums', item.kind === 'income' ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-500')}>{item.kind === 'income' ? '+' : '−'}{formatCurrency(item.amount)}</td></tr>)}</tbody>
                                </table>
                                {transactions.length === 0 && <p className="py-12 text-center text-xs text-muted-foreground">{t('No transactions found')}</p>}
                            </div>
                        </section>
                    </div>

                    <div className="space-y-4 lg:col-span-12 lg:grid lg:grid-cols-3 lg:gap-4 lg:space-y-0 xl:col-span-3 xl:block xl:space-y-4">
                        <section className={panel}>
                            <h2 className="mb-3 text-base font-semibold">{t('Quick Actions')}</h2>
                            <div className="grid grid-cols-2 gap-2">{actions.map(item => <button key={item.route} type="button" onClick={() => visit(item.route)} className={cn('group flex flex-col items-center gap-2 rounded-xl bg-muted/50 px-2 py-3 text-[11px] font-medium transition-colors hover:bg-muted', focus)}><span className={cn('flex h-9 w-9 items-center justify-center rounded-xl transition-transform group-hover:scale-110', item.tone)}><item.icon className="h-5 w-5" /></span>{item.label}</button>)}</div>
                        </section>
                        <section className={panel}>
                            <h2 className="mb-4 text-base font-semibold">{t('Business Contacts')}</h2>
                            <div className="space-y-2">{[{ label: t('Total Clients'), value: stats.total_clients, icon: Users, route: 'account.customers.index', tone: 'text-teal-500 bg-teal-500/10' }, { label: t('Total Vendors'), value: stats.total_vendors, icon: Building2, route: 'account.vendors.index', tone: 'text-violet-500 bg-violet-500/10' }].map(item => <button key={item.route} type="button" onClick={() => visit(item.route)} className={cn('flex w-full items-center gap-2 rounded-xl p-2 text-start hover:bg-muted/50', focus)}><span className={cn('rounded-xl p-2', item.tone)}><item.icon className="h-4 w-4" /></span><span className="flex-1 text-xs text-muted-foreground">{item.label}</span><span className="text-lg font-bold tabular-nums">{item.value}</span><ChevronRight className="h-3 w-3 text-muted-foreground rtl:rotate-180" /></button>)}</div>
                        </section>
                        <section className={panel}>
                            <div className="mb-3 flex items-center gap-2"><span className={cn('rounded-xl p-2', profit >= 0 ? 'bg-emerald-500/10 text-emerald-600' : 'bg-rose-500/10 text-rose-500')}><Wallet className="h-4 w-4" /></span><h2 className="text-base font-semibold">{t('Profit Margin')}</h2></div>
                            <p className={cn('text-3xl font-bold tabular-nums', profit >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-500')}>{revenue > 0 ? `${Math.round(profit / revenue * 100)}%` : '—'}</p>
                            <p className="mt-2 text-[11px] text-muted-foreground">{t('Net profit as a share of total revenue')}</p>
                        </section>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
