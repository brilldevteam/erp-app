import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { ArrowLeft, TrendingUp, TrendingDown, Calendar } from "lucide-react";
import { formatCurrency, formatDate } from '@/utils/helpers';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";

interface ChartOfAccount {
    id: number;
    account_code: string;
    account_name: string;
    level: number;
    normal_balance: string;
    opening_balance: number;
    current_balance: number;
    is_active: boolean;
    description?: string;
    account_type?: { name: string };
    parent_account?: { account_name: string };
}

interface JournalEntry {
    id: number;
    journal_number: string;
    journal_date: string;
    description: string;
    entry_type: string;
}

interface JournalEntryItem {
    id: number;
    description: string;
    debit_amount: number;
    credit_amount: number;
    created_at: string;
    journal_entry: JournalEntry;
}

interface PaginatedHistory {
    data: JournalEntryItem[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

interface ShowProps {
    chartofaccount: ChartOfAccount;
    history: PaginatedHistory;
    calculatedBalance: number;
    totalDebits: number;
    totalCredits: number;
}

export default function Show() {
    const { t } = useTranslation();
    const { chartofaccount, history, calculatedBalance, totalDebits, totalCredits } = usePage<ShowProps>().props;

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Accounting'), url: route('account.index') },
                { label: t('Chart Of Accounts'), url: route('account.chart-of-accounts.index') },
                { label: t('View') }
            ]}
            pageTitle={t('View Chart Of Account')}
            pageActions={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('account.chart-of-accounts.index'))}
                >
                    <ArrowLeft className="h-3.5 w-3.5" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={t('View Chart Of Account')} />

            {/* Top Section */}
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">

                {/* Account Details */}
                <div className="lg:col-span-2">
                    <Card>
                        <CardHeader className="pb-3 border-b">
                            <div className="flex items-center justify-between">
                                <div className="flex items-center gap-3">
                                    <div>
                                        <CardTitle className="text-base font-semibold">{chartofaccount.account_name}</CardTitle>
                                        <p className="text-sm text-gray-500 mt-0.5">#{chartofaccount.account_code}</p>
                                    </div>
                                </div>
                                <span className={`px-2 py-1 rounded-full text-sm ${
                                    chartofaccount.is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'
                                }`}>
                                    {chartofaccount.is_active ? t('Active') : t('Inactive')}
                                </span>
                            </div>
                        </CardHeader>
                        <CardContent className="pt-4">
                            <div className="grid grid-cols-2 gap-x-6 gap-y-4">
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">{t('Account Type')}</p>
                                    <p className="text-sm font-medium text-gray-900">{chartofaccount.account_type?.name || '-'}</p>
                                </div>
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">{t('Parent Account')}</p>
                                    <p className="text-sm font-medium text-gray-900">{chartofaccount.parent_account?.account_name || '-'}</p>
                                </div>
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">{t('Normal Balance')}</p>
                                    <span className={`px-2 py-1 rounded-full text-sm ${
                                        chartofaccount.normal_balance === 'debit'
                                            ? 'bg-red-100 text-red-700'
                                            : 'bg-green-100 text-green-700'
                                    }`}>
                                        {chartofaccount.normal_balance === 'debit' ? t('Debit') : t('Credit')}
                                    </span>
                                </div>
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">{t('Level')}</p>
                                    <p className="text-sm font-medium text-gray-900">{t('Level')} {chartofaccount.level}</p>
                                </div>
                            </div>
                            {chartofaccount.description && (
                                <div className="mt-4 pt-4 border-t">
                                    <p className="text-xs text-gray-500 mb-1">{t('Description')}</p>
                                    <p className="text-sm text-gray-700">{chartofaccount.description}</p>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* Balance Cards */}
                <div className="space-y-4">
                    <Card>
                        <CardContent className="p-4">
                            <div className="flex items-center justify-between">
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">{t('Opening Balance')}</p>
                                    <p className="text-xl font-bold text-gray-900">
                                        {formatCurrency(chartofaccount.opening_balance || 0)}
                                    </p>
                                </div>
                                <div className="p-2 bg-blue-100 rounded-full">
                                    <TrendingUp className="h-5 w-5 text-blue-600" />
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-4">
                            <div className="flex items-center justify-between">
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">{t('Current Balance')}</p>
                                    <p className={`text-xl font-bold ${chartofaccount.current_balance >= 0 ? 'text-green-600' : 'text-red-600'}`}>
                                        {formatCurrency(chartofaccount.current_balance || 0)}
                                    </p>
                                </div>
                                <div className={`p-2 rounded-full ${chartofaccount.current_balance >= 0 ? 'bg-green-100' : 'bg-red-100'}`}>
                                    {chartofaccount.current_balance >= 0
                                        ? <TrendingUp className="h-5 w-5 text-green-600" />
                                        : <TrendingDown className="h-5 w-5 text-red-600" />
                                    }
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-4">
                            <div className="flex items-center justify-between">
                                <div>
                                    <p className="text-xs text-gray-500 mb-1">{t('Calculated Balance')}</p>
                                    <p className={`text-xl font-bold ${calculatedBalance >= 0 ? 'text-blue-600' : 'text-orange-600'}`}>
                                        {formatCurrency(calculatedBalance || 0)}
                                    </p>
                                    <p className="text-xs text-gray-400 mt-1">
                                        DR: {formatCurrency(totalDebits)} &nbsp;|&nbsp; CR: {formatCurrency(totalCredits)}
                                    </p>
                                </div>
                                <div className={`p-2 rounded-full ${calculatedBalance >= 0 ? 'bg-blue-100' : 'bg-orange-100'}`}>
                                    {calculatedBalance >= 0
                                        ? <TrendingUp className="h-5 w-5 text-blue-600" />
                                        : <TrendingDown className="h-5 w-5 text-orange-600" />
                                    }
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>

            {/* Transaction History */}
            <Card>
                <CardHeader className="pb-3 border-b">
                    <div className="flex items-center gap-2">
                        <Calendar className="h-4 w-4 text-black-500" />
                        <CardTitle className="text-base font-semibold">{t('Transaction History')}</CardTitle>
                        {history?.data?.length > 0 && (
                            <span className="ml-auto text-xs text-gray-500">{history.total} {t('records')}</span>
                        )}
                    </div>
                </CardHeader>
                <CardContent className="p-0">
                    {history?.data?.length > 0 ? (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow className="bg-gray-50">
                                        <TableHead className="font-semibold text-xs">{t('Journal Number')}</TableHead>
                                        <TableHead className="font-semibold text-xs">{t('Date')}</TableHead>
                                        <TableHead className="font-semibold text-xs">{t('Description')}</TableHead>
                                        <TableHead className="text-right font-semibold text-xs">{t('Debit')}</TableHead>
                                        <TableHead className="text-right font-semibold text-xs">{t('Credit')}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {history.data.map((item) => (
                                        <TableRow key={item.id} className="hover:bg-gray-50">
                                            <TableCell>
                                                <span className="text-sm text-gray-600">{item.journal_entry.journal_number}</span>
                                            </TableCell>
                                            <TableCell className="text-sm text-gray-600">{formatDate(item.journal_entry.journal_date)}</TableCell>
                                            <TableCell className="text-sm text-gray-700 max-w-xs truncate">{item.description || '-'}</TableCell>
                                            <TableCell className="text-right text-sm">
                                                {item.debit_amount > 0
                                                    ? <span className="text-red-600 font-medium">{formatCurrency(item.debit_amount)}</span>
                                                    : <span className="text-gray-400">-</span>
                                                }
                                            </TableCell>
                                            <TableCell className="text-right text-sm">
                                                {item.credit_amount > 0
                                                    ? <span className="text-green-600 font-medium">{formatCurrency(item.credit_amount)}</span>
                                                    : <span className="text-gray-400">-</span>
                                                }
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    ) : (
                        <div className="text-center py-12">
                            <Calendar className="h-10 w-10 text-gray-300 mx-auto mb-3" />
                            <p className="text-sm font-medium text-gray-500">{t('No transaction history found')}</p>
                            <p className="text-xs text-gray-400 mt-1">{t('Transactions will appear here once journal entries are posted')}</p>
                        </div>
                    )}
                </CardContent>
            </Card>
        </AuthenticatedLayout>
    );
}
