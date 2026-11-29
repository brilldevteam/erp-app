import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { LineChart } from '@/components/charts';
import { CreditCard, DollarSign, TrendingDown, Receipt } from 'lucide-react';
import { formatDate, formatCurrency } from '@/utils/helpers';

interface VendorProps {
    stats: {
        total_payments: number;
        total_expenses: number;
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
    vendor: {
        name: string;
    };
}

export default function VendorDashboard({ stats, monthlyPayments, recentReturnInvoices, recentDebitNotes, vendor }: VendorProps) {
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
                        <p className="text-xs text-blue-700 dark:text-blue-300 opacity-80 mt-1">{t('Total amount received')}</p>
                    </CardContent>
                </Card>

                <Card className="border-red-200 dark:border-red-800/60 bg-red-50 dark:bg-red-950/40 shadow-[6px_6px_14px_rgba(15,23,42,0.10),-6px_-6px_14px_rgba(255,255,255,0.90)]">
                    <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                        <CardTitle className="text-sm font-medium text-red-700 dark:text-red-300">{t('Total Expense')}</CardTitle>
                        <TrendingDown className="h-8 w-8 text-red-700 dark:text-red-300 opacity-80" />
                    </CardHeader>
                    <CardContent>
                        <div className="text-2xl font-bold text-red-700 dark:text-red-300">{formatCurrency(stats.total_expenses)}</div>
                        <p className="text-xs text-red-700 dark:text-red-300 opacity-80 mt-1">{t('Total expenses')}</p>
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
                        <CardTitle className="text-base">{t('Recent Return Purchase Invoice')}</CardTitle>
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
                        <CardTitle className="text-base">{t('Recent Debit Notes')}</CardTitle>
                        <CreditCard className="h-5 w-5 text-gray-500 dark:text-slate-400" />
                    </CardHeader>
                    <CardContent>
                        <div className="max-h-96 overflow-y-auto space-y-3">
                            {recentDebitNotes.length > 0 ? (
                                recentDebitNotes.map((note) => (
                                    <div key={note.id} className="flex justify-between items-center p-3 rounded-lg border">
                                        <div className="flex items-center space-x-3">
                                            <div className="p-2 bg-orange-100 dark:bg-orange-950/40 rounded-full">
                                                <CreditCard className="h-4 w-4 text-orange-600 dark:text-orange-300" />
                                            </div>
                                            <div>
                                                <p className="font-medium text-sm">{note.debit_note_number}</p>
                                                <p className="text-xs text-gray-600 dark:text-slate-300">{note.status}</p>
                                                <p className="text-xs text-gray-500 dark:text-slate-400">{note.date}</p>
                                            </div>
                                        </div>
                                        <div className="text-orange-600 dark:text-orange-300 font-bold">
                                            {formatCurrency(note.amount)}
                                        </div>
                                    </div>
                                ))
                            ) : (
                                <div className="text-center py-8 text-gray-500 dark:text-slate-400">
                                    <CreditCard className="h-12 w-12 mx-auto mb-4 opacity-50" />
                                    <p>{t('No debit notes yet')}</p>
                                </div>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
