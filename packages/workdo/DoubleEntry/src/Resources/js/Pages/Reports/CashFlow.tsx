import { useState, useEffect } from 'react';
import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { DatePicker } from '@/components/ui/date-picker';
import { FileText } from 'lucide-react';
import { AccountingReportDownloadMenu } from '@/components/accounting-report-download-menu';
import { formatCurrency } from '@/utils/helpers';
import NoRecordsFound from '@/components/no-records-found';
import axios from 'axios';

interface CashFlowData {
    beginning_cash: number;
    operating: number;
    investing: number;
    financing: number;
    net_cash_flow: number;
    ending_cash: number;
    from_date: string;
    to_date: string;
}

interface CashFlowProps {
    financialYear?: {
        year_start_date: string;
        year_end_date: string;
    }
}

export default function CashFlow({ financialYear }: CashFlowProps) {
    const { t } = useTranslation();
    const { auth } = usePage<any>().props;
    const [fromDate, setFromDate] = useState(financialYear?.year_start_date || '');
    const [toDate, setToDate] = useState(financialYear?.year_end_date || '');
    const [data, setData] = useState<CashFlowData | null>(null);
    const [loading, setLoading] = useState(false);

    const fetchData = async () => {
        setLoading(true);
        try {
            const response = await axios.get(route('double-entry.reports.cash-flow'), {
                params: { from_date: fromDate, to_date: toDate }
            });
            setData(response.data);
        } catch (error) {
            console.error('Error fetching cash flow:', error);
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        fetchData();
    }, []);

    const handleDownloadPDF = () => {
        const printUrl = route('double-entry.reports.cash-flow.print') +
            `?from_date=${fromDate}&to_date=${toDate}&download=pdf`;
        window.open(printUrl, '_blank');
    };

    const handleDownloadExcel = () => {
        window.location.href = route('double-entry.reports.cash-flow.excel') + `?from_date=${fromDate}&to_date=${toDate}`;
    };

    const clearFilters = () => {
        setFromDate(financialYear?.year_start_date || '');
        setToDate(financialYear?.year_end_date || '');
    };

    return (
        <Card className="shadow-sm">
            <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-gray-800/50">
                <div className="flex flex-col sm:flex-row sm:items-end gap-3 sm:gap-4 flex-wrap">
                    <div className="w-full sm:w-44">
                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('From Date')}</label>
                        <DatePicker
                            value={fromDate}
                            onChange={setFromDate}
                            placeholder={t('Select from date')}
                        />
                    </div>
                    <div className="w-full sm:w-44">
                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('To Date')}</label>
                        <DatePicker
                            value={toDate}
                            onChange={setToDate}
                            placeholder={t('Select to date')}
                        />
                    </div>
                    <div className="flex flex-wrap items-center gap-2 w-full sm:w-auto pt-1 sm:pt-0">
                        <Button onClick={fetchData} disabled={loading} size="sm" className="w-full sm:w-auto">
                            {loading ? t('Loading...') : t('Generate')}
                        </Button>
                        <Button variant="outline" onClick={clearFilters} size="sm" className="w-full sm:w-auto">{t('Clear')}</Button>
                        {data && auth.user?.permissions?.includes('print-cash-flow') && (
                            <AccountingReportDownloadMenu onPdf={handleDownloadPDF} onExcel={handleDownloadExcel} />
                        )}
                    </div>
                </div>
            </CardContent>

            <CardContent className="p-0">
                {data ? (
                    <>
                        <div className="p-3 sm:p-4 lg:p-6 bg-gray-50 dark:bg-gray-800 border-b dark:border-gray-700">
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
                                <div className="text-center p-3 sm:p-4 bg-white dark:bg-gray-900 rounded-lg border dark:border-gray-700">
                                    <p className="text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">{t('Beginning Cash')}</p>
                                    <p className="text-lg font-bold tabular-nums break-words">{formatCurrency(data.beginning_cash)}</p>
                                </div>
                                <div className="text-center p-3 sm:p-4 bg-white dark:bg-gray-900 rounded-lg border dark:border-gray-700">
                                    <p className="text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">{t('Net Cash Flow')}</p>
                                    <p className="text-lg font-bold tabular-nums break-words">{formatCurrency(data.net_cash_flow)}</p>
                                </div>
                                <div className="text-center p-3 sm:p-4 bg-white dark:bg-gray-900 rounded-lg border dark:border-gray-700">
                                    <p className="text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">{t('Ending Cash')}</p>
                                    <p className="text-lg font-bold tabular-nums break-words">{formatCurrency(data.ending_cash)}</p>
                                </div>
                            </div>
                        </div>
                        <div className="p-4 sm:p-6">
                            <div className="space-y-6">
                                <div className="bg-gray-50 dark:bg-gray-800 p-3 sm:p-4 rounded-lg">
                                    <h4 className="font-bold mb-3 text-base text-left rtl:text-right">{t('Cash Flow from Operating Activities')}</h4>
                                    <div className="flex justify-between items-center py-2 gap-4">
                                        <p className="text-sm text-left rtl:text-right">{t('Net cash from operations')}</p>
                                        <p className="text-sm font-semibold text-right rtl:text-left tabular-nums whitespace-nowrap shrink-0">{formatCurrency(data.operating)}</p>
                                    </div>
                                </div>

                                <div className="bg-gray-50 dark:bg-gray-800 p-3 sm:p-4 rounded-lg">
                                    <h4 className="font-bold mb-3 text-base text-left rtl:text-right">{t('Cash Flow from Investing Activities')}</h4>
                                    <div className="flex justify-between items-center py-2 gap-4">
                                        <p className="text-sm text-left rtl:text-right">{t('Net cash from investing')}</p>
                                        <p className="text-sm font-semibold text-right rtl:text-left tabular-nums whitespace-nowrap shrink-0">{formatCurrency(data.investing)}</p>
                                    </div>
                                </div>

                                <div className="bg-gray-50 dark:bg-gray-800 p-3 sm:p-4 rounded-lg">
                                    <h4 className="font-bold mb-3 text-base text-left rtl:text-right">{t('Cash Flow from Financing Activities')}</h4>
                                    <div className="flex justify-between items-center py-2 gap-4">
                                        <p className="text-sm text-left rtl:text-right">{t('Net cash from financing')}</p>
                                        <p className="text-sm font-semibold text-right rtl:text-left tabular-nums whitespace-nowrap shrink-0">{formatCurrency(data.financing)}</p>
                                    </div>
                                </div>

                                <div className="flex justify-between items-center py-3 sm:py-4 border-t-2 border-gray-300 dark:border-gray-700 font-bold text-base sm:text-lg gap-4">
                                    <p className="text-left rtl:text-right">{t('Net Increase/Decrease in Cash')}</p>
                                    <p className="text-right rtl:text-left tabular-nums whitespace-nowrap shrink-0">{formatCurrency(data.net_cash_flow)}</p>
                                </div>

                                <div className="flex justify-between items-center py-3 sm:py-4 border-t-4 border-gray-800 dark:border-gray-600 font-bold text-lg sm:text-xl gap-4">
                                    <p className="text-left rtl:text-right">{t('Ending Cash Balance')}</p>
                                    <p className="text-right rtl:text-left tabular-nums whitespace-nowrap shrink-0">{formatCurrency(data.ending_cash)}</p>
                                </div>
                            </div>
                        </div>
                    </>
                ) : (
                    <NoRecordsFound
                        icon={FileText}
                        title={t('Cash Flow Statement')}
                        description={t('Select date range to generate the report')}
                        className="h-auto py-12"
                    />
                )}
            </CardContent>
        </Card>
    );
}
