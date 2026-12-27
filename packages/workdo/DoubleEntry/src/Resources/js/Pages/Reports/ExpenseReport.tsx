import { useState, useEffect } from 'react';
import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { DatePicker } from '@/components/ui/date-picker';
import { FileText } from 'lucide-react';
import { AccountingReportDownloadMenu } from '@/components/accounting-report-download-menu';
import { formatDate, formatCurrency } from '@/utils/helpers';
import NoRecordsFound from '@/components/no-records-found';
import axios from 'axios';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Checkbox } from '@/components/ui/checkbox';

interface ExpenseItem {
    account_code: string;
    account_name: string;
    amount: number;
    breakdown?: Record<string, number>;
}

interface ExpenseReportData {
    expenses: ExpenseItem[];
    total_expenses: number;
    from_date: string;
    to_date: string;
    cost_centres?: Record<string, string>;
    split_by_cost_centre?: boolean;
    notes?: string[];
}

interface ExpenseReportProps {
    financialYear?: {
        year_start_date: string;
        year_end_date: string;
    }
}

export default function ExpenseReport({ financialYear }: ExpenseReportProps) {
    const { t } = useTranslation();
    const { auth, costCentres = [] } = usePage<any>().props;
    const [fromDate, setFromDate] = useState(financialYear?.year_start_date || '');
    const [toDate, setToDate] = useState(financialYear?.year_end_date || '');
    const [costCentre, setCostCentre] = useState('all');
    const [split, setSplit] = useState(false);
    const [data, setData] = useState<ExpenseReportData | null>(null);
    const [loading, setLoading] = useState(false);

    const fetchData = async () => {
        setLoading(true);
        try {
            const response = await axios.get(route('double-entry.reports.expense-report'), {
                params: { from_date: fromDate, to_date: toDate, split_by_cost_centre: split ? 1 : 0,
                    ...(costCentre === 'all' ? {} : { cost_centre: costCentre }) }
            });
            setData(response.data);
        } catch (error) {
            console.error('Error fetching expense report:', error);
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        fetchData();
    }, []);

    const handleDownloadPDF = () => {
        const printUrl = route('double-entry.reports.expense-report.print') +
            `?from_date=${fromDate}&to_date=${toDate}&download=pdf&split_by_cost_centre=${split ? 1 : 0}${costCentre === 'all' ? '' : `&cost_centre=${costCentre}`}`;
        window.open(printUrl, '_blank');
    };

    const handleDownloadExcel = () => {
        window.location.href = route('double-entry.reports.expense-report.excel') + `?from_date=${fromDate}&to_date=${toDate}&split_by_cost_centre=${split ? 1 : 0}${costCentre === 'all' ? '' : `&cost_centre=${costCentre}`}`;
    };

    const clearFilters = () => {
        setFromDate(financialYear?.year_start_date || '');
        setToDate(financialYear?.year_end_date || '');
        setCostCentre('all');
        setSplit(false);
    };

    const getPercentage = (amount: number) => {
        if (!data || data.total_expenses === 0) return 0;
        return ((amount / data.total_expenses) * 100).toFixed(1);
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
                    <div className="w-full sm:w-52">
                        <label className="block text-sm font-medium mb-1">{t('Cost Centre')}</label>
                        <Select value={costCentre} onValueChange={setCostCentre}>
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('All')}</SelectItem>
                                <SelectItem value="none">{t('Not assigned')}</SelectItem>
                                {costCentres.map((centre: any) => <SelectItem key={centre.id} value={String(centre.id)}>{centre.code} - {centre.name}{centre.is_active ? '' : ` (${t('Inactive')})`}</SelectItem>)}
                            </SelectContent>
                        </Select>
                    </div>
                    <label className="flex items-center gap-2 text-sm pb-2">
                        <Checkbox checked={split} onCheckedChange={(checked) => setSplit(checked === true)} />
                        {t('Split by cost centre')}
                    </label>
                    <div className="flex flex-wrap items-center gap-2 w-full sm:w-auto pt-1 sm:pt-0">
                        <Button onClick={fetchData} disabled={loading} size="sm" className="w-full sm:w-auto">
                            {loading ? t('Loading...') : t('Generate')}
                        </Button>
                        <Button variant="outline" onClick={clearFilters} size="sm" className="w-full sm:w-auto">{t('Clear')}</Button>
                        {data && auth.user?.permissions?.includes('print-expense-report') && (
                            <AccountingReportDownloadMenu onPdf={handleDownloadPDF} onExcel={handleDownloadExcel} />
                        )}
                    </div>
                </div>
            </CardContent>

            <CardContent className="p-0">
                {data && data.expenses.length > 0 ? (
                    <>
                        <div className="p-4 bg-gray-50 dark:bg-gray-800 border-b dark:border-gray-700 text-left rtl:text-right">
                            <h3 className="font-semibold text-lg">{t('Expense Report by Category')}</h3>
                            <p className="text-sm text-gray-600 dark:text-gray-400 mt-1">
                                <span dir="ltr" className="inline-block">{formatDate(data.from_date)}</span> {t('to')} <span dir="ltr" className="inline-block">{formatDate(data.to_date)}</span>
                            </p>
                            <p className="text-sm font-semibold mt-2">
                                {t('Total Expenses')}: <span className="tabular-nums">{formatCurrency(data.total_expenses)}</span>
                            </p>
                            {data.notes?.map((note, index) => <p key={index} className="text-xs text-muted-foreground mt-1">{note}</p>)}
                        </div>

                        <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800 max-h-[60vh] w-full">
                            <div className="min-w-[700px]">
                                <table className="w-full">
                                    <thead className="bg-gray-100 dark:bg-gray-800 sticky top-0">
                                        <tr>
                                            <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold">{t('Rank')}</th>
                                            <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold">{t('Account Code')}</th>
                                            <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold">{t('Expense Category')}</th>
                                            <th className="px-4 py-3 text-right rtl:text-left text-sm font-semibold">{t('Amount')}</th>
                                            {data.split_by_cost_centre && Object.keys(data.cost_centres || {}).length > 8 && <th className="px-4 py-3 text-left text-sm font-semibold">{t('Cost Centre')}</th>}
                                            {data.split_by_cost_centre && Object.keys(data.cost_centres || {}).length <= 8 && Object.entries(data.cost_centres || {}).map(([key, label]) =>
                                                <th key={key} className="px-4 py-3 text-right rtl:text-left text-sm font-semibold">{label}</th>)}
                                            {data.split_by_cost_centre && Object.keys(data.cost_centres || {}).length <= 8 && <th className="px-4 py-3 text-right rtl:text-left text-sm font-semibold">{t('Not assigned')}</th>}
                                            <th className="px-4 py-3 text-right rtl:text-left text-sm font-semibold">{t('% of Total')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {data.expenses.map((expense, idx) => (
                                            <tr key={idx} className={`border-t dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800 ${idx < 5 ? 'bg-blue-50/30 dark:bg-blue-900/20' : ''}`}>
                                                <td className="px-4 py-3 text-sm font-medium text-left rtl:text-right tabular-nums">{idx + 1}</td>
                                                <td className="px-4 py-3 text-sm text-left rtl:text-right font-mono whitespace-nowrap">{expense.account_code}</td>
                                                <td className="px-4 py-3 text-sm text-left rtl:text-right">{expense.account_name}</td>
                                                <td className="px-4 py-3 text-sm text-right rtl:text-left font-semibold tabular-nums whitespace-nowrap">
                                                    {formatCurrency(expense.amount)}
                                                </td>
                                                {data.split_by_cost_centre && Object.keys(data.cost_centres || {}).length > 8 && <td className="px-4 py-3 text-sm">
                                                    {[...Object.entries(data.cost_centres || {}), ['none', t('Not assigned')]].map(([key, label]) =>
                                                        <div key={key} className="flex justify-between gap-3"><span>{label}</span><span className="tabular-nums">{formatCurrency(expense.breakdown?.[key] || 0)}</span></div>)}
                                                </td>}
                                                {data.split_by_cost_centre && Object.keys(data.cost_centres || {}).length <= 8 && Object.keys(data.cost_centres || {}).map((key) =>
                                                    <td key={key} className="px-4 py-3 text-sm text-right tabular-nums">{formatCurrency(expense.breakdown?.[key] || 0)}</td>)}
                                                {data.split_by_cost_centre && Object.keys(data.cost_centres || {}).length <= 8 && <td className="px-4 py-3 text-sm text-right tabular-nums">{formatCurrency(expense.breakdown?.none || 0)}</td>}
                                                <td className="px-4 py-3 text-sm text-right rtl:text-left tabular-nums whitespace-nowrap">
                                                    <span dir="ltr" className="inline-block">{getPercentage(expense.amount)}%</span>
                                                </td>
                                            </tr>
                                        ))}
                                        <tr className="bg-gray-200 dark:bg-gray-800 font-bold border-t-4 border-gray-800 dark:border-gray-600 sticky bottom-0">
                                            <td colSpan={3} className="px-4 py-4 text-base text-left rtl:text-right">{t('Total Expenses')}</td>
                                            <td className="px-4 py-4 text-base text-right rtl:text-left tabular-nums whitespace-nowrap">{formatCurrency(data.total_expenses)}</td>
                                            <td className="px-4 py-4 text-base text-right rtl:text-left tabular-nums whitespace-nowrap">
                                                <span dir="ltr" className="inline-block">100%</span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </>
                ) : (
                    <NoRecordsFound
                        icon={FileText}
                        title={t('Expense Report')}
                        description={t('Select date range to generate the report')}
                        className="h-auto py-12"
                    />
                )}
            </CardContent>
        </Card>
    );
}
