import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Label } from '@/components/ui/label';
import { FileText, Search, Printer } from "lucide-react";
import { DatePicker } from '@/components/ui/date-picker';
import { formatDate, formatCurrency } from '@/utils/helpers';
import NoRecordsFound from '@/components/no-records-found';

interface TrialBalanceAccount {
    id: number;
    account_code: string;
    account_name: string;
    debit: number;
    credit: number;
}

interface TrialBalanceData {
    accounts: TrialBalanceAccount[];
    total_debit: number;
    total_credit: number;
    is_balanced: boolean;
    from_date: string;
    to_date: string;
}

interface TrialBalanceProps {
    trialBalance: TrialBalanceData;
    auth: {
        user: {
            permissions: string[];
        };
    };
}

export default function Index() {
    const { t } = useTranslation();
    const { trialBalance, auth } = usePage<TrialBalanceProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [fromDate, setFromDate] = useState(urlParams.get('from_date') || trialBalance.from_date);
    const [toDate, setToDate] = useState(urlParams.get('to_date') || trialBalance.to_date);

    useFlashMessages();

    const handleGenerate = () => {
        if (!fromDate || !toDate) return;
        router.get(route('double-entry.trial-balance.index'), {
            from_date: fromDate,
            to_date: toDate
        }, {
            preserveState: true,
            replace: true
        });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Double Entry')},
                {label: t('Trial Balance')}
            ]}
            pageTitle={t('Trial Balance')}
        >
            <Head title={t('Trial Balance')} />

            <div className="max-w-7xl mx-auto space-y-6">
                <Card className="shadow-lg border-0 bg-gradient-to-r rtl:bg-gradient-to-l from-white to-gray-50 dark:from-gray-900 dark:to-gray-800">
                    <CardHeader className="p-4 sm:p-6 pb-4 sm:pb-4">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div className="flex items-center gap-3 min-w-0">
                                <div className="w-10 h-10 bg-blue-50 dark:bg-blue-900/30 rounded-lg border dark:border-blue-800 flex items-center justify-center shrink-0">
                                    <FileText className="w-5 h-5 text-blue-600 dark:text-blue-400" />
                                </div>
                                <div className="min-w-0">
                                    <CardTitle className="text-xl">{t('Trial Balance')}</CardTitle>
                                    <p className="text-sm text-gray-600 dark:text-gray-400 truncate sm:whitespace-normal">
                                        <span dir="ltr" className="inline-block">
                                            {formatDate(trialBalance.from_date)} - {formatDate(trialBalance.to_date)}
                                        </span>
                                    </p>
                                </div>
                            </div>
                            <div className="flex items-center gap-3">
                                {/* <div>
                                    <Label className="text-xs">{t('From Date')}</Label>
                                    <DatePicker
                                        value={fromDate}
                                        onChange={(value) => setFromDate(value)}
                                        placeholder={t('Select from date')}
                                    />
                                </div>
                                <div>
                                    <Label className="text-xs">{t('To Date')}</Label>
                                    <DatePicker
                                        value={toDate}
                                        onChange={(value) => setToDate(value)}
                                        placeholder={t('Select to date')}
                                    />
                                </div>
                                <Button onClick={handleGenerate} disabled={!fromDate || !toDate} size="sm">
                                    <Search className="h-4 w-4 mr-2" />
                                    {t('Generate')}
                                </Button> */}
                                {auth.user?.permissions?.includes('print-trial-balance') && (
                                    <Button variant="outline" size="sm" className="w-full sm:w-auto" onClick={() => {
                                        const printUrl = route('double-entry.trial-balance.print') + `?from_date=${fromDate}&to_date=${toDate}&download=pdf`;
                                        window.open(printUrl, '_blank');
                                    }}>
                                        <Printer className="h-4 w-4 mr-2 rtl:mr-0 rtl:ml-2" />
                                        {t('Download PDF')}
                                    </Button>
                                )}
                            </div>
                        </div>
                    </CardHeader>

                    <CardContent className="p-4 sm:p-6 pt-0 sm:pt-0">
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-6">
                            <div className="text-center p-4 sm:p-6 bg-gradient-to-br rtl:bg-gradient-to-bl from-green-50 to-green-100 dark:from-green-900/30 dark:to-green-800/30 rounded-xl border border-green-200 dark:border-green-800 shadow-sm hover:shadow-md transition-shadow">
                                <h4 className="font-semibold text-green-700 dark:text-green-400 mb-2">{t('Total Debit')}</h4>
                                <p className="text-2xl sm:text-3xl font-bold text-green-900 dark:text-green-300 tabular-nums break-words">
                                    {formatCurrency(trialBalance.total_debit)}
                                </p>
                            </div>
                            <div className="text-center p-4 sm:p-6 bg-gradient-to-br rtl:bg-gradient-to-bl from-blue-50 to-blue-100 dark:from-blue-900/30 dark:to-blue-800/30 rounded-xl border border-blue-200 dark:border-blue-800 shadow-sm hover:shadow-md transition-shadow">
                                <h4 className="font-semibold text-blue-700 dark:text-blue-400 mb-2">{t('Total Credit')}</h4>
                                <p className="text-2xl sm:text-3xl font-bold text-blue-900 dark:text-blue-300 tabular-nums break-words">
                                    {formatCurrency(trialBalance.total_credit)}
                                </p>
                            </div>
                        </div>

                        {!trialBalance.is_balanced && (
                            <div className="mt-4 p-4 bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 rounded-lg flex items-center gap-2">
                                <span className="shrink-0 text-lg">⚠️</span>
                                <p className="text-red-800 dark:text-red-300 font-medium text-left rtl:text-right">
                                    {t('Warning: Trial balance is not balanced!')}
                                </p>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card className="shadow-lg border-0">
                    <CardContent className="p-4 sm:p-6 lg:p-8">
                        {trialBalance.accounts && trialBalance.accounts.length > 0 ? (
                            <div className="overflow-x-auto">
                                <div className="min-w-[640px]">
                                    <div className="space-y-1">
                                        <div className="grid grid-cols-12 gap-4 py-2 border-b-2 border-gray-300 dark:border-gray-600 font-bold">
                                            <div className="col-span-2 text-left rtl:text-right">{t('Account Code')}</div>
                                            <div className="col-span-6 text-left rtl:text-right">{t('Account Name')}</div>
                                            <div className="col-span-2 text-right rtl:text-left">{t('Debit')}</div>
                                            <div className="col-span-2 text-right rtl:text-left">{t('Credit')}</div>
                                        </div>
                                        {trialBalance.accounts.map((account) => (
                                            <div key={account.id} className="grid grid-cols-12 gap-4 py-1.5 border-b border-gray-100 dark:border-gray-700 hover:bg-gray-50/50 dark:hover:bg-gray-800/50 transition-colors">
                                                <div className="col-span-2 text-sm text-left rtl:text-right">
                                                    <span className="text-green-600 dark:text-green-400 font-mono whitespace-nowrap">{account.account_code}</span>
                                                </div>
                                                <div className="col-span-6 text-sm font-medium text-left rtl:text-right break-words">{account.account_name}</div>
                                                <div className="col-span-2 text-right rtl:text-left text-sm font-semibold tabular-nums whitespace-nowrap">
                                                    {account.debit > 0 ? formatCurrency(account.debit) : '-'}
                                                </div>
                                                <div className="col-span-2 text-right rtl:text-left text-sm font-semibold tabular-nums whitespace-nowrap">
                                                    {account.credit > 0 ? formatCurrency(account.credit) : '-'}
                                                </div>
                                            </div>
                                        ))}
                                    </div>

                                    <div className="grid grid-cols-12 gap-4 pt-3 mt-3 border-t-2 border-gray-400 dark:border-gray-600 font-bold">
                                        <div className="col-span-8 text-left rtl:text-right">{t('TOTAL')}</div>
                                        <div className="col-span-2 text-right rtl:text-left tabular-nums whitespace-nowrap">{formatCurrency(trialBalance.total_debit)}</div>
                                        <div className="col-span-2 text-right rtl:text-left tabular-nums whitespace-nowrap">{formatCurrency(trialBalance.total_credit)}</div>
                                    </div>
                                </div>
                            </div>
                        ) : (
                            <NoRecordsFound
                                icon={FileText}
                                title={t('No accounts found')}
                                description={t('No account transactions found for the selected date range.')}
                                className="h-auto py-12"
                            />
                        )}
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
