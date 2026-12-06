import AuthenticatedLayout from "@/layouts/authenticated-layout";
import UpdatePasswordForm from "@/pages/profile/partials/update-password-form";
import UpdateProfileInformationForm from "@/pages/profile/partials/update-profile-information-form";
import { Head, usePage, router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { ArrowLeft } from "lucide-react";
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
            pageActions={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('dashboard'))}
                >
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={t('Profile')} />

            <Card className="shadow-sm">
                <CardContent className="p-4 sm:p-6">
                    <div className="grid grid-cols-1 xl:grid-cols-2 gap-6">
                        <Card className="shadow-sm min-h-0 xl:min-h-[500px] min-w-0">
                            <CardHeader className="border-b bg-gray-50/50 dark:bg-transparent">
                                <CardTitle className="text-base">{t('Profile Information')}</CardTitle>
                                <p className="text-sm text-gray-600 dark:text-gray-400 mt-1">{t('Details about your personal information')}</p>
                            </CardHeader>
                            <CardContent className="p-4 sm:p-6">
                                <UpdateProfileInformationForm
                                    mustVerifyEmail={mustVerifyEmail}
                                    status={status}
                                    className=""
                                />
                            </CardContent>
                        </Card>

                        <Card className="shadow-sm min-h-0 xl:min-h-[500px] min-w-0">
                            <CardHeader className="border-b bg-gray-50/50 dark:bg-transparent">
                                <CardTitle className="text-base">{t('Change Password')}</CardTitle>
                                <p className="text-sm text-gray-600 dark:text-gray-400 mt-1">{t('Details about your account password change')}</p>
                            </CardHeader>
                            <CardContent className="p-4 sm:p-6">
                                <UpdatePasswordForm className="" />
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
                                <CardHeader className="border-b bg-gray-50/50 dark:bg-transparent">
                                    <CardTitle className="text-base">{t('Job Seeker Information')}</CardTitle>
                                    <p className="text-sm text-gray-600 dark:text-gray-400 mt-1">{t('Complete your job seeker profile with this details')}</p>
                                </CardHeader>
                                <CardContent className="p-4 sm:p-6">
                                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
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
