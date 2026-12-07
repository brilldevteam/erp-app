import { useRef, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { usePage, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { CheckCircle, Calendar, User, Download, CalendarCheck } from 'lucide-react';
import PublicLayout from './components/PublicLayout';
import html2pdf from 'html2pdf.js';
import { toast } from 'sonner';
import { formatDate, formatTime } from '@/utils/helpers';

interface SuccessProps {
    schedule: {
        id: number;
        unique_id: string;
        name: string;
        email: string;
        phone: string;
        date: string;
        start_time: string;
        end_time: string;
        appointment: {
            appointment_name: string;
            encrypted_id: string;
        };
    };
}

interface SharedProps {
    userSlug: string;
    flash?: { success?: string; error?: string };
    [key: string]: unknown;
}

export default function Success({ schedule }: SuccessProps) {
    const { t } = useTranslation();
    const printRef = useRef<HTMLDivElement>(null);
    const { userSlug, flash, ...pageProps } = usePage<SharedProps>().props;
    const [isDownloading, setIsDownloading] = useState(false);

    useEffect(() => {
        if (flash?.success) {
            toast.success(flash.success);
        }
    }, [flash]);

    const downloadPDF = () => {
        if (!printRef.current) return;

        setIsDownloading(true);

        const opt = {
            margin: 0.5,
            filename: `${schedule.unique_id}.pdf`,
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2 },
            jsPDF: { unit: 'in', format: 'letter', orientation: 'portrait' }
        };

        html2pdf().set(opt).from(printRef.current).save().then(() => setIsDownloading(false));
    };

    return (
        <PublicLayout title={t('Appointment Success')}>

            {/* Hero Success Section */}
            <section className="bg-gradient-to-br from-green-50 dark:from-green-950/40 to-emerald-100 dark:to-emerald-950/40 py-20">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
                    <div className="w-24 h-24 bg-green-500 rounded-full flex items-center justify-center mx-auto mb-6 shadow-lg">
                        <CheckCircle className="w-12 h-12 text-white" />
                    </div>
                    <h1 className="text-5xl font-bold text-gray-900 dark:text-slate-100 mb-4">
                        {t('Booking')} <span className="text-green-600 dark:text-green-300">{t('Confirmed!')}</span>
                    </h1>
                    <p className="text-xl text-gray-600 dark:text-slate-300 mb-8">
                        {t('Your appointment has been successfully scheduled. We look forward to meeting with you.')}
                    </p>
                    <div className="inline-flex items-center bg-white dark:bg-card rounded-full px-6 py-3 shadow-md">
                        <span className="text-lg font-bold text-green-600 dark:text-green-300">{schedule.unique_id}</span>
                    </div>
                </div>
            </section>

            {/* Appointment Details Section */}
            <section className="py-16 bg-white dark:bg-card">
                <div className="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div ref={printRef} className="bg-white dark:bg-card rounded-2xl shadow-xl border border-gray-100 dark:border-white/10 overflow-hidden">
                        <div className="bg-gradient-to-r from-gray-900 to-gray-800 px-8 py-6 text-center">
                            <h2 className="text-2xl font-bold text-white">{t('Appointment Details')}</h2>
                        </div>

                        <div className="p-6 space-y-3">
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div className="bg-blue-50 dark:bg-blue-950/40 rounded-xl p-4 space-y-2">
                                    <div className="flex items-center gap-2 mb-3">
                                        <Calendar className="h-5 w-5 text-blue-600 dark:text-blue-300" />
                                        <h3 className="text-sm font-semibold text-blue-700 dark:text-blue-300 uppercase tracking-wide">{t('Date & Time')}</h3>
                                    </div>
                                    <div className="flex justify-between text-sm">
                                        <span className="text-gray-500 dark:text-slate-400">{t('Date')}</span>
                                        <span className="font-medium text-gray-900 dark:text-slate-100">{formatDate(schedule.date, pageProps)}</span>
                                    </div>
                                    <div className="flex justify-between text-sm">
                                        <span className="text-gray-500 dark:text-slate-400">{t('Time')}</span>
                                        <span className="font-medium text-gray-900 dark:text-slate-100">{formatTime(schedule.start_time, pageProps)} - {formatTime(schedule.end_time, pageProps)}</span>
                                    </div>
                                </div>

                                <div className="bg-green-50 dark:bg-green-950/40 rounded-xl p-4 space-y-2">
                                    <div className="flex items-center gap-2 mb-3">
                                        <User className="h-5 w-5 text-green-600 dark:text-green-300" />
                                        <h3 className="text-sm font-semibold text-green-700 dark:text-green-300 uppercase tracking-wide">{t('Contact Information')}</h3>
                                    </div>
                                    <div className="flex justify-between text-sm">
                                        <span className="text-gray-500 dark:text-slate-400">{t('Name')}</span>
                                        <span className="font-medium text-gray-900 dark:text-slate-100">{schedule.name}</span>
                                    </div>
                                    <div className="flex justify-between text-sm">
                                        <span className="text-gray-500 dark:text-slate-400">{t('Email')}</span>
                                        <span className="font-medium text-gray-900 dark:text-slate-100">{schedule.email}</span>
                                    </div>
                                    {schedule.phone && (
                                        <div className="flex justify-between text-sm">
                                            <span className="text-gray-500 dark:text-slate-400">{t('Phone')}</span>
                                            <span className="font-medium text-gray-900 dark:text-slate-100">{schedule.phone}</span>
                                        </div>
                                    )}
                                </div>
                            </div>

                            <div className="bg-gray-50 dark:bg-white/5 rounded-xl p-4 flex items-center justify-between">
                                <div className="flex items-center gap-2">
                                    <CalendarCheck className="h-5 w-5 text-gray-500 dark:text-slate-400" />
                                    <span className="text-sm text-gray-500 dark:text-slate-400">{t('Appointment Type')}</span>
                                </div>
                                <span className="text-sm font-semibold text-blue-600 dark:text-blue-300">{schedule.appointment?.appointment_name || '-'}</span>
                            </div>
                        </div>
                    </div>

                    <div className="flex flex-col sm:flex-row gap-4 justify-center mt-6">
                        <Button
                            onClick={() => router.visit(route('appointment.public.book', { userSlug, encryptedId: schedule.appointment.encrypted_id }))}
                            className="bg-gradient-to-r from-blue-600 to-blue-700 hover:from-blue-700 hover:to-blue-800 text-white px-8 py-3 text-lg font-semibold rounded-xl shadow-lg"
                        >
                            {t('Book Another Appointment')}
                        </Button>
                        <Button
                            variant="outline"
                            className="border-2 border-blue-600 text-blue-600 dark:text-blue-300 hover:text-blue-500 px-8 py-3 text-lg font-semibold rounded-xl"
                            onClick={downloadPDF}
                            disabled={isDownloading}
                        >
                            <Download className="w-5 h-5" />
                            {isDownloading ? t('Downloading...') : t('Download PDF')}
                        </Button>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
