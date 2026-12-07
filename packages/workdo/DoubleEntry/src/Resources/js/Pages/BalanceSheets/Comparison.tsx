import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { FileText } from "lucide-react";
import { Button } from '@/components/ui/button';
import { AccountingReportDownloadMenu } from '@/components/accounting-report-download-menu';
import { formatDate, formatCurrency } from '@/utils/helpers';
import { balanceSheetLineName, formatBalanceSheetPeriod } from './period';

interface ComparisonProps {
    comparison: {
        id: number;
        currentPeriod: {
            id: number;
            balance_sheet_date: string;
            period_start_date?: string | null;
            financial_year: string;
            total_assets: number;
            total_liabilities: number;
            total_equity: number;
            items: Array<{
                id: number;
                section_type: string;
                sub_section: string;
                amount: number;
                label?: string | null;
                account: {
                    account_code: string;
                    account_name: string;
                } | null;
            }>;
        };
        previousPeriod: {
            id: number;
            balance_sheet_date: string;
            period_start_date?: string | null;
            financial_year: string;
            total_assets: number;
            total_liabilities: number;
            total_equity: number;
            items: Array<{
                id: number;
                section_type: string;
                sub_section: string;
                amount: number;
                label?: string | null;
                account: {
                    account_code: string;
                    account_name: string;
                } | null;
            }>;
        };
    };
}

