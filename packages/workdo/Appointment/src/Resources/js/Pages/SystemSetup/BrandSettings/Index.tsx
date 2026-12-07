import { useState, useEffect } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent } from '@/components/ui/card';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Save } from 'lucide-react';
import MediaPicker from '@/components/MediaPicker';
import { getImagePath } from '@/utils/helpers';
import InputError from '@/components/ui/input-error';
import SystemSetupSidebar from '../SystemSetupSidebar';

interface SettingsProps {
    settings: {
        logo_dark: string;
        favicon: string;
        titleText: string;
        footerText: string;
    };
    auth: any;
    [key: string]: unknown;
}

export default function BrandSettings() {
    const { t } = useTranslation();
    const { settings, auth } = usePage<SettingsProps>().props;
    const [isLoading, setIsLoading] = useState(false);
    const [errors, setErrors] = useState<{ [key: string]: string }>({});
    const canEdit = auth?.user?.permissions?.includes('edit-appointment-brand-settings');

    const defaultLogos = {
        logo_dark: getImagePath('/packages/workdo/Appointment/src/Resources/images/logo.png'),
        favicon: getImagePath('/packages/workdo/Appointment/src/Resources/images/favicon.svg')
    };

    const [formSettings, setFormSettings] = useState({
        logo_dark: settings?.logo_dark || '',
        favicon: settings?.favicon || '',
        titleText: settings?.titleText || '',
        footerText: settings?.footerText || '',
    });

    useFlashMessages();

    useEffect(() => {
        if (settings) {
            setFormSettings({
                logo_dark: settings?.logo_dark || '',
                favicon: settings?.favicon || '',
                titleText: settings?.titleText || '',
                footerText: settings?.footerText || '',
            });
        }
    }, [settings]);

    const handleInputChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const { name, value } = e.target;
        setFormSettings(prev => ({ ...prev, [name]: value }));
    };

    const handleMediaSelect = (name: string, url: string | string[]) => {
        const urlString = Array.isArray(url) ? url[0] || '' : url;
        const baseName = urlString ? urlString.split('/').pop() || urlString : '';
        setFormSettings(prev => ({ ...prev, [name]: baseName }));
    };

    const saveSettings = () => {
        setIsLoading(true);
        setErrors({});

        router.post(route('appointment.settings.update'), {
            settings: formSettings
        }, {
            preserveScroll: true,
            onSuccess: () => setIsLoading(false),
            onError: (errs) => {
                setIsLoading(false);
                const mapped: { [key: string]: string } = {};
                Object.keys(errs).forEach(key => {
                    mapped[key.replace('settings.', '')] = errs[key];
                });
                setErrors(mapped);
            }
        });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Appointment'), url: route('appointment.index') },
                auth.user?.permissions?.includes('manage-appointment-hours-settings')
                    ? { label: t('System Setup'), url: route('appointment.settings.hours') }
                    : { label: t('System Setup') },
                { label: t('Brand Settings') }
            ]}
            pageTitle={t('System Setup')}
        >
            <Head title={t('Brand Settings')} />

            <div className="flex flex-col md:flex-row gap-8">
                <div className="md:w-64 flex-shrink-0">
                    <SystemSetupSidebar activeItem="brand-settings" />
                </div>

                <div className="flex-1">
                    <Card className="shadow-sm">
                        <CardContent className="space-y-6 p-6">
                            <div className="flex items-center justify-between">
                                <h3 className="text-base font-semibold order-first rtl:order-last">{t('Brand Settings')}</h3>
                                <Button onClick={saveSettings} disabled={isLoading || !canEdit} size="sm" className="order-first rtl:order-last">
                                    <Save className="h-4 w-4" />
                                    {isLoading ? t('Saving...') : t('Save Changes')}
                                </Button>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div className="space-y-3">
                                    <Label>{t('Logo')}</Label>
                                    <div className="border rounded-md p-4 flex items-center justify-center bg-muted/30 h-32">
                                        <img
                                            src={formSettings.logo_dark ? getImagePath(formSettings.logo_dark) : defaultLogos.logo_dark}
                                            alt={t('Dark Logo')}
                                            className="max-h-full max-w-full object-contain"
                                        />
                                    </div>
                                    <MediaPicker
                                        value={formSettings.logo_dark || 'appointment_logo.png'}
                                        onChange={(url) => handleMediaSelect('logo_dark', url)}
                                        placeholder={t('Browse')}
                                        showPreview={false}
                                        disabled={!canEdit}
                                    />
                                </div>

                                <div className="space-y-3">
                                    <Label>{t('Favicon')}</Label>
                                    <div className="border rounded-md p-4 flex items-center justify-center bg-muted/30 h-32">
                                        <img
                                            src={formSettings.favicon ? getImagePath(formSettings.favicon) : defaultLogos.favicon}
                                            alt={t('Favicon')}
                                            className="h-16 w-16 object-contain"
                                        />
                                    </div>
                                    <MediaPicker
                                        value={formSettings.favicon || 'appointment_favicon.png'}
                                        onChange={(url) => handleMediaSelect('favicon', url)}
                                        placeholder={t('Browse')}
                                        showPreview={false}
                                        disabled={!canEdit}
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div className="space-y-3">
                                    <Label htmlFor="titleText">{t('Title Text')}</Label>
                                    <Input
                                        id="titleText"
                                        name="titleText"
                                        value={formSettings.titleText}
                                        onChange={handleInputChange}
                                        placeholder={t('Enter title text')}
                                        disabled={!canEdit}
                                        required
                                    />
                                    <InputError message={errors.titleText} />
                                </div>
                                <div className="space-y-3">
                                    <Label htmlFor="footerText">{t('Footer Text')}</Label>
                                    <Input
                                        id="footerText"
                                        name="footerText"
                                        value={formSettings.footerText}
                                        onChange={handleInputChange}
                                        placeholder={t('Enter footer text')}
                                        disabled={!canEdit}
                                        required
                                    />
                                    <InputError message={errors.footerText} />
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
