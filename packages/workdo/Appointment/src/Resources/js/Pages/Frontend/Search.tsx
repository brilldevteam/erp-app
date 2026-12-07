import { useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Search, Mail, Hash, AlertCircle } from 'lucide-react';
import PublicLayout from './components/PublicLayout';
import { useFormFields } from '@/hooks/useFormFields';

interface SharedProps {
    userSlug: string;
    [key: string]: unknown;
}

export default function SearchAppointment() {
    const { t } = useTranslation();
    const { userSlug } = usePage<SharedProps>().props;
    const tawktoFields = useFormFields('getIntegrationFields', {}, () => { }, {}, 'create', t, 'Appointment');
    const { data, setData, post, processing, errors } = useForm({
        appointment_number: '',
        email: ''
    });

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('appointment.public.search.post', userSlug));
    };

    return (
        <PublicLayout
            title={t('Search Appointment')}
        >
            {/* Hero Section */}
            <section className="bg-gradient-to-br from-blue-50 dark:from-blue-950/40 to-indigo-100 dark:to-indigo-950/40 py-20">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
                    <div className="w-20 h-20 bg-blue-600 rounded-full flex items-center justify-center mx-auto mb-6 shadow-lg">
                        <Search className="w-10 h-10 text-white" />
                    </div>
                    <h1 className="text-5xl font-bold text-gray-900 dark:text-slate-100 mb-6">
                        {t('Find Your')} <span className="text-blue-600 dark:text-blue-300">{t('Appointment')}</span>
                    </h1>
                    <p className="text-xl text-gray-600 dark:text-slate-300 mb-8 max-w-3xl mx-auto">
                        {t('Enter your appointment details below to view your booking information and manage your appointment.')}
                    </p>
                </div>
            </section>

            {/* Search Form Section */}
            <section className="py-16 bg-white dark:bg-card">
                <div className="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div className="bg-white dark:bg-card rounded-2xl shadow-xl border border-gray-100 dark:border-white/10 overflow-hidden">
                        <div className="bg-gradient-to-r from-gray-900 to-gray-800 px-8 py-8 text-center">
                            <h2 className="text-3xl font-bold text-white mb-2">{t('Search Your Booking')}</h2>
                            <p className="text-gray-300">{t('Enter your appointment number and email address')}</p>
                        </div>

                        <div className="p-8">
                            <form onSubmit={handleSearch} className="space-y-6">
                                {/* Appointment Number */}
                                <div className="space-y-3">
                                    <Label htmlFor="appointment_number" className="text-base font-semibold text-gray-700 dark:text-slate-300">
                                        {t('Appointment Number')}
                                    </Label>
                                    <div className="relative">
                                        <Hash
                                            className="absolute top-1/2 -translate-y-1/2 h-5 w-5 text-gray-400 dark:text-slate-400"
                                            style={{ insetInlineStart: '1rem' }}
                                        />
                                        <Input
                                            id="appointment_number"
                                            type="text"
                                            value={data.appointment_number}
                                            onChange={(e) => setData('appointment_number', e.target.value)}
                                            placeholder={t('Enter your appointment number')}
                                            className={`h-14 border-2 border-gray-200 dark:border-white/10 focus:border-blue-500 focus:ring-blue-500/20 rounded-xl text-base ${errors.appointment_number ? 'border-red-500' : ''}`}
                                            style={{ paddingInlineStart: '3rem' }}
                                            required
                                        />
                                    </div>
                                    {errors.appointment_number && (
                                        <div className="flex items-center mt-2 text-red-600 dark:text-red-300 text-sm">
                                            <AlertCircle className="h-4 w-4 me-2" />
                                            {errors.appointment_number}
                                        </div>
                                    )}
                                </div>

                                {/* Email Address */}
                                <div className="space-y-3">
                                    <Label htmlFor="email" className="text-base font-semibold text-gray-700 dark:text-slate-300">
                                        {t('Email Address')}
                                    </Label>
                                    <div className="relative">
                                        <Mail className="absolute start-4 top-1/2 transform -translate-y-1/2 h-5 w-5 text-gray-400 dark:text-slate-400" />
                                        <Input
                                            id="email"
                                            type="email"
                                            value={data.email}
                                            onChange={(e) => setData('email', e.target.value)}
                                            placeholder={t('Enter your email address')}
                                            className={`ps-12 h-14 border-2 border-gray-200 dark:border-white/10 focus:border-blue-500 focus:ring-blue-500/20 rounded-xl text-base ${errors.email ? 'border-red-500' : ''}`}
                                            required
                                        />
                                    </div>
                                    {errors.email && (
                                        <div className="flex items-center mt-2 text-red-600 dark:text-red-300 text-sm">
                                            <AlertCircle className="h-4 w-4 me-2" />
                                            {errors.email}
                                        </div>
                                    )}
                                </div>

                                {/* Search Button */}
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="w-full bg-gradient-to-r from-blue-600 to-blue-700 hover:from-blue-700 hover:to-blue-800 text-white py-4 h-14 rounded-xl font-semibold text-lg shadow-lg transition-all duration-200"
                                >
                                    <Search className="h-5 w-5" />
                                    {processing ? t('Searching...') : t('Search Appointment')}
                                </Button>
                            </form>
                        </div>
                    </div>
                </div>
            </section>

            {/* TawktoMessenger Integration */}
            {tawktoFields.map((field) => (
                <div key={field.id}>
                    {field.component}
                </div>
            ))}
        </PublicLayout>
    );
}