export default function Comparison() {
    const { t } = useTranslation();
    const { comparison, auth } = usePage<ComparisonProps>().props;

    if (!comparison) {
        return (
            <AuthenticatedLayout
                breadcrumbs={[
                    {label: t('Reports')},
                    {label: t('Balance Sheets'), url: route('double-entry.balance-sheets.index')},
                    {label: t('Comparison')}
                ]}
                pageTitle={t('Balance Sheet Comparison')}
            >
                <div className="flex items-center justify-center h-64">
                    <div className="text-center">
                        <p className="text-gray-500 dark:text-gray-400">{t('Loading comparison data...')}</p>
                    </div>
                </div>
            </AuthenticatedLayout>
        );
    }

    const currentPeriod = comparison.current_period || comparison.currentPeriod;
    const previousPeriod = comparison.previous_period || comparison.previousPeriod;



    // Group items by account for comparison
    const currentItems = (currentPeriod?.items || []).reduce((acc, item) => {
        const key = item?.account?.account_code ?? (item?.label ? `~${item.label}` : null);
        if (key) {
            acc[key] = item;
        }
        return acc;
    }, {} as Record<string, any>);

    const previousItems = (previousPeriod?.items || []).reduce((acc, item) => {
        const key = item?.account?.account_code ?? (item?.label ? `~${item.label}` : null);
        if (key) {
            acc[key] = item;
        }
        return acc;
    }, {} as Record<string, any>);

    // Get all unique account codes
    const allAccountCodes = Array.from(new Set([
        ...Object.keys(currentItems),
        ...Object.keys(previousItems)
    ])).sort();

    // Calculate totals for each section
    const calculateSectionTotal = (items: any[], sectionType: string) => {
        return (items || []).filter(item => item.section_type === sectionType)
            .reduce((sum, item) => sum + (parseFloat(item.amount) || 0), 0);
    };

    const renderComparisonSection = (sectionType: string, sectionTitle: string) => {
        const sectionAccounts = allAccountCodes.filter(code => {
            const item = currentItems[code] || previousItems[code];
            return item?.section_type === sectionType;
        });

        if (sectionAccounts.length === 0) return null;

        let currentTotal = 0;
        let previousTotal = 0;

        return (
            <div className="mb-8">
                <h3 className="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4 border-b dark:border-gray-700 pb-2">
                    {sectionTitle}
                </h3>

                <div className="space-y-2">
                    {sectionAccounts.map(accountCode => {
                        const currentItem = currentItems[accountCode];
                        const previousItem = previousItems[accountCode];

                        const currentAmount = parseFloat(currentItem?.amount) || 0;
                        const previousAmount = parseFloat(previousItem?.amount) || 0;
                        const change = currentAmount - previousAmount;

                        currentTotal += currentAmount;
                        previousTotal += previousAmount;

                        return (
                            <div key={accountCode} className="grid grid-cols-5 gap-4 py-2 px-4 bg-gray-50 dark:bg-gray-800 rounded">
                                <div className="col-span-2">
                                    <span className="font-medium">
                                        {balanceSheetLineName(currentItem ?? previousItem, t)}
                                    </span>
                                    <span className="text-sm text-gray-500 dark:text-gray-400 ml-2">({accountCode})</span>
                                </div>
                                <div className="text-right">{formatCurrency(currentAmount)}</div>
                                <div className="text-right">{formatCurrency(previousAmount)}</div>
                                <div className={`text-right font-medium ${change >= 0 ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400'}`}>
                                    {change >= 0 ? '+' : ''}{formatCurrency(change)}
                                </div>
                            </div>
                        );
                    })}

                    <div className="grid grid-cols-5 gap-4 py-3 px-4 bg-blue-50 dark:bg-blue-900/30 rounded font-bold border-2 border-blue-200 dark:border-blue-800">
                        <div className="col-span-2">TOTAL {sectionTitle.toUpperCase()}</div>
                        <div className="text-right">{formatCurrency(currentTotal)}</div>
                        <div className="text-right">{formatCurrency(previousTotal)}</div>
                        <div className={`text-right ${(currentTotal - previousTotal) >= 0 ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400'}`}>
                            {(currentTotal - previousTotal) >= 0 ? '+' : ''}{formatCurrency(currentTotal - previousTotal)}
                        </div>
                    </div>
                </div>
            </div>
        );
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Reports')},
                {label: t('Balance Sheets'), url: route('double-entry.balance-sheets.index')},
                {label: t('Comparison')}
            ]}
            pageTitle={t('Balance Sheet Comparison')}
        >
            <Head title={t('Balance Sheet Comparison')} />

            <div className="max-w-6xl mx-auto space-y-6">
                {/* Header */}
                <Card>
                    <CardHeader>
                        <div className="flex items-center gap-3">
                            <div className="w-10 h-10 bg-blue-50 dark:bg-blue-900/30 rounded-lg border dark:border-blue-800 flex items-center justify-center">
                                <FileText className="w-5 h-5 text-blue-600 dark:text-blue-400" />
                            </div>
                            <div className="flex-1">
                                <CardTitle className="text-xl">{t('Balance Sheet Comparison')}</CardTitle>
                                <p className="text-sm text-gray-600 dark:text-slate-300">
                                    {(currentPeriod ? formatBalanceSheetPeriod(currentPeriod) : '')} vs {(previousPeriod ? formatBalanceSheetPeriod(previousPeriod) : '')}
                                </p>
                            </div>
                            {auth?.user?.permissions?.includes('print-balance-sheets') && (
                                <AccountingReportDownloadMenu
                                    onPdf={() => {
                                        const currentId = comparison.current_period?.id || comparison.currentPeriod?.id;
                                        const previousId = comparison.previous_period?.id || comparison.previousPeriod?.id;
                                        window.open(route('double-entry.balance-sheets.comparison.print') + `?current_id=${currentId}&previous_id=${previousId}&download=pdf`, '_blank');
                                    }}
                                    onExcel={() => {
                                        const currentId = comparison.current_period?.id || comparison.currentPeriod?.id;
                                        const previousId = comparison.previous_period?.id || comparison.previousPeriod?.id;
                                        window.location.href = route('double-entry.balance-sheets.comparison.excel') + `?current_id=${currentId}&previous_id=${previousId}`;
                                    }}
                                />
                            )}
                        </div>
                    </CardHeader>
                </Card>

                {/* Comparison Table */}
                <Card>
                    <CardContent className="p-8">
                        <div className="text-center mb-8">
                            <h2 className="text-2xl font-bold text-gray-900 dark:text-slate-100">
                                {t('COMPARATIVE BALANCE SHEET')}
                            </h2>

                        </div>

                        {/* Column Headers */}
                        <div className="grid grid-cols-5 gap-4 py-3 px-4 bg-gray-100 dark:bg-gray-800 rounded font-semibold border-b-2 border-gray-300 dark:border-gray-700 mb-4">
                            <div className="col-span-2">{t('Account')}</div>
                            <div className="text-right">{(currentPeriod ? formatBalanceSheetPeriod(currentPeriod) : '')}</div>
                            <div className="text-right">{(previousPeriod ? formatBalanceSheetPeriod(previousPeriod) : '')}</div>
                            <div className="text-right">{t('Change')}</div>
                        </div>

                        {/* Assets */}
                        {renderComparisonSection('assets', t('ASSETS'))}

                        {/* Liabilities */}
                        {renderComparisonSection('liabilities', t('LIABILITIES'))}

                        {/* Equity */}
                        {renderComparisonSection('equity', t('EQUITY'))}

                        {/* Summary */}
                        <div className="mt-8 pt-4 border-t-2 border-gray-300 dark:border-gray-700">
                            <div className="grid grid-cols-5 gap-4 py-3 px-4 bg-gray-200 dark:bg-gray-800 rounded font-bold text-lg border-2 border-gray-400 dark:border-gray-700">
                                <div className="col-span-2">TOTAL ASSETS</div>
                                <div className="text-right">{formatCurrency(calculateSectionTotal(currentPeriod?.items, 'assets'))}</div>
                                <div className="text-right">{formatCurrency(calculateSectionTotal(previousPeriod?.items, 'assets'))}</div>
                                <div className="text-right">
                                    {formatCurrency(calculateSectionTotal(currentPeriod?.items, 'assets') - calculateSectionTotal(previousPeriod?.items, 'assets'))}
                                </div>
                            </div>
                            <div className="grid grid-cols-5 gap-4 py-3 px-4 bg-gray-100 dark:bg-gray-800/50 rounded font-bold text-lg border-2 border-gray-300 dark:border-gray-700 mt-2">
                                <div className="col-span-2">TOTAL LIABILITIES AND EQUITY</div>
                                <div className="text-right">{formatCurrency(
                                    calculateSectionTotal(currentPeriod?.items, 'liabilities') + calculateSectionTotal(currentPeriod?.items, 'equity')
                                )}</div>
                                <div className="text-right">{formatCurrency(
                                    calculateSectionTotal(previousPeriod?.items, 'liabilities') + calculateSectionTotal(previousPeriod?.items, 'equity')
                                )}</div>
                                <div className="text-right">
                                    {formatCurrency(
                                        (calculateSectionTotal(currentPeriod?.items, 'liabilities') + calculateSectionTotal(currentPeriod?.items, 'equity')) -
                                        (calculateSectionTotal(previousPeriod?.items, 'liabilities') + calculateSectionTotal(previousPeriod?.items, 'equity'))
                                    )}
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
