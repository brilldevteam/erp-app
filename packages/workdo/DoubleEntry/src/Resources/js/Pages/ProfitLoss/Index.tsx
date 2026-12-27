import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Label } from '@/components/ui/label';
import { FileText, Search } from "lucide-react";
import { AccountingReportDownloadMenu } from '@/components/accounting-report-download-menu';
import { DatePicker } from '@/components/ui/date-picker';
import { formatDate, formatCurrency } from '@/utils/helpers';
import { AccountTransactionsLink } from '@/components/account-transactions-link';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

interface Account {
    id: number;
    account_code: string;
    account_name: string;
    balance: number;
}

interface ProfitLossData {
    revenue: Account[];
    expenses: Account[];
    total_revenue: number;
    total_expenses: number;
    net_profit: number;
    notes?: string[];
    from_date: string;
    to_date: string;
    diagnostics?: {
        income_statement_accounts: number;
        posted_journals: number;
        has_accounts: boolean;
        has_period_journals: boolean;
    };
}

interface ProfitLossProps {
    profitLoss: ProfitLossData;
    costCentres: { id: number; code: string; name: string; is_active: boolean }[];
    auth: {
        user: {
            permissions: string[];
        };
    };
}

export default function Index() {
    const { t } = useTranslation();
    const { profitLoss, auth, costCentres } = usePage<ProfitLossProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [fromDate, setFromDate] = useState(urlParams.get('from_date') || profitLoss.from_date);
    const [toDate, setToDate] = useState(urlParams.get('to_date') || profitLoss.to_date);
    const [costCentre, setCostCentre] = useState(urlParams.get('cost_centre') || 'all');

    useFlashMessages();

    const handleGenerate = () => {
        if (!fromDate || !toDate) return;
        router.get(route('double-entry.profit-loss.index'), {
            from_date: fromDate,
            to_date: toDate,
            ...(costCentre === 'all' ? {} : { cost_centre: costCentre })
        }, {
            preserveState: true,
            replace: true
        });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Reports')},
                {label: t('Profit & Loss')}
            ]}
            pageTitle={t('Profit & Loss Statement')}
        >
            <Head title={t('Profit & Loss')} />

            <div className="max-w-7xl mx-auto space-y-6">
                {profitLoss.notes?.map((note, index) => <p key={index} className="text-xs text-muted-foreground">{t(note)}</p>)}
                <Card className="shadow-lg border-0 bg-gradient-to-r rtl:bg-gradient-to-l from-white to-gray-50 dark:from-gray-900 dark:to-gray-800">
                    <CardHeader className="p-4 sm:p-6 pb-4 sm:pb-4">
                        <div className="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
                            <div className="flex items-center gap-3 min-w-0">
                                <div className="w-10 h-10 bg-blue-50 dark:bg-blue-900/30 rounded-lg border dark:border-blue-800 flex items-center justify-center shrink-0">
                                    <FileText className="w-5 h-5 text-blue-600 dark:text-blue-400" />
                                </div>
                                <div className="min-w-0">
                                    <CardTitle className="text-xl">{t('Profit & Loss Statement')}</CardTitle>
                                    <p className="text-sm text-gray-600 dark:text-gray-400 truncate sm:whitespace-normal">
                                        <span dir="ltr" className="inline-block">
                                            {formatDate(profitLoss.from_date)} - {formatDate(profitLoss.to_date)}
                                        </span>
                                    </p>
                                </div>
                            </div>
                            <div className="flex flex-col sm:flex-row sm:items-end gap-3 flex-wrap">
                                <div className="w-full sm:w-auto">
                                    <Label className="text-xs text-left rtl:text-right block mb-1 dark:text-gray-300">{t('From Date')}</Label>
                                    <DatePicker
                                        value={fromDate}
                                        onChange={(value) => setFromDate(value)}
                                        placeholder={t('Select from date')}
                                        className="w-full sm:w-44"
                                    />
                                </div>
                                <div className="w-full sm:w-auto">
                                    <Label className="text-xs text-left rtl:text-right block mb-1 dark:text-gray-300">{t('To Date')}</Label>
                                    <DatePicker
                                        value={toDate}
                                        onChange={(value) => setToDate(value)}
                                        placeholder={t('Select to date')}
                                        className="w-full sm:w-44"
                                    />
                                </div>
                                <div className="w-full sm:w-52">
                                    <Label className="text-xs block mb-1">{t('Cost Centre')}</Label>
                                    <Select value={costCentre} onValueChange={setCostCentre}>
                                        <SelectTrigger><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">{t('All')}</SelectItem>
                                            <SelectItem value="none">{t('Not assigned')}</SelectItem>
                                            {costCentres.map((centre) => <SelectItem key={centre.id} value={String(centre.id)}>{centre.code} - {centre.name}{centre.is_active ? '' : ` (${t('Inactive')})`}</SelectItem>)}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="flex items-center gap-2 w-full sm:w-auto">
                                    <Button onClick={handleGenerate} disabled={!fromDate || !toDate} size="sm" className="w-full sm:w-auto">
                                        <Search className="h-4 w-4 mr-2 rtl:mr-0 rtl:ml-2 shrink-0" />
                                        {t('Generate')}
                                    </Button>
                                    {auth.user?.permissions?.includes('print-profit-loss') && (
                                    <AccountingReportDownloadMenu
                                        onPdf={() => window.open(route('double-entry.profit-loss.print') + `?from_date=${fromDate}&to_date=${toDate}&download=pdf${costCentre === 'all' ? '' : `&cost_centre=${costCentre}`}`, '_blank')}
                                        onExcel={() => { window.location.href = route('double-entry.profit-loss.excel') + `?from_date=${fromDate}&to_date=${toDate}${costCentre === 'all' ? '' : `&cost_centre=${costCentre}`}`; }}
                                    />
                                    )}
                                </div>
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent className="p-4 sm:p-6 pt-0 sm:pt-0">
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-6">
                            <div className="text-center p-4 sm:p-6 bg-gradient-to-br rtl:bg-gradient-to-bl from-green-50 to-green-100 dark:from-green-900/30 dark:to-green-800/30 rounded-xl border border-green-200 dark:border-green-800 shadow-sm hover:shadow-md transition-shadow">
                                <h4 className="font-semibold text-green-700 dark:text-green-400 mb-2">{t('Total Revenue')}</h4>
                                <p className="text-2xl sm:text-3xl font-bold text-green-900 dark:text-green-300 tabular-nums break-words">
                                    {formatCurrency(profitLoss.total_revenue)}
                                </p>
                            </div>
                            <div className="text-center p-4 sm:p-6 bg-gradient-to-br rtl:bg-gradient-to-bl from-red-50 to-red-100 dark:from-red-900/30 dark:to-red-800/30 rounded-xl border border-red-200 dark:border-red-800 shadow-sm hover:shadow-md transition-shadow">
                                <h4 className="font-semibold text-red-700 dark:text-red-400 mb-2">{t('Total Expenses')}</h4>
                                <p className="text-2xl sm:text-3xl font-bold text-red-900 dark:text-red-300 tabular-nums break-words">
                                    {formatCurrency(profitLoss.total_expenses)}
                                </p>
                            </div>
                            <div className={`text-center p-4 sm:p-6 rounded-xl border shadow-sm hover:shadow-md transition-shadow ${
                                profitLoss.net_profit >= 0
                                    ? 'bg-gradient-to-br rtl:bg-gradient-to-bl from-blue-50 to-blue-100 dark:from-blue-900/30 dark:to-blue-800/30 border-blue-200 dark:border-blue-800'
                                    : 'bg-gradient-to-br rtl:bg-gradient-to-bl from-orange-50 to-orange-100 dark:from-orange-900/30 dark:to-orange-800/30 border-orange-200 dark:border-orange-800'
                            }`}>
                                <h4 className={`font-semibold mb-2 ${profitLoss.net_profit >= 0 ? 'text-blue-700 dark:text-blue-400' : 'text-orange-700 dark:text-orange-400'}`}>
                                    {profitLoss.net_profit >= 0 ? t('Net Profit') : t('Net Loss')}
                                </h4>
                                <p className={`text-2xl sm:text-3xl font-bold tabular-nums break-words ${profitLoss.net_profit >= 0 ? 'text-blue-900 dark:text-blue-300' : 'text-orange-900 dark:text-orange-300'}`}>
                                    {formatCurrency(Math.abs(profitLoss.net_profit))}
                                </p>
                            </div>
                        </div>

                        {profitLoss.diagnostics && (!profitLoss.diagnostics.has_accounts || !profitLoss.diagnostics.has_period_journals) && (
                            <div className="mt-4 p-4 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60 rounded-lg text-sm text-amber-900 dark:text-amber-300">
                                {!profitLoss.diagnostics.has_accounts
                                    ? t('No active revenue or expense accounts found for this company.')
                                    : t('No posted revenue or expense journal entries found for the selected date range. Post transactions or run the accounting repair command to rebuild missing journal entries.')}
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card className="shadow-lg border-0">
                    <CardContent className="p-4 sm:p-6 lg:p-8">
                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 lg:gap-8">
                            <div>
                                <h3 className="text-lg font-bold text-gray-800 dark:text-gray-200 mb-3 text-left rtl:text-right">{t('Revenue')}</h3>
                                <div className="space-y-1">
                                    {profitLoss.revenue.length > 0 ? (
                                        profitLoss.revenue.map((account) => (
                                            <div key={account.id} className="flex justify-between items-center py-1.5 border-b border-gray-100 dark:border-gray-700 gap-3 hover:bg-gray-50/50 dark:hover:bg-gray-800/50 transition-colors">
                                                <p className="font-medium text-sm min-w-0 break-words text-left rtl:text-right">
                                                    <span className="text-green-600 dark:text-green-400 font-mono whitespace-nowrap">{account.account_code}</span>
                                                    <span className="mx-1.5 text-gray-400 dark:text-gray-600">-</span>
                                                    <AccountTransactionsLink accountId={account.id} fromDate={profitLoss.from_date} toDate={profitLoss.to_date} className="text-blue-700 dark:text-blue-300">
                                                        {account.account_name}
                                                    </AccountTransactionsLink>
                                                </p>
                                                <p className="font-semibold tabular-nums text-sm whitespace-nowrap shrink-0 text-right rtl:text-left">{formatCurrency(account.balance)}</p>
                                            </div>
                                        ))
                                    ) : (
                                        <p className="text-center text-muted-foreground py-4">{t('No revenue accounts')}</p>
                                    )}
                                </div>
                            </div>

                            <div>
                                <h3 className="text-lg font-bold text-gray-800 dark:text-gray-200 mb-3 text-left rtl:text-right">{t('Expenses')}</h3>
                                <div className="space-y-1">
                                    {profitLoss.expenses.length > 0 ? (
                                        profitLoss.expenses.map((account) => (
                                            <div key={account.id} className="flex justify-between items-center py-1.5 border-b border-gray-100 dark:border-gray-700 gap-3 hover:bg-gray-50/50 dark:hover:bg-gray-800/50 transition-colors">
                                                <p className="font-medium text-sm min-w-0 break-words text-left rtl:text-right">
                                                    <span className="text-green-600 dark:text-green-400 font-mono whitespace-nowrap">{account.account_code}</span>
                                                    <span className="mx-1.5 text-gray-400 dark:text-gray-600">-</span>
                                                    <AccountTransactionsLink accountId={account.id} fromDate={profitLoss.from_date} toDate={profitLoss.to_date} className="text-blue-700 dark:text-blue-300">
                                                        {account.account_name}
                                                    </AccountTransactionsLink>
                                                </p>
                                                <p className="font-semibold tabular-nums text-sm whitespace-nowrap shrink-0 text-right rtl:text-left">{formatCurrency(account.balance)}</p>
                                            </div>
                                        ))
                                    ) : (
                                        <p className="text-center text-muted-foreground py-4">{t('No expense accounts')}</p>
                                    )}
                                </div>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 lg:gap-8 mt-3">
                            <div className="flex justify-between items-center pt-3 border-t-2 border-gray-300 dark:border-gray-600 gap-3">
                                <p className="font-bold text-left rtl:text-right">{t('Total Revenue')}</p>
                                <p className="font-bold tabular-nums whitespace-nowrap shrink-0 text-right rtl:text-left">{formatCurrency(profitLoss.total_revenue)}</p>
                            </div>
                            <div className="flex justify-between items-center pt-3 border-t-2 border-gray-300 dark:border-gray-600 gap-3">
                                <p className="font-bold text-left rtl:text-right">{t('Total Expenses')}</p>
                                <p className="font-bold tabular-nums whitespace-nowrap shrink-0 text-right rtl:text-left">{formatCurrency(profitLoss.total_expenses)}</p>
                            </div>
                        </div>

                        <div className="mt-8 pt-6 border-t-2 border-gray-400 dark:border-gray-600">
                            <div className="flex justify-between items-center gap-3">
                                <h3 className="text-base font-bold text-gray-900 dark:text-gray-100 text-left rtl:text-right">
                                    {profitLoss.net_profit >= 0 ? t('Net Profit') : t('Net Loss')}
                                </h3>
                                <p className={`text-base font-bold tabular-nums whitespace-nowrap shrink-0 text-right rtl:text-left ${profitLoss.net_profit >= 0 ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400'}`}>
                                    {formatCurrency(Math.abs(profitLoss.net_profit))}
                                </p>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
