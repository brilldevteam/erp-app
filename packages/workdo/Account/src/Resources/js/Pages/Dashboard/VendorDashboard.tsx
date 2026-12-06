import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { CreditCard, Receipt, Wallet, ChevronRight, TrendingUp, Landmark, CalendarDays } from 'lucide-react';
import { formatCurrency } from '@/utils/helpers';
import { cn } from '@/lib/utils';
import { BarChart } from '@/components/charts';

interface VendorDashboardProps {
    stats: {
        total_payments: number;
        total_debit_notes: number;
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
    recentDebitNotes: Array<{
        id: number;
        debit_note_number: string;
        amount: number;
        date: string;
        status: string;
    }>;
    vendor: { name: string };
}

const cardClass = "animate-fade-up rounded-2xl border bg-card p-4 shadow-sm";

const statTones = {
    sky: { card: 'border-sky-200 bg-sky-50 dark:border-sky-900/50 dark:bg-sky-950/30', icon: 'bg-sky-500 text-white shadow-sky-500/20', line: 'border-sky-200/80 dark:border-sky-900/50' },
    amber: { card: 'border-amber-200 bg-amber-50 dark:border-amber-900/50 dark:bg-amber-950/30', icon: 'bg-amber-500 text-white shadow-amber-500/20', line: 'border-amber-200/80 dark:border-amber-900/50' },
    violet: { card: 'border-violet-200 bg-violet-50 dark:border-violet-900/50 dark:bg-violet-950/30', icon: 'bg-violet-500 text-white shadow-violet-500/20', line: 'border-violet-200/80 dark:border-violet-900/50' },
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
    const Tile = onClick ? 'button' : 'div';

    return (
        <Tile {...(onClick ? { type: 'button' as const, onClick } : {})}
            className={cn(
                "animate-fade-up flex h-full min-w-0 w-full flex-col rounded-2xl border p-4 text-start shadow-sm transition-all duration-200",
                onClick && "group hover:-translate-y-0.5 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2",
                statTones[tone].card
            )}>
            <div className="flex items-center justify-between gap-3">
                <p className="text-sm font-medium text-muted-foreground">{label}</p>
                <span className={cn("flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-white shadow-md", statTones[tone].icon)}>
                    <Icon className="h-5 w-5" />
                </span>
            </div>
            <p className="mb-3 mt-2 break-words text-xl font-bold tracking-tight tabular-nums lg:text-2xl">{value}</p>
            <div className={cn("mt-auto flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-t pt-2 text-xs", statTones[tone].line)}>
                <span className="text-muted-foreground">{footLabel}</span>
                <span className="flex min-w-0 items-center gap-2 font-semibold text-foreground">
                    <span className="break-words tabular-nums">{footValue}</span>
                    {onClick && <ChevronRight className="h-3.5 w-3.5 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 rtl:rotate-180 rtl:group-hover:-translate-x-0.5" />}
                </span>
            </div>
        </Tile>
    );
}

function CardHeading({ title, action }: { title: string; action?: React.ReactNode }) {
    return (
        <div className="mb-3 flex items-center justify-between gap-3">
            <h3 className="text-base font-bold">{title}</h3>
            {action}
        </div>
    );
}

function ViewAll({ onClick }: { onClick: () => void }) {
    const { t } = useTranslation();
    return (
        <button type="button" onClick={onClick}
            className="flex shrink-0 items-center gap-0.5 text-xs text-muted-foreground transition-colors hover:text-primary">
            {t('View all')}<ChevronRight className="h-3.5 w-3.5" />
        </button>
    );
}

export default function VendorDashboard() {
    const { t } = useTranslation();
    const { stats, monthlyPayments = [], recentReturnInvoices = [], recentDebitNotes = [], vendor } = usePage<VendorDashboardProps>().props;
    const totalPayments = Number(stats.total_payments) || 0;
    const count = Number(stats.payment_count) || 0;
    const average = count > 0 ? totalPayments / count : 0;
    const monthly = monthlyPayments.map(item => ({ ...item, payments: Number(item.payments) || 0 }));
    const periodTotal = monthly.reduce((total, item) => total + item.payments, 0);
    const peak = monthly.reduce<(typeof monthly)[number] | undefined>((best, item) => !best || item.payments > best.payments ? item : best, undefined);
    const recentReturnsTotal = recentReturnInvoices.reduce((total, item) => total + (Number(item.amount) || 0), 0);
    const recentNotesTotal = recentDebitNotes.reduce((total, item) => total + (Number(item.amount) || 0), 0);
    const focus = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2';

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('Account') }, { label: t('Dashboard') }]} pageTitle={t('Vendor Dashboard')}>
            <Head title={t('Vendor Dashboard')} />
            <div className="space-y-4">
                <div className="animate-stagger grid grid-cols-1 gap-4 md:grid-cols-3">
                    <StatTile icon={Wallet} tone="sky" value={formatCurrency(totalPayments)} label={t('Payments Made')} footLabel={t('Total transactions')} footValue={count} onClick={() => router.get(route('account.vendor-payments.index'))} />
                    <StatTile icon={Receipt} tone="amber" value={formatCurrency(stats.total_debit_notes)} label={t('Debit Notes')} footLabel={t('Recent records')} footValue={recentDebitNotes.length} onClick={() => router.get(route('account.debit-notes.index'))} />
                    <StatTile icon={CreditCard} tone="violet" value={count} label={t('Transactions')} footLabel={t('Avg per transaction')} footValue={formatCurrency(average)} />
                </div>
                <div className="grid grid-cols-1 items-start gap-4 lg:grid-cols-12">
                    <div className="space-y-4 lg:col-span-4 xl:col-span-3">
                        <section className={cardClass}>
                            <CardHeading title={t('Account Overview')} />
                            <div className="relative overflow-hidden rounded-xl bg-gradient-to-br from-blue-500 to-blue-700 p-4 text-white shadow-lg shadow-blue-500/15">
                                <Landmark className="absolute -end-3 bottom-0 h-24 w-24 rotate-12 opacity-10" />
                                <div className="relative flex items-center gap-2"><Landmark className="h-5 w-5 shrink-0" /><p className="break-words text-sm font-medium">{vendor?.name || t('Vendor Account')}</p></div>
                                <p className="mt-3 text-xs text-blue-100">{t('Total Payments Made')}</p>
                                <p className="relative mt-1 break-words text-2xl font-semibold tabular-nums">{formatCurrency(totalPayments)}</p>
                                <p className="mt-2 text-[11px] text-blue-100">{t('All time payments')}</p>
                            </div>
                            <dl className="mt-3 divide-y text-xs">
                                <div className="flex flex-wrap justify-between gap-2 py-3"><dt className="text-muted-foreground">{t('Total Debit Notes')}</dt><dd className="font-semibold tabular-nums">{formatCurrency(stats.total_debit_notes)}</dd></div>
                                <div className="flex flex-wrap justify-between gap-2 py-3"><dt className="text-muted-foreground">{t('Average Payment')}</dt><dd className="font-semibold tabular-nums">{formatCurrency(average)}</dd></div>
                            </dl>
                        </section>
                        <section className={cardClass}>
                            <CardHeading title={t('Quick Actions')} />
                            <div className="grid grid-cols-2 gap-2">
                                {[{ label: t('Payments'), route: 'account.vendor-payments.index', icon: Wallet, tone: 'bg-blue-500/10 text-blue-500' }, { label: t('Debit Notes'), route: 'account.debit-notes.index', icon: Receipt, tone: 'bg-amber-500/10 text-amber-600' }].map(item => <button key={item.route} type="button" onClick={() => router.get(route(item.route))} className={cn('group flex flex-col items-center gap-2 rounded-xl bg-muted/40 p-3 text-xs font-medium transition-colors hover:bg-muted', focus)}><span className={cn('rounded-xl p-2.5 transition-transform group-hover:scale-110', item.tone)}><item.icon className="h-5 w-5" /></span>{item.label}</button>)}
                            </div>
                        </section>
                    </div>
                    <div className="space-y-4 lg:col-span-8 xl:col-span-9">
                        <div className="grid grid-cols-1 items-start gap-4 xl:grid-cols-3">
                            <section className={cn(cardClass, 'xl:col-span-2')}>
                                <div className="mb-4 flex flex-wrap items-start justify-between gap-3"><div><h2 className="text-base font-bold">{t('Monthly Payments')}</h2><p className="mt-1 text-xs text-muted-foreground">{t('Last 6 months trend')}</p></div><span className="flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs text-muted-foreground"><CalendarDays className="h-3.5 w-3.5" />{t('Monthly')}</span></div>
                                {monthly.length > 0 ? <BarChart data={monthly} dataKey="payments" xAxisKey="month" color="hsl(var(--primary))" height={220} showTooltip showGrid /> : <p className="flex h-[220px] items-center justify-center text-sm text-muted-foreground">{t('No payment data available')}</p>}
                                <div className="mt-2 flex flex-wrap items-center justify-between gap-2 border-t pt-3 text-xs"><span className="text-muted-foreground">{t('Period Total')}</span><span className="font-semibold tabular-nums">{formatCurrency(periodTotal)}</span></div>
                            </section>
                            <section className={cardClass}>
                                <CardHeading title={t('Payment Summary')} />
                                <div className="rounded-xl bg-primary/5 p-4"><span className="mb-2 inline-flex rounded-lg bg-primary/10 p-2 text-primary"><TrendingUp className="h-4 w-4" /></span><p className="text-xs text-muted-foreground">{t('Highest Payment Month')}</p><p className="mt-1 text-xl font-bold">{peak && peak.payments > 0 ? peak.month : '—'}</p><p className="mt-1 break-words text-sm font-semibold tabular-nums text-primary">{formatCurrency(peak?.payments ?? 0)}</p></div>
                                <dl className="mt-3 divide-y text-xs"><div className="flex flex-wrap justify-between gap-2 py-3"><dt className="text-muted-foreground">{t('Recent Returns Total')}</dt><dd className="font-semibold tabular-nums">{formatCurrency(recentReturnsTotal)}</dd></div><div className="flex flex-wrap justify-between gap-2 py-3"><dt className="text-muted-foreground">{t('Recent Debit Notes Total')}</dt><dd className="font-semibold tabular-nums">{formatCurrency(recentNotesTotal)}</dd></div></dl>
                                <p className="text-[11px] text-muted-foreground">{t('Recent totals cover only the records shown below')}</p>
                            </section>
                        </div>
                        <div className="animate-stagger grid grid-cols-1 gap-4 xl:grid-cols-2">
                {/* Recent Return Invoices */}
                <div className={cardClass}>
                    <CardHeading title={t('Recent Return Invoices')} />
                    {recentReturnInvoices.length === 0 ? (
                        <div className="flex h-40 flex-col items-center justify-center gap-2 text-sm text-muted-foreground">
                            <Receipt className="h-6 w-6" />{t('No Data')}
                        </div>
                    ) : (
                        <div className="divide-y">
                            {recentReturnInvoices.map((inv) => (
                                <div key={inv.id} className="flex items-center justify-between gap-3 py-3">
                                    <div className="flex items-center gap-3 min-w-0">
                                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-rose-500/10 text-rose-600">
                                            <Receipt className="h-4 w-4" />
                                        </span>
                                        <div className="min-w-0">
                                            <p className="truncate text-[13px] font-semibold">{inv.invoice_number}</p>
                                            <p className="text-xs text-muted-foreground">{inv.date}</p>
                                        </div>
                                    </div>
                                    <div className="shrink-0 text-end">
                                        <p className="text-[13px] font-bold tabular-nums text-rose-600 dark:text-rose-400">{formatCurrency(inv.amount)}</p>
                                        <p className="text-[11px] capitalize text-muted-foreground">{inv.status}</p>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                {/* Recent Debit Notes */}
                <div className={cardClass}>
                    <CardHeading
                        title={t('Recent Debit Notes')}
                        action={<ViewAll onClick={() => router.get(route('account.debit-notes.index'))} />}
                    />
                    {recentDebitNotes.length === 0 ? (
                        <div className="flex h-40 flex-col items-center justify-center gap-2 text-sm text-muted-foreground">
                            <CreditCard className="h-6 w-6" />{t('No Data')}
                        </div>
                    ) : (
                        <div className="divide-y">
                            {recentDebitNotes.map((note) => (
                                <div key={note.id} className="flex items-center justify-between gap-3 py-3">
                                    <div className="flex items-center gap-3 min-w-0">
                                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-500/10 text-amber-600">
                                            <CreditCard className="h-4 w-4" />
                                        </span>
                                        <div className="min-w-0">
                                            <p className="truncate text-[13px] font-semibold">{note.debit_note_number}</p>
                                            <p className="text-xs text-muted-foreground">{note.date}</p>
                                        </div>
                                    </div>
                                    <div className="shrink-0 text-end">
                                        <p className="text-[13px] font-bold tabular-nums text-amber-600 dark:text-amber-400">{formatCurrency(note.amount)}</p>
                                        <span className={cn(
                                            "inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold capitalize",
                                            note.status === 'approved' ? 'bg-emerald-500/10 text-emerald-600' : 'bg-muted text-muted-foreground'
                                        )}>
                                            <span className={cn("h-1.5 w-1.5 rounded-full", note.status === 'approved' ? 'bg-emerald-500' : 'bg-muted-foreground')} />
                                            {note.status}
                                        </span>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
