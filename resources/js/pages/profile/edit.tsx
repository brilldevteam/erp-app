import AuthenticatedLayout from "@/layouts/authenticated-layout";
import UpdateProfileInformationForm from "@/pages/profile/partials/update-profile-information-form";
import { Head, usePage } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useFormFields } from '@/hooks/useFormFields';
import { PageProps } from '@/types';

export default function Edit({
    mustVerifyEmail,
    status,
}: { mustVerifyEmail: boolean; status?: string }) {
    const { t } = useTranslation();
    const { auth } = usePage<PageProps>().props;
    useFlashMessages();

    const formFields = useFormFields('getProfileFields', {}, () => { }, {}, 'edit', t);
    const integrationFields = useFormFields('getJobsearchFields', {}, () => { }, {}, 'edit', t, 'JobSearch');

    return (
        <AuthenticatedLayout
            breadcrumbs={[{label: t('Profile')}]}
            pageTitle={t('Profile Settings')}
        >
            <Head title={t('Profile')} />

            <Card className="shadow-sm">
                <CardContent className="p-6">
                    <div className="grid grid-cols-1 gap-6">
                        <Card className="shadow-sm">
                            <CardHeader className="border-b bg-gray-50/50 dark:bg-white/5">
                                <CardTitle className="text-base">{t('Profile Information')}</CardTitle>
                                <p className="text-sm text-gray-600 dark:text-slate-300 mt-1">{t('Details about your personal information')}</p>
                            </CardHeader>
                            <CardContent className="p-6">
                                <UpdateProfileInformationForm
                                    mustVerifyEmail={mustVerifyEmail}
                                    status={status}
                                    className=""
                                />
                            </CardContent>
                        </Card>
                    </div>

                    {formFields.length > 0 && (
                        <div className="mt-6">
                            {formFields.map((field) => (
                                <div key={field.id}>
                                    {field.component}
                                </div>
                            ))}
                        </div>
                    )}

                    {integrationFields.length > 0 && auth.user?.permissions?.includes('job-seeker-information') && (auth.user as any)?.type !== 'company' && (
                        <div className="mt-6">
                            <Card className="shadow-sm">
                                <CardHeader className="border-b bg-gray-50/50 dark:bg-white/5">
                                    <CardTitle className="text-base">{t('Job Seeker Information')}</CardTitle>
                                    <p className="text-sm text-gray-600 dark:text-slate-300 mt-1">{t('Complete your job seeker profile with this details')}</p>
                                </CardHeader>
                                <CardContent className="p-6">
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                        {integrationFields.map((field) => (
                                            <div key={field.id}>
                                                {field.component}
                                            </div>
                                        ))}
                                    </div>
                                </CardContent>
                            </Card>
                        </div>
                    )}
                </CardContent>
            </Card>
        </AuthenticatedLayout>
    );
}
