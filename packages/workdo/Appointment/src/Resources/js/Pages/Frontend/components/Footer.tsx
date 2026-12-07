import { Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';

interface AppointmentSettings {
    footer_text?: string;
    terms_conditions_enabled?: boolean;
    privacy_policy_enabled?: boolean;
    [key: string]: unknown;
}

interface SharedProps {
    appointmentSettings: AppointmentSettings;
    userSlug: string;
    [key: string]: unknown;
}

export default function Footer() {
    const { t } = useTranslation();
    const { appointmentSettings, userSlug } = usePage<SharedProps>().props;

    const privacyEnabled = appointmentSettings?.privacy_policy_enabled !== false;
    const termsEnabled = appointmentSettings?.terms_conditions_enabled !== false;

    return (
        <div className="bg-gray-800 text-white py-6 mt-auto">
            <div className="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
                <div className="flex flex-col sm:flex-row justify-between items-center text-sm">
                    <p>{appointmentSettings?.footer_text || t('© 2025 WorkDo Dash. All rights reserved.')}</p>
                    <div className="flex space-x-6 mt-2 sm:mt-0">
                        {privacyEnabled && (
                            <Link href={route('appointment.public.privacy-policy', userSlug)} className="hover:text-blue-400 transition-colors">
                                {t('Privacy Policy')}
                            </Link>
                        )}
                        {termsEnabled && (
                            <Link href={route('appointment.public.terms-conditions', userSlug)} className="hover:text-blue-400 transition-colors">
                                {t('Terms & Conditions')}
                            </Link>
                        )}
                        <Link href={route('appointment.public.faq', userSlug)} className="hover:text-blue-400 transition-colors">
                            {t('FAQ')}
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    );
}
