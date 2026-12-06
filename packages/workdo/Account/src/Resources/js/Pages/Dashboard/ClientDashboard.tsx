import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card } from '@/components/ui/card';
import { BarChart } from '@/components/charts';
import { CreditCard, Wallet, TrendingUp, Receipt, CalendarDays, ArrowDownLeft, Landmark } from 'lucide-react';
import { formatCurrency } from '@/utils/helpers';
import { cn } from '@/lib/utils';

interface ClientProps {
    stats: {
        total_payments: number;
        total_revenues: number;
        payment_count: number;
    };
    monthlyPayments?: Array<{ month: string; payments: number }>;
    recentReturnInvoices: Array<{
        id: number;
        invoice_number: string;
        amount: number;
        date: string;
        status: string;
    }>;
    recentCreditNotes: Array<{
        id: number;
        credit_note_number: string;
        amount: number;
        date: string;
        status: string;
    }>;
    customer: {
        name: string;
    };
}

// Match the company Sales Returns and Credit Notes status colours.
const statusBadgeColors: Record<string, string> = {
    draft: 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-300',
    approved: 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
    completed: 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300',
    applied: 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300',
    partial: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300',
    pending: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300',
    cancelled: 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300',
};

export default function ClientDashboard({ stats, monthlyPayments = [], recentReturnInvoices = [], recentCreditNotes = [], customer }: ClientProps) {
    const { t } = useTranslation();
    const totalPayments = Number(stats.total_payments) || 0;
    const paymentCount = Number(stats.payment_count) || 0;
    const payments = monthlyPayments.map(item => ({ ...item, payments: Number(item.payments) || 0 }));
    const periodTotal = payments.reduce((sum, item) => sum + item.payments, 0);
    const peakMonth = payments.reduce<(typeof payments)[number] | undefined>(
        (peak, item) => !peak || item.payments > peak.payments ? item : peak, undefined
    );
    const returnTotal = recentReturnInvoices.reduce((sum, item) => sum + (Number(item.amount) || 0), 0);
    const creditTotal = recentCreditNotes.reduce((sum, item) => sum + (Number(item.amount) || 0), 0);
    const metrics = [
        { label: t('Total Payments Made'), value: formatCurrency(totalPayments), description: t('Total amount paid'), icon: Wallet, tone: 'border-sky-200 bg-sky-50 dark:border-sky-900/50 dark:bg-sky-950/30', iconTone: 'bg-sky-500 text-white shadow-sky-500/20' },
        { label: t('Company Revenue'), value: formatCurrency(stats.total_revenues), description: t('Company revenue'), icon: TrendingUp, tone: 'border-emerald-200 bg-emerald-50 dark:border-emerald-900/50 dark:bg-emerald-950/30', iconTone: 'bg-emerald-500 text-white shadow-emerald-500/20' },
        { label: t('Payment Count'), value: paymentCount, description: t('Total transactions'), icon: CreditCard, tone: 'border-violet-200 bg-violet-50 dark:border-violet-900/50 dark:bg-violet-950/30', iconTone: 'bg-violet-500 text-white shadow-violet-500/20' },
        { label: t('Average Payment'), value: formatCurrency(paymentCount > 0 ? totalPayments / paymentCount : 0), description: t('Per transaction'), icon: ArrowDownLeft, tone: 'border-orange-200 bg-orange-50 dark:border-orange-900/50 dark:bg-orange-950/30', iconTone: 'bg-orange-500 text-white shadow-orange-500/20' },
    ];
    const documents = [
        { title: t('Recent Return Sales Invoice'), empty: t('No return invoices yet'), total: returnTotal, icon: Receipt, tone: 'text-rose-600 dark:text-rose-400', background: 'bg-muted/50', items: recentReturnInvoices.map(item => ({ ...item, number: item.invoice_number })) },
        { title: t('Recent Credit Notes'), empty: t('No credit notes yet'), total: creditTotal, icon: CreditCard, tone: 'text-emerald-600 dark:text-emerald-400', background: 'bg-muted/50', items: recentCreditNotes.map(item => ({ ...item, number: item.credit_note_number })) },
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Account') }, { label: t('Dashboard') }]}
            pageTitle={t('Account Dashboard')}
        >
            <Head title={t('Account Dashboard')} />
            <div className="space-y-4">
                <div className="animate-stagger grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {metrics.map(metric => (
                        <Card key={metric.label} className={cn('animate-fade-up min-w-0 rounded-2xl p-4', metric.tone)}>
                            <div className="flex items-center justify-between gap-3">
                                <p className="text-sm font-medium text-muted-foreground">{metric.label}</p>
                                <span className={cn('flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-white shadow-sm', metric.iconTone)}><metric.icon className="h-4 w-4" /></span>
                            </div>
                            <p className="mt-2 break-words text-xl font-bold tabular-nums">{metric.value}</p>
                            <p className="mt-2 border-t border-current/10 pt-2 text-xs text-muted-foreground">{metric.description}</p>
                        </Card>
                    ))}
                </div>

                <div className="grid grid-cols-1 items-start gap-4 lg:grid-cols-12">
                    <div className="space-y-4 lg:col-span-4 xl:col-span-3">
                    <Card className="animate-fade-up min-w-0 rounded-2xl p-4">
                        <h2 className="mb-3 text-base font-bold">{t('Account Overview')}</h2>
                        <div className="relative overflow-hidden rounded-xl bg-gradient-to-br from-blue-500 to-blue-700 p-4 text-white shadow-lg shadow-blue-500/15">
                            <Landmark className="absolute -end-3 bottom-0 h-24 w-24 rotate-12 opacity-10" />
                            <div className="relative flex items-center gap-2"><Landmark className="h-5 w-5 shrink-0" /><p className="break-words text-sm font-medium">{customer?.name || t('Customer Account')}</p></div>
                            <p className="mt-4 text-xs text-blue-100">{t('Total Payments Made')}</p>
                            <p className="relative mt-1 break-words text-2xl font-semibold tabular-nums">{formatCurrency(totalPayments)}</p>
                            <p className="mt-2 text-[11px] text-blue-100">{t('All time payments')}</p>
                        </div>
                        <dl className="mt-3 divide-y text-xs">
                            <div className="flex flex-wrap justify-between gap-2 py-3"><dt className="text-muted-foreground">{t('Total transactions')}</dt><dd className="font-semibold tabular-nums">{paymentCount}</dd></div>
                            <div className="flex flex-wrap justify-between gap-2 py-3"><dt className="text-muted-foreground">{t('Average Payment')}</dt><dd className="font-semibold tabular-nums">{formatCurrency(paymentCount > 0 ? totalPayments / paymentCount : 0)}</dd></div>
                        </dl>
                        {payments.length > 0 && <p className="flex items-center gap-2 border-t pt-3 text-xs text-muted-foreground"><CalendarDays className="h-3.5 w-3.5" />{payments[0].month} – {payments[payments.length - 1].month}</p>}
                    </Card>
                    <Card className="animate-fade-up min-w-0 rounded-2xl p-4">
                        <h3 className="text-base font-bold">{t('Payment Summary')}</h3>
                        <p className="mb-4 mt-1 text-xs text-muted-foreground">{t('Last 6 months')}</p>
                        <div className="mb-3 rounded-xl bg-muted/50 p-4">
                            <p className="text-xs text-muted-foreground">{t('Highest Payment Month')}</p>
                            <div className="mt-2 flex flex-wrap items-baseline justify-between gap-2">
                                <span className="text-lg font-bold">{peakMonth && peakMonth.payments > 0 ? peakMonth.month : '—'}</span>
                                <span className="break-words text-sm font-semibold tabular-nums text-primary">{formatCurrency(peakMonth?.payments ?? 0)}</span>
                            </div>
                        </div>
                        <div className="space-y-3">
                            {payments.map((item, index) => (
                                <div key={`${item.month}-${index}`}>
                                    <div className="mb-1.5 flex flex-wrap justify-between gap-2 text-xs">
                                        <span className="text-muted-foreground">{item.month}</span>
                                        <span className="font-semibold tabular-nums">{formatCurrency(item.payments)}</span>
                                    </div>
                                    <div className="h-1.5 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary" style={{ width: `${peakMonth && peakMonth.payments > 0 ? Math.max(0, Math.min(100, item.payments / peakMonth.payments * 100)) : 0}%` }} /></div>
                                </div>
                            ))}
                            {payments.length === 0 && <p className="py-4 text-sm text-muted-foreground">{t('No payment data available')}</p>}
                        </div>
                    </Card>
                    </div>
                    <div className="space-y-4 lg:col-span-8 xl:col-span-9">
                    <Card className="animate-fade-up min-w-0 rounded-2xl p-4">
                        <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 className="text-base font-bold">{t('Monthly Payment Trend')}</h3>
                                <p className="mt-1 text-xs text-muted-foreground">{t('Your payments over the last 6 months')}</p>
                            </div>
                            <div className="text-end">
                                <p className="text-xs text-muted-foreground">{t('Period Total')}</p>
                                <p className="text-lg font-bold tabular-nums text-primary">{formatCurrency(periodTotal)}</p>
                            </div>
                        </div>
                        {payments.length > 0 ? (
                            <BarChart data={payments} dataKey="payments" xAxisKey="month" color="hsl(var(--primary))" height={240} showTooltip showGrid />
                        ) : <div className="flex h-[240px] items-center justify-center text-sm text-muted-foreground">{t('No payment data available')}</div>}
                    </Card>
                <div className="animate-stagger grid grid-cols-1 gap-4 xl:grid-cols-2">
                    {documents.map(group => (
                        <Card key={group.title} className="animate-fade-up min-w-0 rounded-2xl p-4">
                            <div className="mb-4 flex items-start justify-between gap-3">
                                <div>
                                    <h3 className="text-base font-bold">{group.title}</h3>
                                    <p className="mt-1 text-xs text-muted-foreground">{t('Latest 5 records')}</p>
                                </div>
                                <span className={cn('flex h-9 w-9 shrink-0 items-center justify-center rounded-xl', group.background, group.tone)}><group.icon className="h-4 w-4" /></span>
                            </div>
                            <div className={cn('mb-2 flex flex-wrap items-center justify-between gap-2 rounded-xl px-3 py-2.5', group.background)}>
                                <span className="text-xs text-muted-foreground">{t('Recent Total')} · {group.items.length} {t('records')}</span>
                                <span className={cn('text-sm font-bold tabular-nums', group.tone)}>{formatCurrency(group.total)}</span>
                            </div>
                            <div className="max-h-96 overflow-y-auto">
                                {group.items.length > 0 ? group.items.map(item => (
                                    <div key={item.id} className="flex flex-wrap items-center justify-between gap-3 border-b py-3 last:border-0 last:pb-0">
                                        <div className="min-w-0 flex-1">
                                            <p className="break-words text-sm font-semibold">{item.number}</p>
                                            <div className="mt-1.5 flex flex-wrap items-center gap-2">
                                                <span className="text-xs text-muted-foreground">{item.date}</span>
                                                <span className={cn('max-w-full break-words rounded-full px-2 py-0.5 text-[11px] font-medium', statusBadgeColors[item.status.trim().toLowerCase()] || statusBadgeColors.draft)}>{t(item.status)}</span>
                                            </div>
                                        </div>
                                        <span className={cn('break-words text-sm font-bold tabular-nums', group.tone)}>{formatCurrency(item.amount)}</span>
                                    </div>
                                )) : (
                                    <div className="flex flex-col items-center gap-3 py-10 text-center text-muted-foreground">
                                        <group.icon className="h-9 w-9 opacity-40" />
                                        <p className="text-sm">{group.empty}</p>
                                    </div>
                                )}
                            </div>
                        </Card>
                    ))}
                </div>                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
