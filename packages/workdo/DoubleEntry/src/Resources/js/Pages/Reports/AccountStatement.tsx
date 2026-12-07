import { useState, useEffect } from 'react';
import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { FileText } from 'lucide-react';
import { AccountingReportDownloadMenu } from '@/components/accounting-report-download-menu';
import { formatDate, formatCurrency } from '@/utils/helpers';
import NoRecordsFound from '@/components/no-records-found';
import axios from 'axios';

interface Account {
    id: number;
    account_code: string;
    account_name: string;
}

interface Transaction {
    id: number;
    date: string;
    description: string;
    reference_type: string;
    debit: number;
    credit: number;
    balance: number;
}

interface AccountStatementData {
    opening_balance: number;
    transactions: Transaction[];
    closing_balance: number;
}

interface AccountStatementProps {
    financialYear?: {
        year_start_date: string;
        year_end_date: string;
    }
}

export default function AccountStatement({ financialYear }: AccountStatementProps) {
    const { t } = useTranslation();
    const { auth } = usePage<any>().props;
    const [accountId, setAccountId] = useState('');
    const [fromDate, setFromDate] = useState(financialYear?.year_start_date || '');
    const [toDate, setToDate] = useState(financialYear?.year_end_date || '');
    const [accounts, setAccounts] = useState<Account[]>([]);
    const [data, setData] = useState<AccountStatementData | null>(null);
    const [selectedAccount, setSelectedAccount] = useState<Account | null>(null);
    const [loading, setLoading] = useState(false);

    const fetchData = async () => {
        if (!accountId) return;

        setLoading(true);
        try {
            const response = await axios.get(route('double-entry.reports.account-statement'), {
                params: { account_id: accountId, from_date: fromDate, to_date: toDate }
            });
            setData(response.data.data);
            setAccounts(response.data.accounts);
            setSelectedAccount(response.data.selectedAccount);
        } catch (error) {
            console.error('Error fetching account statement:', error);
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        const loadData = async () => {
            try {
                const response = await axios.get(route('double-entry.reports.account-statement'));
                setAccounts(response.data.accounts);
                if (response.data.data) {
                    setData(response.data.data);
                }
                if (response.data.selectedAccount) {
                    setAccountId(response.data.selectedAccount.id.toString());
                    setSelectedAccount(response.data.selectedAccount);
                }
            } catch (error) {
                console.error('Error loading data:', error);
            }
        };
        loadData();
    }, []);

    const handleDownloadPDF = () => {
        const printUrl = route('double-entry.reports.account-statement.print') +
            `?account_id=${accountId}&from_date=${fromDate}&to_date=${toDate}&download=pdf`;
        window.open(printUrl, '_blank');
    };

    const handleDownloadExcel = () => {
        window.location.href = route('double-entry.reports.account-statement.excel') +
            `?account_id=${accountId}&from_date=${fromDate}&to_date=${toDate}`;
    };

    const clearFilters = () => {
        setAccountId('');
        setFromDate(financialYear?.year_start_date || '');
        setToDate(financialYear?.year_end_date || '');
        setData(null);
        setSelectedAccount(null);
    };

    const totalDebit = data?.transactions.reduce((sum, t) => sum + t.debit, 0) || 0;
    const totalCredit = data?.transactions.reduce((sum, t) => sum + t.credit, 0) || 0;

    return (
        <Card className="shadow-sm">
            <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-gray-800/50">
                <div className="flex flex-col sm:flex-row sm:items-end gap-3 sm:gap-4 flex-wrap">
                    <div className="w-full sm:w-64">
                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('Account')}</label>
                        <Select value={accountId} onValueChange={setAccountId}>
                            <SelectTrigger>
                                <SelectValue placeholder={t('Select Account')} />
                            </SelectTrigger>
                            <SelectContent searchable>
                                {accounts.map(account => (
                                    <SelectItem key={account.id} value={account.id.toString()}>
                                        <span className="font-mono">{account.account_code}</span> - <span>{account.account_name}</span>
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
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
                        <Button onClick={fetchData} disabled={!accountId || loading} size="sm" className="w-full sm:w-auto">
                            {loading ? t('Loading...') : t('Generate')}
                        </Button>
                        <Button variant="outline" onClick={clearFilters} size="sm" className="w-full sm:w-auto">{t('Clear')}</Button>
                        {data && auth.user?.permissions?.includes('print-account-statement') && (
                            <AccountingReportDownloadMenu onPdf={handleDownloadPDF} onExcel={handleDownloadExcel} />
                        )}
                    </div>
                </div>
            </CardContent>

            {data ? (
                <CardContent className="p-0">
                    {selectedAccount && (
                        <div className="p-4 bg-gray-50 dark:bg-gray-800 border-b dark:border-gray-700 text-left rtl:text-right">
                            <h3 className="font-semibold text-lg">
                                <span className="font-mono whitespace-nowrap">{selectedAccount.account_code}</span>
                                <span className="mx-1.5 text-gray-400 dark:text-gray-600">-</span>
                                <span>{selectedAccount.account_name}</span>
                            </h3>
                            {fromDate && toDate && (
                                <p className="text-sm text-gray-600 dark:text-gray-400 mt-1">
                                    {t('Statement Period')}: <span dir="ltr" className="inline-block">{formatDate(fromDate)}</span> {t('to')} <span dir="ltr" className="inline-block">{formatDate(toDate)}</span>
                                </p>
                            )}
                        </div>
                    )}

                    <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800 max-h-[60vh] w-full">
                        <div className="min-w-[900px]">
                            <table className="w-full">
                                <thead className="bg-gray-100 dark:bg-gray-800 sticky top-0">
                                    <tr>
                                        <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold">{t('Date')}</th>
                                        <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold">{t('Description')}</th>
                                        <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold">{t('Reference')}</th>
                                        <th className="px-4 py-3 text-right rtl:text-left text-sm font-semibold">{t('Debit')}</th>
                                        <th className="px-4 py-3 text-right rtl:text-left text-sm font-semibold">{t('Credit')}</th>
                                        <th className="px-4 py-3 text-right rtl:text-left text-sm font-semibold">{t('Balance')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.opening_balance !== 0 && (
                                        <tr className="bg-blue-50 dark:bg-blue-900/30">
                                            <td className="px-4 py-3 text-sm font-semibold text-left rtl:text-right" colSpan={5}>
                                                {t('Opening Balance')}
                                            </td>
                                            <td className="px-4 py-3 text-sm text-right rtl:text-left font-semibold tabular-nums whitespace-nowrap">
                                                {formatCurrency(data.opening_balance)}
                                            </td>
                                        </tr>
                                    )}
                                    {data.transactions.length > 0 ? (
                                        data.transactions.map((transaction) => (
                                            <tr key={transaction.id} className="border-t dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800">
                                                <td className="px-4 py-3 text-sm text-left rtl:text-right whitespace-nowrap">
                                                    <span dir="ltr" className="inline-block">{formatDate(transaction.date)}</span>
                                                </td>
                                                <td className="px-4 py-3 text-sm text-left rtl:text-right">{transaction.description}</td>
                                                <td className="px-4 py-3 text-sm text-left rtl:text-right">{transaction.reference_type}</td>
                                                <td className="px-4 py-3 text-sm text-right rtl:text-left tabular-nums whitespace-nowrap">
                                                    {transaction.debit > 0 ? formatCurrency(transaction.debit) : '-'}
                                                </td>
                                                <td className="px-4 py-3 text-sm text-right rtl:text-left tabular-nums whitespace-nowrap">
                                                    {transaction.credit > 0 ? formatCurrency(transaction.credit) : '-'}
                                                </td>
                                                <td className="px-4 py-3 text-sm text-right rtl:text-left font-medium tabular-nums whitespace-nowrap">
                                                    {formatCurrency(transaction.balance)}
                                                </td>
                                            </tr>
                                        ))
                                    ) : (
                                        <tr>
                                            <td colSpan={6} className="px-4 py-8">
                                                <NoRecordsFound
                                                    icon={FileText}
                                                    title={t('No transactions found')}
                                                    description={t('No transactions found for the selected account and date range.')}
                                                    className="h-auto"
                                                />
                                            </td>
                                        </tr>
                                    )}
                                    {data.transactions.length > 0 && (
                                        <>
                                            <tr className="bg-gray-50 dark:bg-gray-800 border-t-2 dark:border-gray-700">
                                                <td className="px-4 py-3 text-sm font-semibold text-left rtl:text-right" colSpan={3}>
                                                    {t('Total')}
                                                </td>
                                                <td className="px-4 py-3 text-sm text-right rtl:text-left font-semibold tabular-nums whitespace-nowrap">
                                                    {formatCurrency(totalDebit)}
                                                </td>
                                                <td className="px-4 py-3 text-sm text-right rtl:text-left font-semibold tabular-nums whitespace-nowrap">
                                                    {formatCurrency(totalCredit)}
                                                </td>
                                                <td className="px-4 py-3 text-sm"></td>
                                            </tr>
                                            <tr className="bg-gray-100 dark:bg-gray-800 font-semibold sticky bottom-0">
                                                <td className="px-4 py-3 text-sm text-left rtl:text-right" colSpan={5}>
                                                    {t('Closing Balance')}
                                                </td>
                                                <td className="px-4 py-3 text-sm text-right rtl:text-left tabular-nums whitespace-nowrap">
                                                    {formatCurrency(data.closing_balance)}
                                                </td>
                                            </tr>
                                        </>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </CardContent>
            ) : (
                <CardContent className="p-0">
                    <NoRecordsFound
                        icon={FileText}
                        title={t('Account Statement')}
                        description={t('Select an account and date range to generate the statement')}
                        className="h-auto py-12"
                    />
                </CardContent>
            )}
        </Card>
    );
}
