import { useEffect, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import html2pdf from 'html2pdf.js';
import { formatCurrency, formatDate, getCompanySetting } from '@/utils/helpers';

interface ExpenseItem {
    account_code: string;
    account_name: string;
    amount: number;
    breakdown?: Record<string, number>;
}

interface ExpenseReportData {
    expenses: ExpenseItem[];
    total_expenses: number;
    cost_centres?: Record<string, string>;
    split_by_cost_centre?: boolean;
    notes?: string[];
}

interface PrintProps {
    data: ExpenseReportData;
    filters: {
        from_date: string;
        to_date: string;
    };
}

export default function Print() {
    const { t } = useTranslation();
    const { data, filters } = usePage<PrintProps>().props;
    const [isDownloading, setIsDownloading] = useState(false);

    const getPercentage = (amount: number) => {
        if (data.total_expenses === 0) return 0;
        return ((amount / data.total_expenses) * 100).toFixed(1);
    };

    useEffect(() => {
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('download') === 'pdf') {
            downloadPDF();
        }
    }, []);

    const downloadPDF = async () => {
        setIsDownloading(true);

        const printContent = document.querySelector('.report-container');
        if (printContent) {
            const opt = {
                margin: 0.25,
                filename: `ER-${String(filters.from_date || '').slice(0, 10)}-to-${String(filters.to_date || '').slice(0, 10)}.pdf`,
                image: { type: 'jpeg' as const, quality: 0.98 },
                html2canvas: { scale: 2 },
                jsPDF: { unit: 'in', format: 'a4', orientation: 'portrait' as const }
            };

            try {
                await html2pdf().set(opt).from(printContent as HTMLElement).save();
                setTimeout(() => window.close(), 1000);
            } catch (error) {
                console.error('PDF generation failed:', error);
            }
        }

        setIsDownloading(false);
    };

    return (
        <div className="min-h-screen bg-white dark:bg-card">
            <Head title={t('Expense Report')} />

            {isDownloading && (
                <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
                    <div className="bg-white dark:bg-card p-6 rounded-lg shadow-lg">
                        <div className="flex items-center space-x-3">
                            <div className="animate-spin rounded-full h-6 w-6 border-b-2 border-blue-600"></div>
                            <p className="text-lg font-semibold text-gray-700 dark:text-slate-300">{t('Generating PDF...')}</p>
                        </div>
                    </div>
                </div>
            )}

            <div className="report-container bg-white dark:bg-card max-w-5xl mx-auto p-8">
                <div className="border-b-2 border-gray-800 pb-6 mb-8">
                    <div className="flex justify-between items-start">
                        <div>
                            <h1 className="text-3xl font-bold text-gray-900 dark:text-slate-100 mb-2">{getCompanySetting('company_name') || 'YOUR COMPANY'}</h1>
                            <div className="text-sm text-gray-600 dark:text-slate-300 space-y-0.5">
                                {getCompanySetting('company_address') && <p>{getCompanySetting('company_address')}</p>}
                                {(getCompanySetting('company_city') || getCompanySetting('company_state') || getCompanySetting('company_zipcode')) && (
                                    <p>
                                        {getCompanySetting('company_city')}{getCompanySetting('company_state') && `, ${getCompanySetting('company_state')}`} {getCompanySetting('company_zipcode')}
                                    </p>
                                )}
                                {getCompanySetting('company_country') && <p>{getCompanySetting('company_country')}</p>}
                            </div>
                        </div>
                        <div className="text-right">
                            <h2 className="text-2xl font-bold text-gray-900 dark:text-slate-100 mb-3">{t('EXPENSE REPORT')}</h2>
                            <p className="text-sm text-gray-600 dark:text-slate-300">{formatDate(filters.from_date)} {t('to')} {formatDate(filters.to_date)}</p>
                        </div>
                    </div>
                </div>

                <table className="w-full border-collapse">
                    <thead>
                        <tr className="border-b-2 border-black">
                            <th className="text-left py-2 px-3 text-sm font-semibold w-16">{t('Rank')}</th>
                            <th className="text-left py-2 px-3 text-sm font-semibold w-24">{t('Account Code')}</th>
                            <th className="text-left py-2 px-3 text-sm font-semibold">{t('Expense Category')}</th>
                            <th className="text-right py-2 px-3 text-sm font-semibold w-32">{t('Amount')}</th>
                            {data.split_by_cost_centre && Object.keys(data.cost_centres || {}).length > 8 && <th className="text-left py-2 px-3 text-sm">{t('Cost Centre')}</th>}
                            {data.split_by_cost_centre && Object.keys(data.cost_centres || {}).length <= 8 && Object.entries(data.cost_centres || {}).map(([key, label]) =>
                                <th key={key} className="text-right py-2 px-3 text-xs">{label}</th>)}
                            {data.split_by_cost_centre && Object.keys(data.cost_centres || {}).length <= 8 && <th className="text-right py-2 px-3 text-xs">{t('Not assigned')}</th>}
                            <th className="text-right py-2 px-3 text-sm font-semibold w-24">{t('% of Total')}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.expenses.map((expense, idx) => (
                            <tr key={idx} className="border-b border-gray-200 dark:border-white/10 page-break-inside-avoid">
                                <td className="py-2 px-3 text-sm font-medium">{idx + 1}</td>
                                <td className="py-2 px-3 text-sm">{expense.account_code}</td>
                                <td className="py-2 px-3 text-sm break-words">{expense.account_name}</td>
                                <td className="py-2 px-3 text-sm text-right font-semibold tabular-nums">
                                    {formatCurrency(expense.amount)}
                                </td>
                                {data.split_by_cost_centre && Object.keys(data.cost_centres || {}).length > 8 && <td className="py-2 px-3 text-xs">
                                    {[...Object.entries(data.cost_centres || {}), ['none', t('Not assigned')]].map(([key, label]) =>
                                        <div key={key}>{label}: {formatCurrency(expense.breakdown?.[key] || 0)}</div>)}
                                </td>}
                                {data.split_by_cost_centre && Object.keys(data.cost_centres || {}).length <= 8 && Object.keys(data.cost_centres || {}).map((key) =>
                                    <td key={key} className="py-2 px-3 text-xs text-right">{formatCurrency(expense.breakdown?.[key] || 0)}</td>)}
                                {data.split_by_cost_centre && Object.keys(data.cost_centres || {}).length <= 8 && <td className="py-2 px-3 text-xs text-right">{formatCurrency(expense.breakdown?.none || 0)}</td>}
                                <td className="py-2 px-3 text-sm text-right tabular-nums">
                                    {getPercentage(expense.amount)}%
                                </td>
                            </tr>
                        ))}
                        <tr className="border-t-2 border-black">
                            <td colSpan={3} className="py-3 px-3 text-sm font-bold">{t('Total Expenses')}</td>
                            <td className="py-3 px-3 text-sm text-right font-bold tabular-nums">{formatCurrency(data.total_expenses)}</td>
                            {data.split_by_cost_centre && <td colSpan={Object.keys(data.cost_centres || {}).length > 8 ? 1 : Object.keys(data.cost_centres || {}).length + 1} />}
                            <td className="py-3 px-3 text-sm text-right font-bold tabular-nums">100%</td>
                        </tr>
                    </tbody>
                </table>
                {data.notes?.map((note, index) => <p key={index} className="mt-2 text-xs">{note}</p>)}

                <div className="mt-8 pt-4 border-t text-center text-xs text-gray-600 dark:text-slate-300">
                    <p>{t('Generated on')} {formatDate(new Date().toISOString())}</p>
                </div>
            </div>

            <style>{`
                body {
                    -webkit-print-color-adjust: exact;
                    color-adjust: exact;
                    font-family: Arial, sans-serif;
                }

                @page {
                    margin: 0.25in;
                    size: A4;
                }

                .report-container {
                    max-width: 100%;
                    margin: 0;
                    box-shadow: none;
                }

                .page-break-inside-avoid {
                    page-break-inside: avoid;
                    break-inside: avoid;
                }

                @media print {
                    body {
                        background: white;
                    }

                    .report-container {
                        box-shadow: none;
                    }

                    .page-break-inside-avoid {
                        page-break-inside: avoid;
                        break-inside: avoid;
                    }
                }
            `}</style>
        </div>
    );
}
