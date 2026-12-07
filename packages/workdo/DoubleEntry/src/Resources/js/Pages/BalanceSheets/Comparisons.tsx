import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from '@/components/ui/button';
import { GitCompare, Eye, Calendar, ArrowLeft } from "lucide-react";
import { Pagination } from "@/components/ui/pagination";
import NoRecordsFound from '@/components/no-records-found';
import { formatDate } from '@/utils/helpers';
import { formatBalanceSheetPeriod } from './period';

interface ComparisonsProps {
    comparisons: {
        data: Array<{
            id: number;
            comparison_date: string;
            current_period: {
                id: number;
                balance_sheet_date: string;
                period_start_date?: string | null;
                financial_year: string;
            };
            previous_period: {
                id: number;
                balance_sheet_date: string;
                period_start_date?: string | null;
                financial_year: string;
            };
        }>;
        links: any[];
        meta: any;
    };
}

export default function Comparisons() {
    const { t } = useTranslation();
    const { comparisons } = usePage<ComparisonsProps>().props;

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Reports')},
                {label: t('Balance Sheets'), url: route('double-entry.balance-sheets.index')},
                {label: t('Comparisons')}
            ]}
            pageTitle={t('Balance Sheet Comparisons')}
            pageActions={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('double-entry.balance-sheets.index'))}
                >
                    <ArrowLeft className="h-3.5 w-3.5" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={t('Balance Sheet Comparisons')} />

            <Card className="shadow-sm pt-5">
                <CardContent>
                    {comparisons.data.length > 0 ? (
                        <div className="space-y-4">
                            {comparisons.data.map((comparison) => (
                                <div key={comparison.id} className="flex items-center justify-between p-4 bg-gray-50 dark:bg-gray-800 rounded-lg border dark:border-gray-700">
                                    <div className="flex items-center gap-4">
                                        <div className="w-10 h-10 bg-blue-50 dark:bg-blue-900/30 rounded-lg border dark:border-blue-800 flex items-center justify-center">
                                            <GitCompare className="w-5 h-5 text-blue-600 dark:text-blue-400" />
                                        </div>
                                        <div>
                                            <h3 className="font-medium">
                                                {formatBalanceSheetPeriod(comparison.current_period)} vs {formatBalanceSheetPeriod(comparison.previous_period)}
                                            </h3>
                                            <p className="text-sm text-gray-600 dark:text-gray-400 flex items-center gap-1">
                                                <Calendar className="h-3 w-3" />
                                                {t('Compared on')} {formatDate(comparison.comparison_date)}
                                            </p>
                                        </div>
                                    </div>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => router.get(route('double-entry.balance-sheets.comparison', comparison.id))}
                                    >
                                        <Eye className="h-4 w-4 mr-1" />
                                        {t('View')}
                                    </Button>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <NoRecordsFound
                            icon={GitCompare}
                            title={t('No Comparisons found')}
                            description={t('Start comparing balance sheets to see them here.')}
                            className="h-auto"
                        />
                    )}
                </CardContent>

                {comparisons.data.length > 0 && (
                    <CardContent className="px-4 py-2 border-t bg-gray-50/30 dark:bg-gray-800/30">
                        <Pagination
                            data={comparisons}
                            routeName="double-entry.balance-sheets.comparisons"
                        />
                    </CardContent>
                )}
            </Card>
        </AuthenticatedLayout>
    );
}
