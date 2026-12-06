import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent } from "@/components/ui/card";
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { FileText, Printer, ArrowLeft } from 'lucide-react';
import { formatDate, formatCurrency } from '@/utils/helpers';
import NoRecordsFound from '@/components/no-records-found';

interface CustomerDetailProps {
    customerData: {
        customer: { id: number; name: string; email: string };
        date_range: { start_date: string | null; end_date: string | null };
        invoices: any[];
        returns: any[];
        credit_notes: any[];
        payments: any[];
        summary: {
            total_invoiced: number;
            total_returns: number;
            total_credit_notes: number;
            total_payments: number;
            balance: number;
        };
    };
}

export default function CustomerDetail() {
    const { t } = useTranslation();
    const { customerData, auth } = usePage<any>().props;

    const getDefaultDates = () => {
        const today = new Date();
        const threeMonthsAgo = new Date(today.getFullYear(), today.getMonth() - 3, today.getDate());
        return {
            start: threeMonthsAgo.toISOString().split('T')[0],
            end: today.toISOString().split('T')[0]
        };
    };

    const defaultDates = getDefaultDates();
    const [startDate, setStartDate] = useState(customerData.date_range.start_date || defaultDates.start);
    const [endDate, setEndDate] = useState(customerData.date_range.end_date || defaultDates.end);

    useFlashMessages();

    const handleFilter = () => {
        router.get(route('account.reports.customer-detail', customerData.customer.id), {
            start_date: startDate,
            end_date: endDate
        }, { preserveState: true });
    };

    // Fetch data with default dates on initial load if no dates provided
    useState(() => {
        if (!customerData.date_range.start_date && !customerData.date_range.end_date) {
            router.get(route('account.reports.customer-detail', customerData.customer.id), {
                start_date: defaultDates.start,
                end_date: defaultDates.end
            }, { preserveState: true, replace: true });
        }
    });

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Accounting'), url: route('account.index') },
                { label: t('Reports'), url: route('account.reports.index') },
                { label: t('Customer Detail') }
            ]}
            pageTitle={t('Customer Detail')}
            pageActions={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('account.customers.index'))}
                >
                    <ArrowLeft className="h-3.5 w-3.5" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={t('Customer Detail')} />

            <Card className="shadow-sm mb-4">
                <CardContent className="p-6">
                    <div className="mb-4">
                        <h2 className="text-1xl font-bold dark:text-white">{customerData.customer.name}</h2>
                        <p className="text-sm text-gray-600 dark:text-gray-400">{customerData.customer.email}</p>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div>
                            <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Start Date')}</label>
                            <DatePicker value={startDate} onChange={setStartDate} placeholder={t('Select start date')} />
                        </div>
                        <div>
                            <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('End Date')}</label>
                            <DatePicker value={endDate} onChange={setEndDate} placeholder={t('Select end date')} />
                        </div>
                        <div className="flex items-end gap-2">
                            <Button onClick={handleFilter} size="sm">{t('Filter')}</Button>
                            {auth.user?.permissions?.includes('print-customer-detail-report') && (
                                <Button variant="outline" size="sm" onClick={() => window.open(route('account.reports.customer-detail.print', customerData.customer.id) + `?start_date=${startDate}&end_date=${endDate}&download=pdf`, '_blank')} className="gap-2">
                                    <Printer className="h-4 w-4" />
                                    {t('Download PDF')}
                                </Button>
                            )}
                        </div>
                    </div>

                    <div className="grid grid-cols-2 md:grid-cols-5 gap-4 mt-6 p-4 bg-gray-50 dark:bg-slate-700 rounded-lg">
                        <div>
                            <p className="text-sm text-gray-600 dark:text-gray-400">{t('Total Invoiced')}</p>
                            <p className="text-lg font-semibold dark:text-gray-200">{formatCurrency(customerData.summary.total_invoiced)}</p>
                        </div>
                        <div>
                            <p className="text-sm text-gray-600 dark:text-gray-400">{t('Total Returns')}</p>
                            <p className="text-lg font-semibold dark:text-gray-200">{formatCurrency(customerData.summary.total_returns)}</p>
                        </div>
                        <div>
                            <p className="text-sm text-gray-600 dark:text-gray-400">{t('Total Credit Notes')}</p>
                            <p className="text-lg font-semibold dark:text-gray-200">{formatCurrency(customerData.summary.total_credit_notes)}</p>
                        </div>
                        <div>
                            <p className="text-sm text-gray-600 dark:text-gray-400">{t('Total Payments')}</p>
                            <p className="text-lg font-semibold dark:text-gray-200">{formatCurrency(customerData.summary.total_payments)}</p>
                        </div>
                        <div>
                            <p className="text-sm text-gray-600 dark:text-gray-400">{t('Balance')}</p>
                            <p className="text-lg font-semibold text-blue-600 dark:text-blue-400">{formatCurrency(customerData.summary.balance)}</p>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <div className="grid grid-cols-1 gap-4">
                <Card className="shadow-sm">
                    <CardContent className="p-0">
                        <div className="p-4 bg-gray-50 dark:bg-slate-700 border-b dark:border-slate-600">
                            <h3 className="font-semibold text-lg dark:text-white">{t('Sales Invoices')}</h3>
                        </div>
                        {customerData.invoices.length > 0 ? (
                            <div className="overflow-x-auto">
                                <table className="w-full">
                                    <thead className="bg-gray-100 dark:bg-slate-700">
                                        <tr>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Invoice Number')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Invoice Date')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Due Date')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Status')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold dark:text-gray-200">{t('Subtotal')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold dark:text-gray-200">{t('Tax')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold dark:text-gray-200">{t('Total Amount')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold dark:text-gray-200">{t('Balance')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {customerData.invoices.map((invoice: any, idx: number) => (
                                            <tr key={idx} className="border-t dark:border-slate-600 hover:bg-gray-50 dark:hover:bg-slate-700/50">
                                                <td className="px-4 py-3 font-medium dark:text-gray-200">{invoice.invoice_number}</td>
                                                <td className="px-4 py-3 dark:text-gray-200">{formatDate(invoice.date)}</td>
                                                <td className="px-4 py-3 dark:text-gray-200">{formatDate(invoice.due_date)}</td>
                                                <td className="px-4 py-3">
                                                    <span className="px-2 py-1 text-xs rounded-full bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300 capitalize">
                                                        {invoice.status}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 text-right dark:text-gray-200">{formatCurrency(invoice.subtotal)}</td>
                                                <td className="px-4 py-3 text-right dark:text-gray-200">{formatCurrency(invoice.tax_amount)}</td>
                                                <td className="px-4 py-3 text-right dark:text-gray-200">{formatCurrency(invoice.total_amount)}</td>
                                                <td className="px-4 py-3 text-right font-semibold dark:text-gray-200">{formatCurrency(invoice.balance_amount)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : (
                            <NoRecordsFound icon={FileText} title={t('No Invoices')} description={t('No sales invoices found')} className="h-auto py-8" />
                        )}
                    </CardContent>
                </Card>

                <Card className="shadow-sm">
                    <CardContent className="p-0">
                        <div className="p-4 bg-gray-50 dark:bg-slate-700 border-b dark:border-slate-600">
                            <h3 className="font-semibold text-lg dark:text-white">{t('Sales Returns')}</h3>
                        </div>
                        {customerData.returns.length > 0 ? (
                            <div className="overflow-x-auto">
                                <table className="w-full">
                                    <thead className="bg-gray-100 dark:bg-slate-700">
                                        <tr>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Return Number')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Date')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Status')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold dark:text-gray-200">{t('Subtotal')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold dark:text-gray-200">{t('Tax')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold dark:text-gray-200">{t('Total Amount')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {customerData.returns.map((ret: any, idx: number) => (
                                            <tr key={idx} className="border-t dark:border-slate-600 hover:bg-gray-50 dark:hover:bg-slate-700/50">
                                                <td className="px-4 py-3 font-medium dark:text-gray-200">{ret.return_number}</td>
                                                <td className="px-4 py-3 dark:text-gray-200">{formatDate(ret.date)}</td>
                                                <td className="px-4 py-3">
                                                    <span className="px-2 py-1 text-xs rounded-full bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300 capitalize">
                                                        {ret.status}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 text-right dark:text-gray-200">{formatCurrency(ret.subtotal)}</td>
                                                <td className="px-4 py-3 text-right dark:text-gray-200">{formatCurrency(ret.tax_amount)}</td>
                                                <td className="px-4 py-3 text-right font-semibold dark:text-gray-200">{formatCurrency(ret.total_amount)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : (
                            <NoRecordsFound icon={FileText} title={t('No Returns')} description={t('No sales returns found')} className="h-auto py-8" />
                        )}
                    </CardContent>
                </Card>

                <Card className="shadow-sm">
                    <CardContent className="p-0">
                        <div className="p-4 bg-gray-50 dark:bg-slate-700 border-b dark:border-slate-600">
                            <h3 className="font-semibold text-lg dark:text-white">{t('Credit Notes')}</h3>
                        </div>
                        {customerData.credit_notes.length > 0 ? (
                            <div className="overflow-x-auto">
                                <table className="w-full">
                                    <thead className="bg-gray-100 dark:bg-slate-700">
                                        <tr>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Credit Note Number')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Date')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Status')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold dark:text-gray-200">{t('Total Amount')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold dark:text-gray-200">{t('Applied')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold dark:text-gray-200">{t('Balance')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {customerData.credit_notes.map((note: any, idx: number) => (
                                            <tr key={idx} className="border-t dark:border-slate-600 hover:bg-gray-50 dark:hover:bg-slate-700/50">
                                                <td className="px-4 py-3 font-medium dark:text-gray-200">{note.credit_note_number}</td>
                                                <td className="px-4 py-3 dark:text-gray-200">{formatDate(note.date)}</td>
                                                <td className="px-4 py-3">
                                                    <span className="px-2 py-1 text-xs rounded-full bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-300 capitalize">
                                                        {note.status}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 text-right dark:text-gray-200">{formatCurrency(note.total_amount)}</td>
                                                <td className="px-4 py-3 text-right dark:text-gray-200">{formatCurrency(note.applied_amount)}</td>
                                                <td className="px-4 py-3 text-right font-semibold dark:text-gray-200">{formatCurrency(note.balance_amount)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : (
                            <NoRecordsFound icon={FileText} title={t('No Credit Notes')} description={t('No credit notes found')} className="h-auto py-8" />
                        )}
                    </CardContent>
                </Card>

                <Card className="shadow-sm">
                    <CardContent className="p-0">
                        <div className="p-4 bg-gray-50 dark:bg-slate-700 border-b dark:border-slate-600">
                            <h3 className="font-semibold text-lg dark:text-white">{t('Customer Payments')}</h3>
                        </div>
                        {customerData.payments.length > 0 ? (
                            <div className="overflow-x-auto">
                                <table className="w-full">
                                    <thead className="bg-gray-100 dark:bg-slate-700">
                                        <tr>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Payment Number')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Date')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Bank Account')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Reference')}</th>
                                            <th className="px-4 py-3 text-left text-sm font-semibold dark:text-gray-200">{t('Status')}</th>
                                            <th className="px-4 py-3 text-right text-sm font-semibold dark:text-gray-200">{t('Amount')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {customerData.payments.map((payment: any, idx: number) => (
                                            <tr key={idx} className="border-t dark:border-slate-600 hover:bg-gray-50 dark:hover:bg-slate-700/50">
                                                <td className="px-4 py-3 font-medium dark:text-gray-200">{payment.payment_number}</td>
                                                <td className="px-4 py-3 dark:text-gray-200">{formatDate(payment.date)}</td>
                                                <td className="px-4 py-3 text-sm text-gray-600 dark:text-gray-400">{payment.bank_account || '-'}</td>
                                                <td className="px-4 py-3 text-sm text-gray-600 dark:text-gray-400">{payment.reference_number || '-'}</td>
                                                <td className="px-4 py-3">
                                                    <span className="px-2 py-1 text-xs rounded-full bg-teal-100 text-teal-800 dark:bg-teal-900/30 dark:text-teal-300 capitalize">
                                                        {payment.status}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 text-right font-semibold dark:text-gray-200">{formatCurrency(payment.amount)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : (
                            <NoRecordsFound icon={FileText} title={t('No Payments')} description={t('No customer payments found')} className="h-auto py-8" />
                        )}
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
