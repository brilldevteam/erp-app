import { useState, useEffect } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Card, CardContent } from '@/components/ui/card';
import { Repeater } from '@/components/ui/repeater';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import InputError from '@/components/ui/input-error';
import { Save } from 'lucide-react';
import SystemSetupSidebar from '../SystemSetupSidebar';

interface FAQQuestion {
    title: string;
    description: string;
}

interface FAQSettingsProps {
    settings: {
        faq_title: string;
        faq_description: string;
        faq_questions: FAQQuestion[];
    };
    auth: any;
    [key: string]: unknown;
}

export default function FAQSettings() {
    const { t } = useTranslation();
    const { settings, auth } = usePage<FAQSettingsProps>().props;
    const [isLoading, setIsLoading] = useState(false);
    const [errors, setErrors] = useState<{ [key: string]: string }>({});
    const canEdit = auth?.user?.permissions?.includes('edit-appointment-faq-settings');

    const [formSettings, setFormSettings] = useState({
        faq_title: settings?.faq_title || '',
        faq_description: settings?.faq_description || '',
        faq_questions: (settings?.faq_questions || [{ title: '', description: '' }]).map((q, index) => ({
            id: `faq_${index}`,
            title: q.title,
            description: q.description
        }))
    });

    useFlashMessages();

    useEffect(() => {
        if (settings) {
            setFormSettings({
                faq_title: settings?.faq_title || '',
                faq_description: settings?.faq_description || '',
                faq_questions: (settings?.faq_questions || [{ title: '', description: '' }]).map((q, index) => ({
                    id: `faq_${index}`,
                    title: q.title,
                    description: q.description
                }))
            });
        }
    }, [settings]);

    const handleInputChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const { name, value } = e.target;
        setFormSettings(prev => ({ ...prev, [name]: value }));
    };

    const handleQuestionChange = (questions: any[]) => {
        setFormSettings(prev => ({
            ...prev,
            faq_questions: questions
        }));
    };

    const saveSettings = () => {
        setIsLoading(true);
        setErrors({});

        router.post(route('appointment.settings.faq.update'), {
            settings: {
                ...formSettings,
                faq_questions: formSettings.faq_questions.map(q => ({
                    title: q.title,
                    description: q.description
                }))
            }
        }, {
            preserveScroll: true,
            onSuccess: () => setIsLoading(false),
            onError: (errs) => {
                setIsLoading(false);
                const mapped: { [key: string]: string } = {};
                Object.keys(errs).forEach(key => {
                    const short = key.replace('settings.', '');
                    mapped[short] = errs[key];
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
                { label: t('FAQ Settings') }
            ]}
            pageTitle={t('System Setup')}
        >
            <Head title={t('FAQ Settings')} />

            <div className="flex flex-col md:flex-row gap-8">
                <div className="md:w-64 flex-shrink-0">
                    <SystemSetupSidebar activeItem="faq-settings" />
                </div>

                <div className="flex-1">
                    <Card className="shadow-sm">
                        <CardContent className="p-6 space-y-6">
                            <div className="flex items-center justify-between">
                                <h3 className="text-base font-semibold order-first rtl:order-last">{t('FAQ Settings')}</h3>
                                <Button onClick={saveSettings} disabled={isLoading || !canEdit} size="sm" className="order-first rtl:order-last">
                                    <Save className="h-4 w-4" />
                                    {isLoading ? t('Saving...') : t('Save Changes')}
                                </Button>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div className="space-y-3">
                                    <Label htmlFor="faq_title">{t('FAQ Title')} </Label>
                                    <Input
                                        id="faq_title"
                                        name="faq_title"
                                        value={formSettings.faq_title}
                                        onChange={handleInputChange}
                                        placeholder={t('Enter FAQ title')}
                                        disabled={!canEdit}
                                        required
                                    />
                                    <InputError message={errors.faq_title} />
                                </div>
                                <div className="space-y-3">
                                    <Label htmlFor="faq_description">{t('FAQ Description')} </Label>
                                    <Input
                                        id="faq_description"
                                        name="faq_description"
                                        value={formSettings.faq_description}
                                        onChange={handleInputChange}
                                        placeholder={t('Enter FAQ description')}
                                        disabled={!canEdit}
                                        required
                                    />
                                    <InputError message={errors.faq_description} />
                                </div>
                            </div>

                            <div className="space-y-4">
                                <Label className="text-base font-medium">{t('FAQ Questions')}</Label>
                                <Repeater
                                    fields={[
                                        {
                                            name: 'title',
                                            label: t('Question Title'),
                                            type: 'text',
                                            placeholder: t('Enter question title'),
                                            required: true
                                        },
                                        {
                                            name: 'description',
                                            label: t('Question Description'),
                                            type: 'textarea',
                                            placeholder: t('Enter question description'),
                                            required: true,
                                            rows: 3
                                        }
                                    ]}
                                    value={formSettings.faq_questions}
                                    onChange={handleQuestionChange}
                                    addButtonText={t('Add Question')}
                                    deleteTooltipText={t('Delete')}
                                    minItems={1}
                                    showDefault={true}
                                    className="space-y-4"
                                    layout="grid"
                                    gridCols={2}
                                />
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
