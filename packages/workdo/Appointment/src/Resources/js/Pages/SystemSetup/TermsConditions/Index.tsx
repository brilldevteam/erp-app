import { useState, useEffect } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Card, CardContent } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import { RichTextEditor } from '@/components/ui/rich-text-editor';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Save } from 'lucide-react';
import InputError from '@/components/ui/input-error';
import SystemSetupSidebar from '../SystemSetupSidebar';

interface TermsConditionsProps {
    settings: {
        content: string;
        enabled: boolean;
    };
    auth: any;
    [key: string]: unknown;
}

export default function TermsConditions() {
    const { t } = useTranslation();
    const { settings, auth } = usePage<TermsConditionsProps>().props;
    const [isLoading, setIsLoading] = useState(false);
    const [errors, setErrors] = useState<{ [key: string]: string }>({});
    const canEdit = auth?.user?.permissions?.includes('edit-appointment-terms-conditions-settings');

    const [formSettings, setFormSettings] = useState({
        content: settings?.content || '',
        enabled: settings?.enabled || false
    });

    useFlashMessages();

    useEffect(() => {
        if (settings) {
            setFormSettings({
                content: settings?.content || '',
                enabled: settings?.enabled || false
            });
        }
    }, [settings]);

    const handleContentChange = (value: string) => {
        setFormSettings(prev => ({ ...prev, content: value }));
    };

    const handleEnabledChange = (checked: boolean) => {
        setFormSettings(prev => ({ ...prev, enabled: checked }));
    };

    const validateForm = () => {
        const newErrors: { [key: string]: string } = {};
        const plainText = formSettings.content.replace(/<[^>]*>/g, '').trim();

        if (!plainText) {
            newErrors.content = t('Terms & conditions content is required');
        }

        setErrors(newErrors);
        return Object.keys(newErrors).length === 0;
    };

    const saveSettings = () => {
        if (!validateForm()) {
            return;
        }

        setIsLoading(true);
        setErrors({});

        router.post(route('appointment.settings.terms.update'), {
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
                { label: t('Terms & Conditions') }
            ]}
            pageTitle={t('System Setup')}
        >
            <Head title={t('Terms & Conditions')} />

            <div className="flex flex-col md:flex-row gap-8">
                <div className="md:w-64 flex-shrink-0">
                    <SystemSetupSidebar activeItem="terms-conditions" />
                </div>

                <div className="flex-1">
                    <Card className="shadow-sm">
                        <CardContent className="p-6 space-y-6">
                            <div className="flex items-center justify-between">
                                <h3 className="text-base font-semibold order-first rtl:order-last">{t('Terms & Conditions')}</h3>
                                <Button onClick={saveSettings} disabled={isLoading || !canEdit} size="sm" className="order-first rtl:order-last">
                                    <Save className="h-4 w-4" />
                                    {isLoading ? t('Saving...') : t('Save Changes')}
                                </Button>
                            </div>

                            <div className="flex items-center gap-2">
                                <Switch
                                    id="enabled"
                                    checked={formSettings.enabled}
                                    onCheckedChange={handleEnabledChange}
                                    disabled={!canEdit}
                                />
                                <Label htmlFor="enabled">{t('Enable Terms & Conditions')}</Label>
                            </div>

                            <div className="space-y-3">
                                <Label htmlFor="content" required>{t('Terms & Conditions Content')}</Label>
                                <RichTextEditor
                                    id="content"
                                    content={formSettings.content}
                                    onChange={handleContentChange}
                                    placeholder={t('Enter terms & conditions content...')}
                                    disabled={!canEdit}
                                    required
                                />
                                <InputError message={errors.content} />
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
