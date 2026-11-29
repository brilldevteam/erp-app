import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { LineChart } from '@/components/charts';
import { CreditCard, DollarSign, TrendingUp, Receipt } from 'lucide-react';
import { formatDate, formatCurrency } from '@/utils/helpers';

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

export default function ClientDashboard({ stats, monthlyPayments, recentReturnInvoices, recentCreditNotes, customer }: ClientProps) {
    const { t } = useTranslation();

    return (
        <AuthenticatedLayout
            breadcrumbs={[{label: t('Account')}, {label: t('Dashboard')}]}
            pageTitleClass="text-lg"
            pageTitle={t('Dashboard')}

        >
            <Head title={t('Dashboard')} />

            <div className="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                <Card className="border-blue-200 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 shadow-[6px_6px_14px_rgba(15,23,42,0.10),-6px_-6px_14px_rgba(255,255,255,0.90)]">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-blue-700 dark:text-blue-300">{t('Total Payments Made')}</CardTitle>
                        <DollarSign className="h-8 w-8 text-blue-700 dark:text-blue-300 opacity-80" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-blue-700 dark:text-blue-300">{formatCurrency(stats.total_payments)}</div>
                        <p className="text-xs text-blue-700 dark:text-blue-300 opacity-80 mt-1">{t('Total amount paid')}</p>
                    </CardContent>
                </Card>

                <Card className="border-green-200 dark:border-green-800/60 bg-green-50 dark:bg-green-950/40 shadow-[6px_6px_14px_rgba(15,23,42,0.10),-6px_-6px_14px_rgba(255,255,255,0.90)]">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-green-700 dark:text-green-300">{t('Total Revenue')}</CardTitle>
                        <TrendingUp className="h-8 w-8 text-green-700 dark:text-green-300 opacity-80" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-green-700 dark:text-green-300">{formatCurrency(stats.total_revenues)}</div>
                        <p className="text-xs text-green-700 dark:text-green-300 opacity-80 mt-1">{t('Revenue generated')}</p>
                    </CardContent>
                </Card>

                <Card className="border-purple-200 dark:border-purple-800/60 bg-purple-50 dark:bg-purple-950/40 shadow-[6px_6px_14px_rgba(15,23,42,0.10),-6px_-6px_14px_rgba(255,255,255,0.90)]">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-purple-700 dark:text-purple-300">{t('Payment Count')}</CardTitle>
                        <CreditCard className="h-8 w-8 text-purple-700 dark:text-purple-300 opacity-80" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-purple-700 dark:text-purple-300">{stats.payment_count}</div>
                        <p className="text-xs text-purple-700 dark:text-purple-300 opacity-80 mt-1">{t('Total transactions')}</p>
                    </CardContent>
                </Card>
            </div>

            <Card className="mb-6 border-gray-200 dark:border-white/10 bg-white dark:bg-card shadow-[7px_7px_16px_rgba(15,23,42,0.10),-7px_-7px_16px_rgba(255,255,255,0.95)]">
                <CardHeader>
                    <CardTitle className="text-base">{t('Monthly Payment Trend')}</CardTitle>
                </CardHeader>
                <CardContent>
                    <LineChart
                        data={monthlyPayments}
                        height={300}
                        showTooltip={true}
                        showGrid={true}
                        lines={[
                            { dataKey: 'payments', color: '#3b82f6', name: 'Payments' }
                        ]}
                        xAxisKey="month"
                        showLegend={true}
                    />
                </CardContent>
            </Card>

            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <Card className="border-gray-200 dark:border-white/10 bg-white dark:bg-card shadow-[7px_7px_16px_rgba(15,23,42,0.10),-7px_-7px_16px_rgba(255,255,255,0.95)]">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-base">{t('Recent Return Sales Invoice')}</CardTitle>
                        <Receipt className="h-5 w-5 text-gray-500 dark:text-slate-400" />
                    </CardHeader>
                    <CardContent>
                        <div className="max-h-96 overflow-y-auto space-y-3">
                            {recentReturnInvoices.length > 0 ? (
                                recentReturnInvoices.map((invoice) => (
                                    <div key={invoice.id} className="flex justify-between items-center p-3 rounded-lg border">
                                        <div className="flex items-center space-x-3">
                                            <div className="p-2 bg-red-100 dark:bg-red-950/40 rounded-full">
                                                <Receipt className="h-4 w-4 text-red-600 dark:text-red-300" />
                                            </div>
                                            <div>
                                                <p className="font-medium text-sm">{invoice.invoice_number}</p>
                                                <p className="text-xs text-gray-600 dark:text-slate-300">{invoice.status}</p>
                                                <p className="text-xs text-gray-500 dark:text-slate-400">{invoice.date}</p>
                                            </div>
                                        </div>
                                        <div className="text-red-600 dark:text-red-300 font-bold">
                                            {formatCurrency(invoice.amount)}
                                        </div>
                                    </div>
                                ))
                            ) : (
                                <div className="text-center py-8 text-gray-500 dark:text-slate-400">
                                    <Receipt className="h-12 w-12 mx-auto mb-4 opacity-50" />
                                    <p>{t('No return invoices yet')}</p>
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>

                <Card className="border-gray-200 dark:border-white/10 bg-white dark:bg-card shadow-[7px_7px_16px_rgba(15,23,42,0.10),-7px_-7px_16px_rgba(255,255,255,0.95)]">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-base">{t('Recent Credit Notes')}</CardTitle>
                        <CreditCard className="h-5 w-5 text-gray-500 dark:text-slate-400" />
                    </CardHeader>
                    <CardContent>
                        <div className="max-h-96 overflow-y-auto space-y-3">
                            {recentCreditNotes.length > 0 ? (
                                recentCreditNotes.map((note) => (
                                    <div key={note.id} className="flex justify-between items-center p-3 rounded-lg border">
                                        <div className="flex items-center space-x-3">
                                            <div className="p-2 bg-green-100 dark:bg-green-950/40 rounded-full">
                                                <CreditCard className="h-4 w-4 text-green-600 dark:text-green-300" />
                                            </div>
                                            <div>
                                                <p className="font-medium text-sm">{note.credit_note_number}</p>
                                                <p className="text-xs text-gray-600 dark:text-slate-300">{note.status}</p>
                                                <p className="text-xs text-gray-500 dark:text-slate-400">{note.date}</p>
                                            </div>
                                        </div>
                                        <div className="text-green-600 dark:text-green-300 font-bold">
                                            {formatCurrency(note.amount)}
                                        </div>
                                    </div>
                                ))
                            ) : (
                                <div className="text-center py-8 text-gray-500 dark:text-slate-400">
                                    <CreditCard className="h-12 w-12 mx-auto mb-4 opacity-50" />
                                    <p>{t('No credit notes yet')}</p>
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
