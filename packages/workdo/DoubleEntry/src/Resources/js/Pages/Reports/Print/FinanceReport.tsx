import { useEffect, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import html2pdf from 'html2pdf.js';
import { formatDate, getCompanySetting } from '@/utils/helpers';
import { FinanceReportData, FinanceReportTable, formatReportValue } from '../FinanceReportTable';

export default function Print() {
    const { t } = useTranslation();
    const { report } = usePage<{ report: FinanceReportData }>().props;
    const [isDownloading, setIsDownloading] = useState(false);
    const landscape = report.columns.length > 6 || report.key === 'management-summary';

    useEffect(() => {
        if (new URLSearchParams(window.location.search).get('download') === 'pdf') {
            downloadPDF();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const downloadPDF = async () => {
        setIsDownloading(true);
        const printContent = document.querySelector('.report-container');
        if (printContent) {
            const opt = {
                margin: 0.25,
                filename: `${report.key}-${new Date().toISOString().slice(0, 10)}.pdf`,
                image: { type: 'jpeg' as const, quality: 0.98 },
                html2canvas: { scale: 2 },
                pagebreak: { mode: ['css', 'legacy'] },
                jsPDF: { unit: 'in', format: 'a4', orientation: (landscape ? 'landscape' : 'portrait') as 'landscape' | 'portrait' },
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
            <Head title={report.title} />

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

            <div className={`report-container bg-white dark:bg-card mx-auto p-8 ${landscape ? 'max-w-7xl' : 'max-w-5xl'}`}>
                <div className="border-b-2 border-gray-800 pb-6 mb-6">
                    <div className="flex justify-between items-start gap-6">
                        <div>
                            <h1 className="text-2xl font-bold text-gray-900 dark:text-slate-100 mb-2">{getCompanySetting('company_name') || 'YOUR COMPANY'}</h1>
                            <div className="text-sm text-gray-600 dark:text-slate-300 space-y-0.5">
                                {getCompanySetting('company_address') && <p>{getCompanySetting('company_address')}</p>}
                                {getCompanySetting('company_country') && <p>{getCompanySetting('company_country')}</p>}
                            </div>
                        </div>
                        <div className="text-right">
                            <h2 className="text-xl font-bold text-gray-900 dark:text-slate-100 mb-2 uppercase">{report.title}</h2>
                            <p className="text-sm text-gray-600 dark:text-slate-300">{report.period}</p>
                        </div>
                    </div>
                </div>

                {report.summary.length > 0 && (
                    <div className="grid grid-cols-4 gap-3 mb-6">
                        {report.summary.map((item, index) => (
                            <div key={index} className="border rounded p-2 text-center">
                                <p className="text-[11px] text-gray-600 dark:text-slate-300">{item.label}</p>
                                <p className="text-sm font-bold tabular-nums">{formatReportValue(item.value, item.type) || '-'}</p>
                            </div>
                        ))}
                    </div>
                )}

                <FinanceReportTable data={report} printMode />

                {report.notes.length > 0 && (
                    <ul className="mt-6 text-[11px] text-gray-600 dark:text-slate-300 list-disc ps-5 space-y-0.5">
                        {report.notes.map((note, index) => <li key={index}>{note}</li>)}
                    </ul>
                )}

                <div className="mt-8 pt-4 border-t text-center text-xs text-gray-600 dark:text-slate-300">
                    <p>{t('Generated on')} {formatDate(new Date().toISOString())}</p>
                </div>
            </div>

            <style>{`
                body { -webkit-print-color-adjust: exact; color-adjust: exact; font-family: Arial, sans-serif; }
                @page { margin: 0.25in; size: A4 ${landscape ? 'landscape' : 'portrait'}; }
                .report-container { max-width: 100%; margin: 0; box-shadow: none; }
                .page-break-inside-avoid { page-break-inside: avoid; break-inside: avoid; }
                @media print { body { background: white; } }
            `}</style>
        </div>
    );
}
