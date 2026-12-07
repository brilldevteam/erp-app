import { useTranslation } from 'react-i18next';
import { router, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { CalendarX, Search } from 'lucide-react';
import PublicLayout from './components/PublicLayout';

interface NotFoundProps {
    title?: string;
    message?: string;
    showSearchButton?: boolean;
}

interface SharedProps {
    userSlug: string;
    [key: string]: unknown;
}

export default function NotFound({
    title,
    message,
    showSearchButton = true
}: NotFoundProps) {
    const { t } = useTranslation();
    const { userSlug } = usePage<SharedProps>().props;

    return (
        <PublicLayout title={t('Not Found')}>
            <section className="flex-1 bg-gradient-to-br from-red-50 dark:from-red-950/40 to-orange-100 dark:to-orange-950/40 flex items-center justify-center">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
                    <div className="w-24 h-24 bg-red-500 rounded-full flex items-center justify-center mx-auto mb-6 shadow-lg">
                        <CalendarX className="w-12 h-12 text-white" />
                    </div>
                    <h1 className="text-5xl font-bold text-gray-900 dark:text-slate-100 mb-6">
                        {title || t('Appointment Not Found')}
                    </h1>
                    <p className="text-xl text-gray-600 dark:text-slate-300 mb-8 max-w-2xl mx-auto">
                        {message || t('The appointment you are looking for could not be found or may have been removed.')}
                    </p>
                    {showSearchButton && userSlug && (
                        <Button
                            onClick={() => router.get(route('appointment.public.search', userSlug))}
                            className="bg-white dark:bg-card text-red-600 dark:text-red-300 hover:bg-red-50 dark:hover:bg-red-950/40 border-2 border-red-200 dark:border-red-800/60 px-8 py-3 text-lg font-semibold rounded-xl"
                        >
                            <Search className="w-5 h-5" />
                            {t('Search Appointments')}
                        </Button>
                    )}
                </div>
            </section>
        </PublicLayout>
    );
}
