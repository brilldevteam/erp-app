import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { DatePicker } from '@/components/ui/date-picker';
import { AccountingReportDownloadMenu } from '@/components/accounting-report-download-menu';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { RegisterReport, RegisterTable, LedgerCheck } from './RegisterTable';

export default function Index() {
    const { t } = useTranslation();
    const { report } = usePage<{ report: RegisterReport }>().props;
    const [asAt, setAsAt] = useState(report.as_at);
    useFlashMessages();

    const apply = () => router.get(route('assets.fixed-asset-register.index'), { as_at: asAt }, { preserveState: true });

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Reports') },
                { label: t('Fixed Asset Register') },
            ]}
            pageTitle={t('Fixed Asset Register')}
        >
            <Head title={t('Fixed Asset Register')} />

            <Card className="shadow-sm">
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-gray-800/50">
                    <div className="flex flex-col sm:flex-row sm:items-end gap-3 sm:gap-4 flex-wrap">
                        <div className="w-full sm:w-48">
                            <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{t('As at')}</label>
                            <DatePicker value={asAt} onChange={setAsAt} placeholder={t('Select date')} />
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Button size="sm" onClick={apply} disabled={!asAt}>{t('Generate')}</Button>
                            <AccountingReportDownloadMenu
                                onPdf={() => window.open(route('assets.fixed-asset-register.print') + `?as_at=${report.as_at}&download=pdf`, '_blank')}
                                onExcel={() => { window.location.href = route('assets.fixed-asset-register.excel') + `?as_at=${report.as_at}`; }}
                            />
                        </div>
                    </div>
                </CardContent>

                <CardContent className="p-4 grid grid-cols-2 md:grid-cols-4 gap-3">
                    <Summary label={t('Assets')} value={String(report.totals.count)} />
                    <Summary label={t('Cost')} value={formatCurrency(report.totals.cost)} />
                    <Summary label={t('Accumulated Depreciation')} value={formatCurrency(report.totals.accumulated_depreciation)} />
                    <Summary label={t('Net Book Value')} value={formatCurrency(report.totals.net_book_value)} />
                </CardContent>

                <CardContent className="p-0">
                    <p className="px-4 pb-2 text-sm text-gray-600 dark:text-gray-400">
                        {t('As at')} {formatDate(report.as_at)}.{' '}
                        {t('Depreciation is counted at each month end from the saved depreciation record. Assets bought after this date are not shown.')}
                        {report.totals.without_depreciation > 0 && (
                            <> {t(':count assets have no depreciation set up and are shown at full cost.').replace(':count', String(report.totals.without_depreciation))}</>
                        )}
                    </p>
                    <RegisterTable report={report} />
                </CardContent>

                {report.ledger && (
                    <CardContent className="p-4 border-t">
                        <LedgerCheck report={report} />
                    </CardContent>
                )}
            </Card>
        </AuthenticatedLayout>
    );
}

function Summary({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-lg border p-3 dark:border-gray-700">
            <p className="text-xs text-gray-500 dark:text-gray-400">{label}</p>
            <p className="text-lg font-semibold tabular-nums">{value}</p>
        </div>
    );
}
