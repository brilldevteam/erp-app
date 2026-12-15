import { useEffect, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import html2pdf from 'html2pdf.js';
import { formatDate, getCompanySetting } from '@/utils/helpers';
import { RegisterReport, RegisterTable, LedgerCheck } from './RegisterTable';

export default function Print() {
    const { t } = useTranslation();
    const { report } = usePage<{ report: RegisterReport }>().props;
    const [isDownloading, setIsDownloading] = useState(false);

    useEffect(() => {
        if (new URLSearchParams(window.location.search).get('download') === 'pdf') {
            downloadPDF();
        }
    }, []);

    const downloadPDF = async () => {
        setIsDownloading(true);
        const content = document.querySelector('.report-container');
        if (content) {
            try {
                await html2pdf().set({
                    margin: 0.25,
                    filename: `Fixed-Asset-Register-${report.as_at}.pdf`,
                    image: { type: 'jpeg' as const, quality: 0.98 },
                    html2canvas: { scale: 2 },
                    jsPDF: { unit: 'in', format: 'a4', orientation: 'landscape' as const },
                    pagebreak: { mode: ['css', 'legacy'], avoid: ['tr', '.keep-together'] },
                } as any).from(content as HTMLElement).save();
                setTimeout(() => window.close(), 1000);
            } catch (error) {
                console.error('PDF generation failed:', error);
            }
        }
        setIsDownloading(false);
    };

    return (
        <div className="min-h-screen bg-white">
            <Head title={t('Fixed Asset Register')} />
            {isDownloading && (
                <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
                    <div className="bg-white p-6 rounded-lg shadow-lg">
                        <p className="text-lg font-semibold text-gray-700">{t('Generating PDF...')}</p>
                    </div>
                </div>
            )}
            <div className="report-container bg-white max-w-none mx-auto p-6 text-gray-900">
                <div className="border-b-2 border-gray-800 pb-4 mb-4 flex justify-between items-start">
                    <h1 className="text-2xl font-bold">{getCompanySetting('company_name') || ''}</h1>
                    <div className="text-right">
                        <h2 className="text-xl font-bold">{t('FIXED ASSET REGISTER')}</h2>
                        <p className="text-sm">{t('As at')} {formatDate(report.as_at)}</p>
                    </div>
                </div>
                <RegisterTable report={report} compact />
                <div className="mt-6 keep-together">
                    <LedgerCheck report={report} />
                </div>
                <div className="mt-6 pt-3 border-t text-center text-xs text-gray-600">
                    <p>{t('Generated on')} {formatDate(new Date().toISOString())}</p>
                </div>
            </div>
        </div>
    );
}
